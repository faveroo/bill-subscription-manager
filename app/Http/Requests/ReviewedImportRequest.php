<?php

namespace App\Http\Requests;

use App\Services\BillingLedgerService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class ReviewedImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        abort_unless($this->isJson(), 415);
        abort_if(strlen($this->getContent()) > 160_000, 413);

        // Only reviewed candidates travel to the server; never accept a raw file or statement metadata.
        $input = $this->json()->all();
        if (array_diff(array_keys($input), ['batch_id', 'rows']) !== [] || $this->allFiles() !== []) {
            throw ValidationException::withMessages(['rows' => 'Envie somente os compromissos revisados.']);
        }
    }

    public function validationData(): array
    {
        // Ignore URL parameters; only an explicitly reviewed JSON body is accepted.
        return $this->json()->all();
    }

    public function rules(): array
    {
        return [
            'batch_id' => ['required', 'uuid'],
            'rows' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'rows.*' => ['required', 'array:name,amount_cents,billing_cycle_id,first_due_date,installment_count'],
            'rows.*.name' => ['required', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/u'],
            'rows.*.amount_cents' => ['required', 'integer', 'min:1', 'max:'.BillingLedgerService::MAX_PRICE_CENTS],
            'rows.*.billing_cycle_id' => ['required', 'integer', 'min:1'],
            'rows.*.first_due_date' => ['required', 'date_format:Y-m-d'],
            'rows.*.installment_count' => ['nullable', 'integer', 'min:1', 'max:600'],
        ];
    }
}
