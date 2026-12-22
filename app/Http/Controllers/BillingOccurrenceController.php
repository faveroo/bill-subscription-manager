<?php

namespace App\Http\Controllers;

use App\Services\BillingLedgerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BillingOccurrenceController extends Controller
{
    public function pay(Request $request, int $id, BillingLedgerService $ledger): RedirectResponse
    {
        $validated = $request->validate([
            'paid_amount_cents' => ['nullable', 'integer', 'min:0', 'max:'.BillingLedgerService::MAX_PRICE_CENTS],
        ]);

        $ledger->confirmPayment($request->user(), $id, isset($validated['paid_amount_cents']) ? (int) $validated['paid_amount_cents'] : null);

        return back()->with('success', 'Pagamento confirmado.');
    }
}
