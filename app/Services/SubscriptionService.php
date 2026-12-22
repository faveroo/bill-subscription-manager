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
use App\Enums\CommitmentKind;

class SubscriptionService
{
    public function create(CreateSubscriptionData $data): Subscription
    {
        return DB::transaction(function () use ($data) {
            // Serialize owner-level creation with import overlap checks.
            // Deliberate manual duplicates are still allowed.
            $user = User::query()->lockForUpdate()->findOrFail($data->userId);
            $lastBilling = $this->calculateLastBilling(
                $data->lastBilling,
                $data->firstDueDate ? null : $data->freeTrialDays
            );

            $kind = $data->commitmentKind ?? ($data->installmentCount ? CommitmentKind::Installment->value : CommitmentKind::Fixed->value);
            $this->validateKind($kind, $data->installmentCount);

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
                'commitment_kind' => $kind,
                'trial_ends_on' => $data->trialEndsOn,
                'renewal_review_on' => $data->renewalReviewOn,
                'cancellation_deadline_on' => $data->cancellationDeadlineOn,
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
            if ($subscription->import_reversed_at) {
                throw ValidationException::withMessages(['name' => 'Este compromisso pertence a um lote revertido.']);
            }
            $generated = $subscription->occurrences()->exists();
            $scheduleChanged = ($data->billingCycleId !== null && $data->billingCycleId !== $subscription->billing_cycle_id)
                || ($data->lastBilling !== null && $data->lastBilling !== $subscription->last_billing?->toDateString());
            if ($generated && $scheduleChanged) {
                throw ValidationException::withMessages(['billing_cycle_id' => 'Este compromisso possui cobranças registradas; altere somente nome, categoria ou preço.']);
            }
            $metadata = array_intersect_key($data->commitmentMetadata, array_flip([
                'commitment_kind', 'installment_count', 'trial_ends_on', 'renewal_review_on', 'cancellation_deadline_on',
            ]));
            if (array_key_exists('commitment_kind', $metadata) || array_key_exists('installment_count', $metadata)) {
                $kind = $metadata['commitment_kind'] ?? $subscription->commitment_kind;
                $count = array_key_exists('installment_count', $metadata) ? $metadata['installment_count'] : $subscription->installment_count;
                $count = $count === null ? null : (int) $count;
                if ($kind !== CommitmentKind::Installment->value && !array_key_exists('installment_count', $metadata)) {
                    $count = null;
                }
                $this->validateKind($kind, $count);
                if ($generated && $count !== $subscription->installment_count) {
                    throw ValidationException::withMessages(['installment_count' => 'Não altere o total de parcelas após o registro de cobranças.']);
                }
                $metadata['commitment_kind'] = $kind;
                $metadata['installment_count'] = $count;
            }
            $subscription->fill($metadata);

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
            $subscription->manual_revision = $subscription->manual_revision + 1;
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
            if ($subscription->import_reversed_at) {
                throw ValidationException::withMessages(['error' => 'Um compromisso de lote revertido não pode ser reativado.']);
            }
            if ($subscription->is_active) {
                $subscription->occurrences()->whereNull('paid_at')->where('due_date', '>=', BillingLedgerService::todayFor($subscription->user)->toDateString())
                    ->whereNull('voided_at')->update(['voided_at' => now()]);
            } else {
                $subscription->ledger_resume_on = BillingLedgerService::todayFor($subscription->user)->toDateString();
                $subscription->occurrences()->whereNull('paid_at')->where('due_date', '>=', BillingLedgerService::todayFor($subscription->user)->toDateString())
                    ->whereNotNull('voided_at')->update(['voided_at' => null, 'amount_cents' => BillingLedgerService::cents((string) $subscription->price)]);
            }
            $subscription->manual_revision = $subscription->manual_revision + 1;
            $subscription->update([
                'is_active' => !$subscription->is_active,
                'inactivated_at' => !$subscription->is_active ? null : now()
            ]);

            event(new SubscriptionToggled($subscription));

            return $subscription;
        });
    }

    private function validateKind(string $kind, ?int $count): void
    {
        if (!CommitmentKind::tryFrom($kind)) {
            throw ValidationException::withMessages(['commitment_kind' => 'Tipo de compromisso inválido.']);
        }
        if ($kind === CommitmentKind::Installment->value && ($count === null || $count < 1 || $count > 600)) {
            throw ValidationException::withMessages(['installment_count' => 'Informe de 1 a 600 parcelas.']);
        }
        if ($kind !== CommitmentKind::Installment->value && $count !== null) {
            throw ValidationException::withMessages(['installment_count' => 'Somente compromissos parcelados têm quantidade de parcelas.']);
        }
    }

    protected function calculateLastBilling(string $lastBilling, ?int $freeTrialDays): Carbon
    {
        return Carbon::parse($lastBilling)
            ->addDays($freeTrialDays ?? 0);
    }
}
