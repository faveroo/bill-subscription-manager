<?php

namespace App\Services;

use App\Models\BillingOccurrence;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\SubscriptionDeadlineApproaching;
use App\Notifications\SubscriptionExpiring;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class CheckExpiringSubscriptionService
{
    private const DEADLINE_FIELDS = [
        'trial_end' => 'trial_ends_on',
        'renewal_review' => 'renewal_review_on',
        'cancellation_deadline' => 'cancellation_deadline_on',
    ];

    public static function handle(array $daysBefore = [7, 3, 1, 0]): void
    {
        $daysBefore = array_values(array_unique(array_filter(
            $daysBefore, fn ($lead) => is_int($lead) && $lead >= 0 && $lead <= 30,
        )));

        if ($daysBefore === []) {
            return;
        }

        $now = CarbonImmutable::now('UTC');
        $dateWindow = [
            $now->subDay()->toDateString(),
            $now->addDays(max($daysBefore) + 1)->toDateString(),
        ];
        BillingOccurrence::query()
            ->whereNull('paid_at')
            ->whereNull('voided_at')
            ->whereBetween('due_date', $dateWindow)
            ->whereHas('subscription', fn ($q) => $q->where('is_active', true)
                ->whereHas('user', fn ($q) => $q->where('billing_reminders_enabled', true)))
            ->chunkById(100, function ($occurrences) use ($daysBefore, $now) {
                foreach ($occurrences as $candidate) {
                    self::notifyOccurrence($candidate, $daysBefore, $now);
                }
            });

        // One-shot decision dates are separate from projected charges and never
        // change subscription state, even when they share a civil date.
        Subscription::query()->where('is_active', true)
            ->whereHas('user', fn ($q) => $q->where('billing_reminders_enabled', true))
            ->where(function ($query) use ($dateWindow) {
                foreach (self::DEADLINE_FIELDS as $field) {
                    $query->orWhereBetween($field, $dateWindow);
                }
            })->chunkById(100, function ($subscriptions) use ($daysBefore, $now) {
                foreach ($subscriptions as $subscription) {
                    self::notifyDeadlines($subscription, $daysBefore, $now);
                }
            });
    }

    private static function leadDays(User $user, string $date, CarbonImmutable $now): int
    {
        $today = BillingLedgerService::todayFor($user, $now)->toDateString();

        return (int) CarbonImmutable::parse($today, 'UTC')->diffInDays(
            CarbonImmutable::parse($date, 'UTC'), false,
        );
    }

    private static function notifyDeadlines(Subscription $candidate, array $daysBefore, CarbonImmutable $now): void
    {
        DB::transaction(function () use ($candidate, $daysBefore, $now) {
            // Re-read the current dates and preferences under the domain lock.
            $subscription = Subscription::query()->whereKey($candidate->id)->lockForUpdate()->first();
            if (!$subscription || !$subscription->is_active) {
                return;
            }
            $user = User::query()->whereKey($subscription->user_id)->lockForUpdate()->first();
            if (!$user || !$user->billing_reminders_enabled) {
                return;
            }
            foreach (self::DEADLINE_FIELDS as $kind => $field) {
                if ($subscription->{$field} === null) {
                    continue;
                }
                $date = CarbonImmutable::parse($subscription->{$field})->toDateString();
                $lead = self::leadDays($user, $date, $now);
                if (!in_array($lead, $daysBefore, true)) {
                    continue;
                }
                $id = Uuid::uuid5(Uuid::NAMESPACE_OID, "billing-deadline:{$user->id}:{$subscription->id}:{$kind}:{$date}:{$lead}")->toString();
                if ($user->notifications()->whereKey($id)->exists()) {
                    continue;
                }
                $notification = new SubscriptionDeadlineApproaching($subscription->id, $subscription->name, $kind, $date, $lead);
                $notification->id = $id;
                $user->notifyNow($notification);
            }
        }, 3);
    }

    private static function notifyOccurrence(BillingOccurrence $candidate, array $daysBefore, CarbonImmutable $now): void
    {
        DB::transaction(function () use ($candidate, $daysBefore, $now) {
            // Lock the subscription first, then its occurrence, matching domain mutation order.
            $subscription = Subscription::query()->whereKey($candidate->subscription_id)->lockForUpdate()->first();
            if (!$subscription || !$subscription->is_active) {
                return;
            }

            $user = User::query()->whereKey($subscription->user_id)->lockForUpdate()->first();
            if (!$user || !$user->billing_reminders_enabled) {
                return;
            }

            $occurrence = BillingOccurrence::query()->whereKey($candidate->id)
                ->where('subscription_id', $subscription->id)->lockForUpdate()->first();
            if (!$occurrence || $occurrence->paid_at !== null || $occurrence->voided_at !== null) {
                return;
            }

            $due = CarbonImmutable::parse($occurrence->due_date)->toDateString();
            $lead = self::leadDays($user, $due, $now);
            if (!in_array($lead, $daysBefore, true)) {
                return;
            }

            // A stable UUID is both the notification ID and a database uniqueness key.
            // This avoids a separate receipt/outbox for database-only delivery.
            $id = Uuid::uuid5(Uuid::NAMESPACE_OID, "billing-due:{$user->id}:{$occurrence->id}:{$due}:{$lead}")->toString();
            if ($user->notifications()->whereKey($id)->exists()) {
                return;
            }

            $notification = new SubscriptionExpiring(
                subscriptionId: $subscription->id,
                subscriptionName: $subscription->name,
                nextBillingDate: $due,
                daysBefore: $lead,
                occurrenceId: $occurrence->id,
            );
            $notification->id = $id;

            // Persist synchronously within the transaction; never queue external email.
            $user->notifyNow($notification);
        }, 3);
    }
}
