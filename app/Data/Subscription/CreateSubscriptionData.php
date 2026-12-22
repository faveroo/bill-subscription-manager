<?php

namespace App\Data\Subscription;

use App\Http\Requests\SubscriptionRequest;
use App\Services\BillingLedgerService;

class CreateSubscriptionData
{
    public function __construct(
        public string $name,
        public string $price,
        public string $lastBilling,
        public ?int $category,
        public int $billingCycle,
        public int $userId,
        public string $service_url,
        public string $login_identifier,
        public string $notes,
        public ?int $freeTrialDays,
        public ?string $firstDueDate = null,
        public ?int $installmentCount = null,
        public ?string $commitmentKind = null,
        public ?string $trialEndsOn = null,
        public ?string $renewalReviewOn = null,
        public ?string $cancellationDeadlineOn = null
    ) {}

    public static function fromRequest(SubscriptionRequest $request): self
    {
        $validated = $request->validated();

        return new self(
            name: $validated['name'],
            price: (string) $validated['price'],
            lastBilling: $validated['last_billing'] ?? BillingLedgerService::todayFor($request->user())->toDateString(),
            billingCycle: $validated['billing_cycle_id'],
            category: $validated['category_id'] ?? null,
            service_url: $validated['service_url'] ?? '',
            login_identifier: $validated['login_identifier'] ?? '',
            notes: $validated['notes'] ?? '',
            userId: auth()->id(),
            freeTrialDays: $validated['free_trial_days'] ?? null,
            firstDueDate: $validated['first_due_date'] ?? null,
            installmentCount: $validated['installment_count'] ?? null,
            commitmentKind: $validated['commitment_kind'] ?? null,
            trialEndsOn: $validated['trial_ends_on'] ?? null,
            renewalReviewOn: $validated['renewal_review_on'] ?? null,
            cancellationDeadlineOn: $validated['cancellation_deadline_on'] ?? null
        );
    }
}
