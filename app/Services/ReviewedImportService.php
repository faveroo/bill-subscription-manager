<?php

namespace App\Services;

use App\Data\Subscription\CreateSubscriptionData;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ReviewedImportService
{
    public const CYCLES = ['Semanal', 'Mensal', 'Trimestral', 'Anual'];

    public function __construct(private SubscriptionService $subscriptions, private ImportReversalService $reversal) {}

    public function store(User $owner, array $data): JsonResponse
    {
        // Canonical key order and integer types ensure equivalent JSON retries match.
        // Preserve multiplicity while treating a reordered identical review as replay.
        $rows = array_map(static fn (array $row) => [
            'name' => $row['name'],
            'amount_cents' => (int) $row['amount_cents'],
            'billing_cycle_id' => (int) $row['billing_cycle_id'],
            'first_due_date' => $row['first_due_date'],
            'installment_count' => isset($row['installment_count']) ? (int) $row['installment_count'] : null,
        ], $data['rows']);
        $canonical = array_map(static fn (array $row) => json_encode($row, JSON_THROW_ON_ERROR), $rows);
        sort($canonical, SORT_STRING);
        $fingerprint = hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR));
        $userId = $owner->id;
        $today = BillingLedgerService::todayFor($owner);
        $batchId = strtolower($data['batch_id']);

        return DB::transaction(function () use ($userId, $batchId, $fingerprint, $rows, $today) {
            $owner = User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();
            $receipt = DB::table('reviewed_imports')->where('user_id', $userId)->where('batch_id', $batchId)->first();

            if ($receipt) {
                if ($receipt->reversed_at !== null) {
                    return response()->json(['message' => 'Este lote foi revertido e não pode ser repetido.', 'status' => 'reversed'], 409);
                }
                if (! hash_equals($receipt->fingerprint, $fingerprint)) {
                    return response()->json(['message' => 'Este identificador já pertence a outro lote.'], 409);
                }

                $ids = json_decode($receipt->subscription_ids, true, flags: JSON_THROW_ON_ERROR);

                return response()->json(['imported_count' => count($ids), 'subscription_ids' => $ids, 'replayed' => true]);
            }
            $sameReview = DB::table('reviewed_imports')->where('user_id', $userId)->where('fingerprint', $fingerprint)->first();
            if ($sameReview) {
                if ($sameReview->reversed_at !== null) {
                    return response()->json(['message' => 'Este lote foi revertido e não pode ser repetido.', 'status' => 'reversed'], 409);
                }
                $ids = json_decode($sameReview->subscription_ids, true, flags: JSON_THROW_ON_ERROR);
                return response()->json(['imported_count' => count($ids), 'subscription_ids' => $ids, 'replayed' => true]);
            }

            validator(['rows' => $rows], [
                'rows.*.billing_cycle_id' => ['required', Rule::exists('billing_cycles', 'id')->whereIn('name', self::CYCLES)],
                'rows.*.first_due_date' => ['after_or_equal:'.$today->subYears(5)->toDateString(), 'before_or_equal:'.$today->addYears(10)->toDateString()],
            ])->validate();

            foreach ($rows as $row) {
                // Exact overlaps are rejected as a unit instead of guessing whether
                // two equal subscriptions refer to the same service.
                $overlap = $owner->subscriptions()->where('name', $row['name'])
                    ->where('price', BillingLedgerService::decimal($row['amount_cents']))
                    ->where('billing_cycle_id', $row['billing_cycle_id'])
                    ->where(function ($query) use ($row) {
                        $query->whereDate('first_due_date', $row['first_due_date'])
                            ->orWhere(fn ($legacy) => $legacy->whereNull('first_due_date')->whereDate('next_billing_date', $row['first_due_date']));
                    })->exists();
                if ($overlap) {
                    return response()->json(['message' => 'Há um compromisso igual a um item revisado. Nenhum item foi importado; confira os existentes e selecione somente os novos.'], 409);
                }
            }

            $ids = [];
            $hashes = [];
            foreach ($rows as $row) {
                $subscription = $this->subscriptions->create(new CreateSubscriptionData(
                    name: $row['name'],
                    price: BillingLedgerService::decimal($row['amount_cents']),
                    lastBilling: $today->toDateString(),
                    category: null,
                    billingCycle: $row['billing_cycle_id'],
                    userId: $userId,
                    service_url: '',
                    login_identifier: '',
                    notes: '',
                    freeTrialDays: null,
                    firstDueDate: $row['first_due_date'],
                    installmentCount: $row['installment_count'],
                ));
                $subscription->forceFill(['source' => 'reviewed_import'])->saveQuietly();
                $ids[] = $subscription->id;
                $hashes[(string) $subscription->id] = $this->reversal->snapshot($subscription);
            }
            DB::table('reviewed_imports')->insert([
                'user_id' => $userId,
                'batch_id' => $batchId,
                'fingerprint' => $fingerprint,
                'subscription_ids' => json_encode($ids, JSON_THROW_ON_ERROR),
                'snapshot_hashes' => json_encode((object) $hashes, JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);

            return response()->json(['imported_count' => count($ids), 'subscription_ids' => $ids, 'replayed' => false], 201);
        }, 3);
    }
}
