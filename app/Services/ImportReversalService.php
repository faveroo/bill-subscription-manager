<?php

namespace App\Services;

use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class ImportReversalService
{
    // Hash only stable persisted commitment and original history facts.
    // Scheduler-maintained next due, notified_at, updated_at and generated
    // forecasts are not included; the manual revision catches even an edit
    // that later restores the original fields.
    public function snapshot(Subscription $subscription): string
    {
        $subscription->refresh();
        $fields = [
            'name', 'billing_cycle_id', 'category_id', 'commitment_kind',
            'installment_count', 'anchor_day', 'serive_url', 'login_identifier',
            'notes', 'source', 'manual_revision', 'is_active',
            'first_due_date', 'last_billing', 'trial_ends_on',
            'renewal_review_on', 'cancellation_deadline_on',
        ];
        $data = [];
        foreach ($fields as $field) {
            $value = $subscription->getAttribute($field);
            $data[$field] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;
        }
        $data['price_cents'] = BillingLedgerService::cents((string) $subscription->price);
        $data['history'] = $subscription->billingHistories()->orderBy('id')->get([
            'id', 'type', 'user_id', 'event_date', 'amount', 'billing_occurrence_id',
        ])->map(fn ($history) => [
            $history->id, $history->type, $history->user_id, $history->event_date,
            (string) $history->amount, $history->billing_occurrence_id,
        ])->all();
        $data['prices'] = $subscription->priceHistory()->orderBy('id')->get(['id', 'amount_cents', 'effective_index'])
            ->map(fn ($price) => [$price->id, $price->amount_cents, $price->effective_index])->all();

        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }

    public function recent(User $owner): array
    {
        return DB::table('reviewed_imports')->where('user_id', $owner->id)->orderByDesc('id')->limit(50)->get()
            ->map(function ($receipt) {
                $ids = json_decode($receipt->subscription_ids, true, flags: JSON_THROW_ON_ERROR);
                $reversed = $receipt->reversed_at !== null;
                $canReverse = !$reversed && $receipt->snapshot_hashes !== null;

                return [
                    'batch_id' => $receipt->batch_id,
                    'created_at' => CarbonImmutable::parse($receipt->created_at, config('app.timezone'))->toIso8601String(),
                    'imported_count' => count($ids),
                    'status' => $reversed ? 'reversed' : ($canReverse ? 'active' : 'legacy_unverifiable'),
                    'reversed_at' => $reversed ? CarbonImmutable::parse($receipt->reversed_at, config('app.timezone'))->toIso8601String() : null,
                    'can_reverse' => $canReverse,
                    'blocked_reason' => !$reversed && !$canReverse ? 'Lote anterior ao registro de evidência de reversão.' : null,
                ];
            })->all();
    }

    public function reverse(User $owner, string $batchId): JsonResponse
    {
        return DB::transaction(function () use ($owner, $batchId) {
            $initial = DB::table('reviewed_imports')->where('user_id', $owner->id)->where('batch_id', $batchId)->first();
            abort_unless($initial, 404);
            $ids = json_decode($initial->subscription_ids, true, flags: JSON_THROW_ON_ERROR);
            if (!is_array($ids) || count($ids) < 1 || count($ids) > 100 || count(array_unique($ids)) !== count($ids)) {
                return $this->conflict();
            }
            // Match reminder lock order (subscription → owner) while locking
            // multiple commitments in a stable order. The owner lock serializes
            // imports and replay; re-read the receipt after both locks.
            $subscriptions = $owner->subscriptions()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            User::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
            $receipt = DB::table('reviewed_imports')->where('user_id', $owner->id)
                ->where('batch_id', $batchId)->lockForUpdate()->first();
            if (!$receipt || $receipt->id !== $initial->id || json_decode($receipt->subscription_ids, true, flags: JSON_THROW_ON_ERROR) !== $ids) {
                return $this->conflict();
            }
            $result = fn (bool $replayed) => response()->json([
                'batch_id' => $batchId, 'status' => 'reversed', 'deactivated_count' => count($ids),
                'subscription_ids' => $ids, 'replayed' => $replayed,
            ]);
            if ($receipt->reversed_at !== null) {
                return $result(true);
            }
            if ($receipt->snapshot_hashes === null) {
                return $this->conflict();
            }
            $hashes = json_decode($receipt->snapshot_hashes, true, flags: JSON_THROW_ON_ERROR);
            if ($subscriptions->count() !== count($ids) || !is_array($hashes) || count($hashes) !== count($ids)) {
                return $this->conflict();
            }

            foreach ($subscriptions as $subscription) {
                $original = $hashes[(string) $subscription->id] ?? null;
                if (!is_string($original) || !$subscription->is_active || $subscription->source !== 'reviewed_import'
                    || $subscription->manual_revision !== 0 || $subscription->inactivated_at !== null
                    || $subscription->occurrences()->where(fn ($query) => $query->whereNotNull('paid_at')
                        ->orWhereNotNull('paid_amount_cents')->orWhereNotNull('voided_at')
                        ->orWhere('amount_cents', '!=', BillingLedgerService::cents((string) $subscription->price)))->exists()
                    || !hash_equals($original, $this->snapshot($subscription))) {
                    return $this->conflict();
                }
            }

            // Every item passed the owner-locked preflight; no delete, refund,
            // remote cancellation, or payment is performed.
            foreach ($subscriptions as $subscription) {
                $subscription->occurrences()->whereNull('paid_at')->whereNull('voided_at')->update(['voided_at' => now()]);
                $subscription->forceFill([
                    'is_active' => false, 'inactivated_at' => now(), 'manual_revision' => 1,
                    'next_billing_date' => null, 'import_reversed_at' => now(),
                ])->saveQuietly();
                app(BillingHistoryService::class)->recordToggle($subscription);
            }
            DB::table('reviewed_imports')->where('id', $receipt->id)->update(['reversed_at' => now()]);

            return $result(false);
        }, 3);
    }

    private function conflict(): JsonResponse
    {
        return response()->json([
            'message' => 'Não foi possível comprovar que todos os compromissos do lote permanecem intactos e sem confirmação de pagamento. Nenhum item foi alterado.',
        ], 409);
    }
}
