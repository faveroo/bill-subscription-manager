<?php

namespace App\Services;

use App\Data\Subscription\CreateSubscriptionData;
use App\Data\Subscription\UpdateSubscriptionData;
use App\Models\Subscription;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Events\SubscriptionCreated;
use App\Events\SubscriptionToggled;

class SubscriptionService
{
    public function create(CreateSubscriptionData $data): Subscription
    {
        $user = User::findOrFail($data->userId);

        return DB::transaction(function () use ($user, $data) {
            $lastBilling = $this->calculateLastBilling(
                $data->lastBilling,
                $data->firstDueDate ? null : $data->freeTrialDays
            );

            $subscription = $user->subscriptions()->create([
                'name' => $data->name,
                'price' => BillingLedgerService::decimal(BillingLedgerService::cents($data->price)),
                'billing_cycle_id' => $data->billingCycle,
                'category_id' => $data->category,
                'last_billing' => $lastBilling,
                'serive_url' => $data->service_url, //NO BANCO, O CAMPO ESTA COMO SERIVE, TEM QUE AJUSTAR
                'login_identifier' => $data->login_identifier,
                'notes' => $data->notes,
                'first_due_date' => $data->firstDueDate,
                'next_billing_date' => $data->firstDueDate,
                'installment_count' => $data->installmentCount,
            ]);

            $subscription->forceFill([
                'first_due_date' => $subscription->next_billing_date->toDateString(),
                'anchor_day' => $data->firstDueDate ? $subscription->next_billing_date->day : $lastBilling->day,
            ])->saveQuietly();
            $subscription->priceHistory()->create([
                'amount_cents' => BillingLedgerService::cents((string) $subscription->price),
                'effective_index' => 0,
            ]);

            event(new SubscriptionCreated($subscription));

            return $subscription;
        });
    }

    public function update(Subscription $subscription, UpdateSubscriptionData $data): Subscription
    {
        return DB::transaction(function () use ($subscription, $data) {
            $subscription = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);
            $generated = $subscription->occurrences()->exists();
            $scheduleChanged = ($data->billingCycleId !== null && $data->billingCycleId !== $subscription->billing_cycle_id)
                || ($data->lastBilling !== null && $data->lastBilling !== $subscription->last_billing?->toDateString());
            if ($generated && $scheduleChanged) {
                throw ValidationException::withMessages(['billing_cycle_id' => 'Este compromisso possui cobranças registradas; altere somente nome, categoria ou preço.']);
            }
            $oldCents = BillingLedgerService::cents((string) $subscription->price);
            if ($data->name !== null) {
                $subscription->name = $data->name;
            }

            if ($data->price !== null) {
                $subscription->price = BillingLedgerService::decimal(BillingLedgerService::cents($data->price));
            }

            if ($data->category !== null) {
                $subscription->category_id = $data->category;
            }

            if ($data->billingCycleId !== null) {
                $subscription->billing_cycle_id = $data->billingCycleId;
                $subscription->unsetRelation('billingCycle');
            }

            if ($data->lastBilling !== null) {
                $subscription->last_billing = $this->calculateLastBilling(
                    $data->lastBilling,
                    0
                );
            }

            if ($data->resetNotifiedAt) {
                $subscription->notified_at = null;
            }

            if ($scheduleChanged) {
                $subscription->first_due_date = null;
                $subscription->anchor_day = $subscription->last_billing?->day;
            }
            $subscription->save();
            if ($scheduleChanged) {
                $subscription->first_due_date = $subscription->next_billing_date?->toDateString();
                $subscription->saveQuietly();
            }

            $newCents = BillingLedgerService::cents((string) $subscription->price);
            if ($oldCents !== $newCents) {
                // Future, unconfirmed estimates can be revised. Never change
                // the amount of an already due, overdue or confirmed charge.
                $future = $subscription->occurrences()->where('due_date', '>', BillingLedgerService::todayFor($subscription->user)->toDateString())
                    ->whereNull('paid_at')->whereNull('voided_at');
                $effectiveIndex = $future->min('installment_index')
                    ?? ((int) ($subscription->occurrences()->max('installment_index') ?? -1) + 1);
                $future->update(['amount_cents' => $newCents]);
                if (!$subscription->priceHistory()->exists()) {
                    $subscription->priceHistory()->create(['amount_cents' => $oldCents, 'effective_index' => 0]);
                }
                $subscription->priceHistory()->create(['amount_cents' => $newCents, 'effective_index' => $effectiveIndex]);
            }

            return $subscription->fresh();
        });
    }

    public function toggle(Subscription $subscription): Subscription
    {
        return DB::transaction(function () use ($subscription) {
            $subscription = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);
            if ($subscription->is_active) {
                $subscription->occurrences()->whereNull('paid_at')->where('due_date', '>=', BillingLedgerService::todayFor($subscription->user)->toDateString())
                    ->whereNull('voided_at')->update(['voided_at' => now()]);
            } else {
                $subscription->ledger_resume_on = BillingLedgerService::todayFor($subscription->user)->toDateString();
                $subscription->occurrences()->whereNull('paid_at')->where('due_date', '>=', BillingLedgerService::todayFor($subscription->user)->toDateString())
                    ->whereNotNull('voided_at')->update(['voided_at' => null, 'amount_cents' => BillingLedgerService::cents((string) $subscription->price)]);
            }
            $subscription->update([
                'is_active' => !$subscription->is_active,
                'inactivated_at' => !$subscription->is_active ? null : now()
            ]);

            event(new SubscriptionToggled($subscription));

            return $subscription;
        });
    }

    protected function calculateLastBilling(string $lastBilling, ?int $freeTrialDays): Carbon
    {
        return Carbon::parse($lastBilling)
            ->addDays($freeTrialDays ?? 0);
    }
}
