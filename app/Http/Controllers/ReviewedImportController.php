<?php

namespace App\Http\Controllers;

use App\Data\Subscription\CreateSubscriptionData;
use App\Models\BillingCycle;
use App\Models\User;
use App\Services\BillingLedgerService;
use App\Services\SubscriptionService;
use App\Services\ImportReversalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ReviewedImportController extends Controller
{
    private const CYCLES = ['Semanal', 'Mensal', 'Trimestral', 'Anual'];

    public function index(Request $request): Response
    {
        $today = BillingLedgerService::todayFor($request->user());
        return Inertia::render('imports/Index', [
            'ledgerToday' => $today->toDateString(),
            'minDueDate' => $today->subYears(5)->toDateString(),
            'maxDueDate' => $today->addYears(10)->toDateString(),
            'billingCycles' => BillingCycle::query()->whereIn('name', self::CYCLES)->orderBy('id')->get(['id', 'name']),
            'importBatches' => app(ImportReversalService::class)->recent($request->user()),
        ]);
    }

    public function reverse(Request $request, string $batchId, ImportReversalService $reversal): JsonResponse
    {
        abort_unless($request->isJson(), 415);
        $input = $request->json()->all();
        if (array_keys($input) !== ['confirm'] || $input['confirm'] !== true || $request->allFiles() !== []) {
            throw ValidationException::withMessages(['confirm' => 'Confirme explicitamente a reversão do lote.']);
        }

        return $reversal->reverse($request->user(), strtolower($batchId));
    }

    public function store(Request $request, SubscriptionService $subscriptions): JsonResponse
    {
        abort_unless($request->isJson(), 415);
        abort_if(strlen($request->getContent()) > 160_000, 413);

        // Only reviewed candidates travel to the server; never accept a raw file or statement metadata.
        $input = $request->json()->all();
        if (array_diff(array_keys($input), ['batch_id', 'rows']) !== [] || $request->allFiles() !== []) {
            throw ValidationException::withMessages(['rows' => 'Envie somente os compromissos revisados.']);
        }

        $data = validator($input, [
            'batch_id' => ['required', 'uuid'],
            'rows' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'rows.*' => ['required', 'array:name,amount_cents,billing_cycle_id,first_due_date,installment_count'],
            'rows.*.name' => ['required', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/u'],
            'rows.*.amount_cents' => ['required', 'integer', 'min:1', 'max:'.BillingLedgerService::MAX_PRICE_CENTS],
            'rows.*.billing_cycle_id' => ['required', 'integer', 'min:1'],
            'rows.*.first_due_date' => ['required', 'date_format:Y-m-d'],
            'rows.*.installment_count' => ['nullable', 'integer', 'min:1', 'max:600'],
        ])->validate();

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
        $userId = $request->user()->id;
        $today = BillingLedgerService::todayFor($request->user());
        $batchId = strtolower($data['batch_id']);

        return DB::transaction(function () use ($subscriptions, $userId, $batchId, $fingerprint, $rows, $today) {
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
                $subscription = $subscriptions->create(new CreateSubscriptionData(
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
                $hashes[(string) $subscription->id] = app(ImportReversalService::class)->snapshot($subscription);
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
