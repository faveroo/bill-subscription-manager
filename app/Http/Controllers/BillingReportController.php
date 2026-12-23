<?php

namespace App\Http\Controllers;

use App\Services\BillingReportService;
use App\Http\Requests\BillingReportRequest;

class BillingReportController extends Controller
{
    public function index(BillingReportRequest $request, BillingReportService $reports)
    {
        $validated = $request->validated();
        $period = $validated['period'] ?? 'current';

        return inertia('reports/Index', $reports->load($request->user(), $period === 'prior' ? 'previous' : $period));
    }
}
