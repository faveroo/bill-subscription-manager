<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Services\BillingLedgerService;

class ConfirmPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'paid_amount_cents' => ['nullable', 'integer', 'min:0', 'max:'.BillingLedgerService::MAX_PRICE_CENTS],
        ];
    }
}
