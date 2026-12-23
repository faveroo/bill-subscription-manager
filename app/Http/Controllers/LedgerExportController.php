<?php

namespace App\Http\Controllers;

use App\Http\Requests\LedgerExportRequest;
use App\Services\LedgerExportService;

class LedgerExportController extends Controller
{
    public function download(LedgerExportRequest $request, LedgerExportService $exports)
    {
        $format = $request->validated('format');
        $records = $exports->records($request->user());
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
            fputcsv($stream, LedgerExportService::COLUMNS, ',', '"', '');
            foreach ($records as $record) {
                fputcsv($stream, array_map(LedgerExportService::csvCell(...), array_values($record)), ',', '"', '');
            }
            fclose($stream);
        }, 'vencilo-ledger.csv', $headers + ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

}
