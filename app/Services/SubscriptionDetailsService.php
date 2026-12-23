<?php

namespace App\Services;

use App\Models\User;

class SubscriptionDetailsService
{
    public function __construct(private BillingLedgerService $ledger) {}

    public function load(User $user, int $id): ?array
    {
        $subscription = $user->subscriptions()->with('billingCycle', 'category')->find($id);
        if (!$subscription) {
            return null;
        }

        $today = BillingLedgerService::todayFor($user);
        $this->ledger->generateThrough($subscription, $today->endOfMonth());
        $subscription->refresh();
        $subscription->total_paid = $subscription->occurrences()->whereNotNull('paid_at')->sum('paid_amount_cents') / 100;
        $occurrences = $subscription->occurrences()->whereNull('voided_at')->with('subscription')->orderBy('due_date')->get()
            ->map(fn ($occurrence) => $occurrence->payload($today));

        return [
            'subscription' => $subscription,
            'occurrences' => $occurrences,
            'ledgerToday' => $today->toDateString(),
            'priceHistory' => $subscription->priceHistory()->orderBy('id')->get(),
        ];
    }
}
