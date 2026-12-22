<?php

namespace App\Services;

use App\Models\BillingOccurrence;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\SubscriptionExpiring;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class CheckExpiringSubscriptionService
{
    public static function handle(array $daysBefore = [7, 3, 1, 0]): void
    {
        $daysBefore = array_values(array_unique(array_filter(
            $daysBefore, fn ($lead) => is_int($lead) && $lead >= 0 && $lead <= 30,
        )));

        if ($daysBefore === []) {
            return;
        }

        $now = CarbonImmutable::now('UTC');
        BillingOccurrence::query()
            ->whereNull('paid_at')
            ->whereNull('voided_at')
            ->whereBetween('due_date', [
                $now->subDay()->toDateString(),
                $now->addDays(max($daysBefore) + 1)->toDateString(),
            ])
            ->whereHas('subscription', fn ($q) => $q->where('is_active', true)
                ->whereHas('user', fn ($q) => $q->where('billing_reminders_enabled', true)))
            ->chunkById(100, function ($occurrences) use ($daysBefore, $now) {
                foreach ($occurrences as $candidate) {
                    self::notifyOccurrence($candidate, $daysBefore, $now);
                }
            });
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

            $today = $now->setTimezone($user->billing_reminder_timezone)->toDateString();
            $due = CarbonImmutable::parse($occurrence->due_date)->toDateString();
            $lead = (int) CarbonImmutable::parse($today, 'UTC')->diffInDays(
                CarbonImmutable::parse($due, 'UTC'), false,
            );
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
