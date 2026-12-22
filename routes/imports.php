<?php

use App\Http\Controllers\LedgerExportController;
use App\Http\Controllers\ReviewedImportController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/imports', [ReviewedImportController::class, 'index'])->name('imports.index');
    Route::post('/imports', [ReviewedImportController::class, 'store'])->middleware('throttle:10,1')->name('imports.store');
    Route::post('/imports/{batchId}/reverse', [ReviewedImportController::class, 'reverse'])->whereUuid('batchId')->middleware('throttle:10,1')->name('imports.reverse');
    Route::get('/exports/ledger', [LedgerExportController::class, 'download'])->middleware('throttle:10,1')->name('exports.ledger');
});
