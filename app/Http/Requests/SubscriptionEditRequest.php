<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use App\Services\BillingLedgerService;
use App\Models\Subscription;
use App\Enums\CommitmentKind;
use Illuminate\Validation\Rule;

class SubscriptionEditRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $subscription = $this->route('subscription');

        return $subscription instanceof Subscription && $this->user()?->id === $subscription->user_id;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules()
    {
        $today = BillingLedgerService::todayFor($this->user());

        return [
            'name' => ['required', 'string', 'max:255'],
            'price' => ['required', 'regex:/^\d{1,6}(?:\.\d{1,2})?$/D'],
            'billing_cycle_id' => ['required', 'exists:billing_cycles,id'],
            'last_billing' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.BillingLedgerService::todayFor($this->user())->toDateString()],
            'category_id' => ['nullable', 'exists:categories,id'],
            'commitment_kind' => ['sometimes', 'required', Rule::enum(CommitmentKind::class)],
            'installment_count' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:600'],
            'trial_ends_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.$today->subYears(5)->toDateString(), 'before_or_equal:'.$today->addYears(10)->toDateString()],
            'renewal_review_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.$today->subYears(5)->toDateString(), 'before_or_equal:'.$today->addYears(10)->toDateString()],
            'cancellation_deadline_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.$today->subYears(5)->toDateString(), 'before_or_equal:'.$today->addYears(10)->toDateString()],
        ];
    }

    public function messages()
    {
        return [
            'last_billing.date_format' => 'O campo data do último pagamento deve estar no formato Y-m-d.',
            'last_billing.before_or_equal' => 'A data do último pagamento não pode ser no futuro.',
        ];
    }
}
