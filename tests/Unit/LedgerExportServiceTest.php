<?php

use App\Services\LedgerExportService;

test('csv export cells preserve facts and neutralize spreadsheet formulas', function () {
    expect(LedgerExportService::csvCell('Normal service'))->toBe('Normal service')
        ->and(LedgerExportService::csvCell('=1+1'))->toBe("'=1+1")
        ->and(LedgerExportService::csvCell('  @SUM(1)'))->toBe("'  @SUM(1)")
        ->and(LedgerExportService::csvCell('＝TEST()'))->toBe("'＝TEST()")
        ->and(LedgerExportService::csvCell(1299))->toBe(1299)
        ->and(LedgerExportService::csvCell(null))->toBeNull();
});
