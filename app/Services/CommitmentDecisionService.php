<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;

class CommitmentDecisionService
{
    public function list(User $owner, CarbonImmutable $today): array
    {
        $end = $today->addDays(30)->toDateString();
        $items = [];
        $truncated = false;
        foreach ([
            'trial_ends_on' => 'trial_end',
            'renewal_review_on' => 'renewal_review',
            'cancellation_deadline_on' => 'cancellation_deadline',
        ] as $field => $kind) {
            $subscriptions = $owner->subscriptions()->where('is_active', true)
                ->whereNotNull($field)->where($field, '<=', $end)
                ->select(['id', 'name', $field])->orderBy($field)->orderBy('id')->limit(101)->get();
            if ($subscriptions->count() > 100) {
                $truncated = true;
            }
            foreach ($subscriptions->take(100) as $subscription) {
                $date = $subscription->{$field}->toDateString();
                $items[] = [
                    'subscription_id' => $subscription->id,
                    'name' => $subscription->name,
                    'kind' => $kind,
                    'due_date' => $date,
                    'status' => $date < $today->toDateString() ? 'overdue' : 'pending',
                ];
            }
        }
        usort($items, fn ($a, $b) => [$a['due_date'], $a['subscription_id'], $a['kind']] <=> [$b['due_date'], $b['subscription_id'], $b['kind']]);

        return ['decisionDeadlines' => array_slice($items, 0, 100), 'decisionDeadlinesTruncated' => $truncated || count($items) > 100];
    }
}
