<?php

namespace App\Data\Subscription;

use App\Http\Requests\SubscriptionEditRequest;
use App\Models\Subscription;

class UpdateSubscriptionData
{
    public function __construct(
        public ?string $name = null,
        public ?string $price = null,
        public ?int $billingCycleId = null,
        public ?string $lastBilling = null,
        public ?int $category = null,
        public bool $resetNotifiedAt = false,
        public array $commitmentMetadata = [],
    ) {}

    public static function fromRequest(SubscriptionEditRequest $request): self
    {
        $validated = $request->validated();

        return new self(
            name: $validated['name'],
            price: (string) $validated['price'],
            billingCycleId: (int) $validated['billing_cycle_id'],
            lastBilling: $validated['last_billing'],
            category: isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            commitmentMetadata: array_intersect_key($validated, array_flip([
                'commitment_kind', 'installment_count', 'trial_ends_on', 'renewal_review_on', 'cancellation_deadline_on',
            ])),
        );
    }

    public static function forBillingRollForward(Subscription $subscription): self
    {
        return new self(
            billingCycleId: $subscription->billing_cycle_id,
            lastBilling: $subscription->next_billing_date?->toDateString(),
            resetNotifiedAt: true,
        );
    }
}
