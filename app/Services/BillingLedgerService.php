<?php

namespace App\Services;

use App\Models\BillingOccurrence;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BillingLedgerService
{
    public const MAX_PRICE_CENTS = 99999999;

    /** Civil billing date follows the account timezone, not a client clock. */
    public static function todayFor(User $user, ?CarbonImmutable $at = null): CarbonImmutable
    {
        $timezone = $user->getAttributes()['billing_reminder_timezone'] ?? config('app.timezone');
        if (!is_string($timezone) || !in_array($timezone, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true)) {
            $timezone = config('app.timezone');
        }

        return ($at ?? CarbonImmutable::now('UTC'))->setTimezone($timezone)->startOfDay();
    }


    public static function cents(string $amount): int
    {
        if (!preg_match('/^\d{1,6}(?:\.\d{1,2})?$/D', $amount)) {
            throw ValidationException::withMessages(['price' => 'Informe um valor com até seis dígitos inteiros e dois centavos.']);
        }
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    public static function decimal(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function dueDate(CarbonImmutable $first, string $cycle, int $index, ?int $anchorDay = null): CarbonImmutable
    {
        if ($index === 0) {
            return $first;
        }
        $date = match ($cycle) {
            'Semanal' => $first->addWeeks($index),
            'Mensal' => $first->startOfMonth()->addMonths($index),
            'Trimestral' => $first->startOfMonth()->addMonths(3 * $index),
            'Anual' => $first->startOfMonth()->addYears($index),
            default => throw ValidationException::withMessages(['billing_cycle_id' => 'Ciclo de cobrança inválido.']),
        };

        return $cycle === 'Semanal' ? $date : $date->day(min($anchorDay ?? $first->day, $date->daysInMonth));
    }

    // Caller may retry safely. Row lock serializes generation, price changes
    // and confirmation; the unique key is a second guard on every database.
    public function generateThrough(Subscription $subscription, CarbonImmutable $through): void
    {
        DB::transaction(function () use ($subscription, $through) {
            $locked = Subscription::query()->with('billingCycle')->lockForUpdate()->findOrFail($subscription->id);
            if (!$locked->is_active || !$locked->billingCycle || (!$locked->first_due_date && !$locked->next_billing_date)) {
                return;
            }

            if (!in_array($locked->billingCycle->name, ['Semanal', 'Mensal', 'Trimestral', 'Anual'], true)) {
                logger()->warning('Invalid billing cycle; commitment not generated.', ['subscription_id' => $locked->id]);
                return;
            }
            if (!$locked->first_due_date) {
                $locked->forceFill(['first_due_date' => $locked->next_billing_date->toDateString(), 'anchor_day' => $locked->last_billing?->day])->saveQuietly();
            }
            $first = CarbonImmutable::parse($locked->first_due_date->toDateString(), config('app.timezone'))->startOfDay();
            $index = (int) ($locked->occurrences()->max('installment_index') ?? -1) + 1;
            $cents = self::cents((string) $locked->price);
            if (!$locked->priceHistory()->exists()) {
                $locked->priceHistory()->create(['amount_cents' => $cents, 'effective_index' => $index]);
            }

            for ($generated = 0; $generated < 2000; $generated++, $index++) {
                if ($locked->installment_count !== null && $index >= $locked->installment_count) {
                    break;
                }
                $due = self::dueDate($first, $locked->billingCycle->name, $index, $locked->anchor_day);
                if ($due->toDateString() > $through->toDateString()) {
                    break;
                }
                if ($locked->ledger_resume_on && $due->toDateString() < $locked->ledger_resume_on->toDateString()) {
                    continue;
                }
                $locked->occurrences()->create([
                    'installment_index' => $index,
                    'due_date' => $due->toDateString(),
                    'amount_cents' => $cents,
                ]);
            }
            $this->refreshNextDue($locked);
        }, 3);
    }

    private function refreshNextDue(Subscription $subscription): void
    {
        $next = $subscription->occurrences()->whereNull('paid_at')->whereNull('voided_at')->min('due_date');
        $index = (int) ($subscription->occurrences()->max('installment_index') ?? -1) + 1;
        if ($next === null && ($subscription->installment_count === null || $index < $subscription->installment_count)) {
            $first = CarbonImmutable::parse($subscription->first_due_date->toDateString(), config('app.timezone'));
            for ($steps = 0; $steps < 2000; $steps++, $index++) {
                if ($subscription->installment_count !== null && $index >= $subscription->installment_count) {
                    break;
                }
                $candidate = self::dueDate($first, $subscription->billingCycle->name, $index, $subscription->anchor_day)->toDateString();
                if (!$subscription->ledger_resume_on || $candidate >= $subscription->ledger_resume_on->toDateString()) {
                    $next = $candidate;
                    break;
                }
            }
        }
        $subscription->forceFill(['next_billing_date' => $next])->saveQuietly();
    }

    public function confirmPayment(User $user, int $id, ?int $amount): BillingOccurrence
    {
        return DB::transaction(function () use ($user, $id, $amount) {
            $occurrence = BillingOccurrence::query()->whereHas('subscription', fn ($q) => $q->where('user_id', $user->id))->findOrFail($id);
            $subscription = $user->subscriptions()->with('billingCycle')->whereKey($occurrence->subscription_id)->lockForUpdate()->firstOrFail();
            $occurrence = BillingOccurrence::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($occurrence->voided_at) {
                throw ValidationException::withMessages(['paid_amount_cents' => 'Cobrança cancelada.']);
            }
            $actual = $amount ?? $occurrence->paid_amount_cents ?? $occurrence->amount_cents;
            if ($actual < 0 || $actual > self::MAX_PRICE_CENTS) {
                throw ValidationException::withMessages(['paid_amount_cents' => 'Valor inválido.']);
            }
            if ($occurrence->paid_at !== null) {
                if ($occurrence->paid_amount_cents !== $actual) {
                    throw ValidationException::withMessages(['paid_amount_cents' => 'Pagamento já confirmado; o valor histórico não pode ser substituído.']);
                }

                return $occurrence;
            }
            $occurrence->forceFill(['paid_at' => now(), 'paid_amount_cents' => $actual])->save();
            $subscription->billingHistories()->create([
                'user_id' => $user->id,
                'event_date' => $occurrence->paid_at,
                'amount' => self::decimal($actual),
                'type' => 'P',
                'billing_occurrence_id' => $occurrence->id,
            ]);
            if ($subscription->first_due_date && $subscription->billingCycle) {
                $this->refreshNextDue($subscription);
            }

            return $occurrence;
        }, 3);
    }
}
