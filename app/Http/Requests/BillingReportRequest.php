<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Services\BillingReportService;
use Illuminate\Validation\Rule;

class BillingReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ['period' => ['nullable', Rule::in([...BillingReportService::PERIODS, 'prior'])]];
    }
}
