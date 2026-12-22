<?php

namespace App\Services;

use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Carbon\CarbonImmutable;
use App\Models\BillingOccurrence;

class DashboardLoaderService
{
    public function load(): array
    {
        $subscriptions = Auth::user()
            ->subscriptions()
            ->where('is_active', true)
            ->get();
        $today = BillingLedgerService::todayFor(auth()->user());
        $start = $today->startOfMonth()->toDateString();
        $end = $today->endOfMonth()->toDateString();
        $ledger = app(BillingLedgerService::class);
        foreach ($subscriptions as $subscription) {
            $ledger->generateThrough($subscription, $today->endOfMonth());
        }
        $occurrences = BillingOccurrence::query()->whereHas('subscription', fn ($query) => $query->where('user_id', Auth::id()))
            ->whereNull('voided_at')->where('due_date', '<=', $end)
            ->where(fn ($query) => $query->where('due_date', '>=', $start)->orWhereNull('paid_at'))
            ->with('subscription')->orderBy('due_date')->get();
        $events = [];
        $totals = ['paid_cents' => 0, 'pending_cents' => 0, 'overdue_cents' => 0];
        foreach ($occurrences as $occurrence) {
            $date = $occurrence->due_date->toDateString();
            $status = $occurrence->payload($today)['status'];
            if ($date >= $start) {
                $totals[$status.'_cents'] += $occurrence->paid_at ? $occurrence->paid_amount_cents : $occurrence->amount_cents;
                $events[$date][] = ['label' => $occurrence->subscription->name, 'type' => $status === 'paid' ? 'paid' : 'payable'];
            }
        }

        return [
            'subscriptions' => User::find(Auth::id())
                ->subscriptions()
                ->where('next_billing_date', '<=', $today->addDays(10)->toDateString())
                ->where('is_active', true)
                ->with('billingCycle')
                ->get()
                ->toArray(),
            'totalSubscriptions' => $this->totalSubscriptions(),
            'valueOfSubscriptions' => $this->valueOfSubscriptions(),
            'totalAnnually' => $this->totalAnnually(),
            'events' => $events,
            'occurrences' => $occurrences->map(fn ($occurrence) => $occurrence->payload($today)),
            'ledgerTotals' => $totals,
            'ledgerToday' => $today->toDateString(),
            ...app(CommitmentDecisionService::class)->list(auth()->user(), $today)
        ];
    }

    public function totalSubscriptions(): int
    {

        return auth()
            ->user()
            ->subscriptions()
            ->where('is_active', true)
            ->count();
    }

    public function valueOfSubscriptions(): float
    {
        $cents = auth()->user()->subscriptions()->where('is_active', true)->get()
            ->sum(fn ($subscription) => BillingLedgerService::cents((string) $subscription->price));

        return $cents / 100;
    }

    public function totalAnnually(): float
    {
        $today = BillingLedgerService::todayFor(auth()->user());
        $start = $today->startOfYear()->toDateString();
        $end = $today->endOfYear()->toDateString();
        $total = 0;

        foreach (auth()->user()->subscriptions()->with('billingCycle')->get() as $subscription) {
            $existing = $subscription->occurrences()->whereNull('voided_at')
                ->whereBetween('due_date', [$start, $end])->get();
            foreach ($existing as $occurrence) {
                $total += $occurrence->paid_amount_cents ?? $occurrence->amount_cents;
            }

            if (!$subscription->is_active || !$subscription->billingCycle || (!$subscription->first_due_date && !$subscription->next_billing_date)
                || !in_array($subscription->billingCycle->name, ['Semanal', 'Mensal', 'Trimestral', 'Anual'], true)) {
                continue;
            }
            $first = CarbonImmutable::parse(($subscription->first_due_date ?? $subscription->next_billing_date)->toDateString(), config('app.timezone'));
            $index = (int) ($subscription->occurrences()->max('installment_index') ?? -1) + 1;
            $anchor = $subscription->anchor_day ?? $subscription->last_billing?->day;
            $amount = BillingLedgerService::cents((string) $subscription->price);
            for ($steps = 0; $steps < 2000; $steps++, $index++) {
                if ($subscription->installment_count !== null && $index >= $subscription->installment_count) {
                    break;
                }
                $due = BillingLedgerService::dueDate($first, $subscription->billingCycle->name, $index, $anchor)->toDateString();
                if ($due > $end) {
                    break;
                }
                if ($due >= $start && (!$subscription->ledger_resume_on || $due >= $subscription->ledger_resume_on->toDateString())) {
                    $total += $amount;
                }
            }
        }

        return $total / 100;
    }
}
