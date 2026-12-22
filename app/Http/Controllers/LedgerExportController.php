<?php

namespace App\Http\Controllers;

use App\Models\BillingHistory;
use App\Models\BillingOccurrence;
use App\Services\BillingLedgerService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class LedgerExportController extends Controller
{
    private const LIMIT = 10000;

    private const COLUMNS = [
        'record_type', 'subscription_id', 'name', 'currency', 'status', 'due_date', 'amount_cents',
        'paid_at', 'paid_amount_cents', 'event_date', 'billing_cycle', 'installment_count', 'source',
    ];

    public function download(Request $request)
    {
        $format = $request->validate(['format' => ['required', 'in:json,csv']])['format'];
        $owner = $request->user();
        $today = CarbonImmutable::today(config('app.timezone'));
        $records = [];

        // Bounded stored facts only; exporting never writes to or generates the ledger.
        // Refuse rather than silently truncating a large account.
        $append = function (array $record) use (&$records): void {
            if (count($records) >= self::LIMIT) {
                throw ValidationException::withMessages(['format' => 'A exportação excede o limite de 10.000 registros.']);
            }
            $records[] = array_replace(array_fill_keys(self::COLUMNS, null), ['currency' => 'BRL'], $record);
        };

        // Every query independently restricts tenant ownership; IDs come from the authenticated account.
        $commitments = $owner->subscriptions()
            ->leftJoin('billing_cycles', 'billing_cycles.id', '=', 'subscriptions.billing_cycle_id')
            ->select('subscriptions.*', 'billing_cycles.name as cycle_name')
            ->orderBy('subscriptions.id')->limit(self::LIMIT + 1);
        foreach ($commitments->cursor() as $subscription) {
            $append([
                'record_type' => 'commitment',
                'subscription_id' => $subscription->id,
                'name' => $subscription->name,
                'status' => $subscription->is_active ? 'active' : 'inactive',
                'due_date' => $subscription->next_billing_date?->toDateString(),
                'amount_cents' => BillingLedgerService::cents((string) $subscription->price),
                'billing_cycle' => $subscription->cycle_name,
                'installment_count' => $subscription->installment_count,
                'source' => $subscription->source,
            ]);
        }

        $occurrences = BillingOccurrence::query()
            ->join('subscriptions', 'subscriptions.id', '=', 'billing_occurrences.subscription_id')
            ->where('subscriptions.user_id', $owner->id)
            ->select('billing_occurrences.*', 'subscriptions.name as commitment_name', 'subscriptions.source')
            ->orderBy('billing_occurrences.id')->limit(self::LIMIT + 1);
        foreach ($occurrences->cursor() as $occurrence) {
            $status = match (true) {
                $occurrence->paid_at !== null => 'confirmed_payment',
                $occurrence->voided_at !== null => 'cancelled',
                $occurrence->due_date->toDateString() < $today->toDateString() => 'overdue_unconfirmed',
                default => 'forecast_unconfirmed',
            };
            $append([
                'record_type' => 'occurrence',
                'subscription_id' => $occurrence->subscription_id,
                'name' => $occurrence->commitment_name,
                'status' => $status,
                'due_date' => $occurrence->due_date->toDateString(),
                'amount_cents' => $occurrence->amount_cents,
                'paid_at' => $occurrence->paid_at?->toIso8601String(),
                'paid_amount_cents' => $occurrence->paid_amount_cents,
                'source' => $occurrence->source,
            ]);
        }

        $legacy = BillingHistory::query()
            ->join('subscriptions', 'subscriptions.id', '=', 'billing_history.subscription_id')
            ->where('subscriptions.user_id', $owner->id)
            ->where('billing_history.user_id', $owner->id)
            ->where('billing_history.type', 'P')->whereNull('billing_occurrence_id')
            ->select('billing_history.*', 'subscriptions.name as commitment_name', 'subscriptions.source')
            ->orderBy('billing_history.id')->limit(self::LIMIT + 1);
        foreach ($legacy->cursor() as $history) {
            $append([
                'record_type' => 'legacy_event',
                'subscription_id' => $history->subscription_id,
                'name' => $history->commitment_name,
                'status' => 'legacy_unverified',
                'event_date' => CarbonImmutable::parse($history->event_date)->toIso8601String(),
                'amount_cents' => self::legacyCents((string) $history->amount),
                'source' => $history->source,
            ]);
        }

        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];

        if ($format === 'json') {
            return response()->json([
                'schema_version' => 1,
                'generated_at' => now()->utc()->toIso8601String(),
                'scope' => 'stored_commitments_and_occurrences',
                'records' => $records,
            ], 200, $headers + ['Content-Disposition' => 'attachment; filename="vencilo-ledger.json"']);
        }

        return response()->streamDownload(function () use ($records) {
            $stream = fopen('php://output', 'wb');
            fputcsv($stream, self::COLUMNS, ',', '"', '');
            foreach ($records as $record) {
                fputcsv($stream, array_map(self::csvCell(...), array_values($record)), ',', '"', '');
            }
            fclose($stream);
        }, 'vencilo-ledger.csv', $headers + ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private static function legacyCents(string $amount): int
    {
        // The legacy history column has two more integer digits than the current ledger.
        if (! preg_match('/^(-?)(\d{1,8})(?:\.(\d{1,2}))?$/D', $amount, $parts)) {
            throw ValidationException::withMessages(['format' => 'Existe um registro histórico com valor inválido.']);
        }

        return ($parts[1] === '-' ? -1 : 1)
            * ((int) $parts[2] * 100 + (int) str_pad($parts[3] ?? '', 2, '0'));
    }

    private static function csvCell(mixed $value): mixed
    {
        // CSV quoting alone does not stop spreadsheet formula interpretation.
        // Protect leading controls, whitespace followed by an operator and Unicode BOM.
        if (is_string($value) && preg_match('/^(?:[\x00-\x20\x7F]|[\s\p{Z}\x{FEFF}]*[=+@＝＋－＠-])/u', $value)) {
            return "'".$value;
        }

        return $value;
    }
}
