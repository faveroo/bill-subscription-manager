<?php

namespace App\Http\Controllers;

use App\Data\Subscription\CreateSubscriptionData;
use App\Models\BillingCycle;
use App\Models\User;
use App\Services\BillingLedgerService;
use App\Services\SubscriptionService;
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

    public function index(): Response
    {
        return Inertia::render('imports/Index', [
            'minDueDate' => today()->subYears(5)->toDateString(),
            'maxDueDate' => today()->addYears(10)->toDateString(),
            'billingCycles' => BillingCycle::query()->whereIn('name', self::CYCLES)->orderBy('id')->get(['id', 'name']),
        ]);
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
        // Preserve the row sequence and multiplicity: two deliberately reviewed rows may be identical.
        $rows = array_map(static fn (array $row) => [
            'name' => $row['name'],
            'amount_cents' => (int) $row['amount_cents'],
            'billing_cycle_id' => (int) $row['billing_cycle_id'],
            'first_due_date' => $row['first_due_date'],
            'installment_count' => isset($row['installment_count']) ? (int) $row['installment_count'] : null,
        ], $data['rows']);
        $fingerprint = hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
        $userId = $request->user()->id;
        $batchId = strtolower($data['batch_id']);

        return DB::transaction(function () use ($subscriptions, $userId, $batchId, $fingerprint, $rows) {
            User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();
            $receipt = DB::table('reviewed_imports')->where('user_id', $userId)->where('batch_id', $batchId)->first();

            if ($receipt) {
                if (! hash_equals($receipt->fingerprint, $fingerprint)) {
                    return response()->json(['message' => 'Este identificador já pertence a outro lote.'], 409);
                }

                $ids = json_decode($receipt->subscription_ids, true, flags: JSON_THROW_ON_ERROR);

                return response()->json(['imported_count' => count($ids), 'subscription_ids' => $ids, 'replayed' => true]);
            }

            validator(['rows' => $rows], [
                'rows.*.billing_cycle_id' => ['required', Rule::exists('billing_cycles', 'id')->whereIn('name', self::CYCLES)],
                'rows.*.first_due_date' => ['after_or_equal:'.today()->subYears(5)->toDateString(), 'before_or_equal:'.today()->addYears(10)->toDateString()],
            ])->validate();

            $ids = [];
            foreach ($rows as $row) {
                $subscription = $subscriptions->create(new CreateSubscriptionData(
                    name: $row['name'],
                    price: BillingLedgerService::decimal($row['amount_cents']),
                    lastBilling: today()->toDateString(),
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
            }
            DB::table('reviewed_imports')->insert([
                'user_id' => $userId,
                'batch_id' => $batchId,
                'fingerprint' => $fingerprint,
                'subscription_ids' => json_encode($ids, JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);

            return response()->json(['imported_count' => count($ids), 'subscription_ids' => $ids, 'replayed' => false], 201);
        }, 3);
    }
}
