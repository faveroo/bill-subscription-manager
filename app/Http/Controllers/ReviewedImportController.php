<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReviewedImportRequest;
use App\Http\Requests\ReverseReviewedImportRequest;
use App\Models\BillingCycle;
use App\Services\BillingLedgerService;
use App\Services\ImportReversalService;
use App\Services\ReviewedImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReviewedImportController extends Controller
{
    public function index(Request $request, ImportReversalService $reversal): Response
    {
        $today = BillingLedgerService::todayFor($request->user());
        return Inertia::render('imports/Index', [
            'ledgerToday' => $today->toDateString(),
            'minDueDate' => $today->subYears(5)->toDateString(),
            'maxDueDate' => $today->addYears(10)->toDateString(),
            'billingCycles' => BillingCycle::query()->whereIn('name', ReviewedImportService::CYCLES)->orderBy('id')->get(['id', 'name']),
            'importBatches' => $reversal->recent($request->user()),
        ]);
    }


    public function reverse(ReverseReviewedImportRequest $request, string $batchId, ImportReversalService $reversal): JsonResponse
    {
        return $reversal->reverse($request->user(), strtolower($batchId));
    }

    public function store(ReviewedImportRequest $request, ReviewedImportService $imports): JsonResponse
    {
        return $imports->store($request->user(), $request->validated());
    }
}
