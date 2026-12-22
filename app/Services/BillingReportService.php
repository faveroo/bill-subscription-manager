<?php

namespace App\Services;

use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;

class BillingReportService
{
    public const PERIODS = ['current', 'previous', '30', '90', '365'];

    public function load(User $owner, string $period): array
    {
        $today = BillingLedgerService::todayFor($owner);
        [$from, $through] = match ($period) {
            'previous' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()],
            '30', '90', '365' => [$today->subDays((int) $period - 1), $today],
            default => [$today->startOfMonth(), $today->endOfMonth()],
        };
        $start = $from->toDateString();
        $end = $through->toDateString();
        $civilToday = $today->toDateString();
        $scope = fn ($query) => $query->whereNull('voided_at')->whereBetween('due_date', [$start, $end]);
        $zero = [
            'due_cents' => 0, 'confirmed_cents' => 0, 'pending_cents' => 0, 'overdue_cents' => 0, 'projected_cents' => 0,
        ];
        $totals = $zero;
        $rows = [];
        $rowCount = 0;

        // Aggregate confirmed and estimated amounts inside SQL, then compute
        // only missing anchored dates in the requested window. This GET never
        // writes checkpoints or generates stored obligations.
        $owner->subscriptions()->with('billingCycle')
            ->withMax('occurrences', 'installment_index')
            ->withSum(['occurrences as due_cents' => $scope], 'amount_cents')
            ->withSum(['occurrences as confirmed_cents' => fn ($query) => $scope($query)->whereNotNull('paid_at')], 'paid_amount_cents')
            ->withSum(['occurrences as pending_cents' => fn ($query) => $scope($query)->whereNull('paid_at')->where('due_date', '>=', $civilToday)], 'amount_cents')
            ->withSum(['occurrences as overdue_cents' => fn ($query) => $scope($query)->whereNull('paid_at')->where('due_date', '<', $civilToday)], 'amount_cents')
            ->chunkById(200, function ($subscriptions) use (&$totals, &$rows, &$rowCount, $from, $through, $today, $zero) {
                foreach ($subscriptions as $subscription) {
                    $sums = $zero;
                    foreach (['due_cents', 'confirmed_cents', 'pending_cents', 'overdue_cents'] as $key) {
                        $sums[$key] = (int) $subscription->{$key};
                    }
                    $this->projectMissing($subscription, $from, $through, $today, $sums);
                    foreach ($sums as $key => $value) {
                        $totals[$key] += $value;
                    }
                    // Include zero-priced commitments that have a real expected
                    // occurrence only when they have monetary impact, so the
                    // financial ranking remains useful and bounded.
                    if ($sums['due_cents'] === 0 && $sums['confirmed_cents'] === 0) {
                        continue;
                    }
                    $rowCount++;
                    $rows[] = [
                        'subscription_id' => $subscription->id,
                        'name' => $subscription->name,
                        'kind' => $subscription->commitment_kind,
                        ...$sums,
                    ];
                }
                usort($rows, fn ($a, $b) => [$b['due_cents'], $a['subscription_id']] <=> [$a['due_cents'], $b['subscription_id']]);
                $rows = array_slice($rows, 0, 200);
            });

        return [
            'period' => $period,
            'periodStart' => $start,
            'periodEnd' => $end,
            'ledgerToday' => $civilToday,
            'totals' => $totals,
            'reportRows' => $rows,
            'reportRowsTruncated' => $rowCount > 200,
        ];
    }

    private function projectMissing(Subscription $subscription, CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $today, array &$sums): void
    {
        $cycle = $subscription->billingCycle?->name;
        if (!$subscription->is_active || !in_array($cycle, ['Semanal', 'Mensal', 'Trimestral', 'Anual'], true)
            || (!$subscription->first_due_date && !$subscription->next_billing_date)) {
            return;
        }
        $first = CarbonImmutable::parse(($subscription->first_due_date ?? $subscription->next_billing_date)->toDateString(), $today->getTimezone());
        $monthDifference = 12 * ($start->year - $first->year) + $start->month - $first->month;
        $nearby = match ($cycle) {
            'Semanal' => (int) floor($first->diffInDays($start, false) / 7),
            'Mensal' => $monthDifference,
            'Trimestral' => (int) floor($monthDifference / 3),
            'Anual' => $start->year - $first->year,
        };
        $index = max(0, $nearby - 1, (int) ($subscription->occurrences_max_installment_index ?? -1) + 1);
        $cents = BillingLedgerService::cents((string) $subscription->price);
        $anchor = $subscription->anchor_day ?? $subscription->last_billing?->day;
        // The longest window is 365 days; even weekly cadence requires fewer
        // than 55 steps from the near-start index. Cap malformed legacy data.
        for ($steps = 0; $steps < 60; $steps++, $index++) {
            if ($subscription->installment_count !== null && $index >= $subscription->installment_count) {
                break;
            }
            $due = BillingLedgerService::dueDate($first, $cycle, $index, $anchor)->toDateString();
            if ($due > $end->toDateString()) {
                break;
            }
            if ($due < $start->toDateString() || ($subscription->ledger_resume_on && $due < $subscription->ledger_resume_on->toDateString())) {
                continue;
            }
            $sums['due_cents'] += $cents;
            $sums['projected_cents'] += $cents;
            $sums[($due < $today->toDateString() ? 'overdue' : 'pending').'_cents'] += $cents;
        }
    }
}
