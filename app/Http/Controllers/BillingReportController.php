<?php

namespace App\Http\Controllers;

use App\Services\BillingReportService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BillingReportController extends Controller
{
    public function index(Request $request, BillingReportService $reports)
    {
        $validated = $request->validate(['period' => ['nullable', Rule::in([...BillingReportService::PERIODS, 'prior'])]]);
        $period = $validated['period'] ?? 'current';

        return inertia('reports/Index', $reports->load($request->user(), $period === 'prior' ? 'previous' : $period));
    }
}
