<?php

namespace App\Http\Controllers;

use App\Services\BillingLedgerService;
use Illuminate\Http\RedirectResponse;
use App\Http\Requests\ConfirmPaymentRequest;

class BillingOccurrenceController extends Controller
{
    public function pay(ConfirmPaymentRequest $request, int $id, BillingLedgerService $ledger): RedirectResponse
    {
        $validated = $request->validated();

        $ledger->confirmPayment($request->user(), $id, isset($validated['paid_amount_cents']) ? (int) $validated['paid_amount_cents'] : null);

        return back()->with('success', 'Pagamento confirmado.');
    }
}
