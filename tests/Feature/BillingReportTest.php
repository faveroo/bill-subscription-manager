<?php

use App\Models\BillingCycle;
use App\Models\BillingOccurrence;
use App\Models\Subscription;
use App\Models\User;
use App\Services\BillingLedgerService;
use App\Services\BillingReportService;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

function reportSubscription(User $user, string $name, string $first, string $price, string $cycle = 'Mensal', ?int $count = null): Subscription
{
    return $user->subscriptions()->create([
        'name' => $name, 'price' => $price, 'last_billing' => $first,
        'first_due_date' => $first, 'next_billing_date' => $first,
        'anchor_day' => (int) substr($first, 8, 2),
        'billing_cycle_id' => BillingCycle::where('name', $cycle)->firstOrFail()->id,
        'commitment_kind' => $count ? 'installment' : 'variable', 'installment_count' => $count, 'notes' => '',
    ]);
}

test('current report separates due estimates and verified actuals and never materializes projections', function () {
    $today = CarbonImmutable::parse('2026-12-22');
    $this->travelTo($today);
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $paid = reportSubscription($owner, 'Paid', '2026-12-01', '10.01');
    $overdue = reportSubscription($owner, 'Overdue', '2026-12-02', '20.02');
    reportSubscription($owner, 'Projected', '2026-12-31', '30.03');
    $otherSub = reportSubscription($other, 'Other private', '2026-12-01', '999.99');
    $ledger = app(BillingLedgerService::class);
    foreach ([$paid, $overdue, $otherSub] as $sub) {
        $ledger->generateThrough($sub, $today);
    }
    $ledger->confirmPayment($owner, $paid->occurrences()->sole()->id, 1050);
    $overdue->billingHistories()->create(['user_id' => $owner->id, 'event_date' => now(), 'amount' => '200.00', 'type' => 'P']);
    $before = BillingOccurrence::count();

    $this->actingAs($owner)->withoutVite()->get(route('reports.index', ['period' => 'current']))
        ->assertInertia(fn (Assert $page) => $page->component('reports/Index')
            ->where('periodStart', '2026-12-01')->where('periodEnd', '2026-12-31')
            ->where('totals.due_cents', 6006)->where('totals.confirmed_cents', 1050)
            ->where('totals.pending_cents', 3003)->where('totals.overdue_cents', 2002)
            ->where('totals.projected_cents', 3003)->has('reportRows', 3));
    expect(BillingOccurrence::count())->toBe($before);
});

test('previous and rolling periods are inclusive civil date ranges and finite projections stay bounded', function () {
    $today = CarbonImmutable::parse('2026-12-22');
    $this->travelTo($today);
    $owner = User::factory()->create();
    reportSubscription($owner, 'Finite', '2026-10-31', '5.01', count: 2);
    reportSubscription($owner, 'Long weekly', '2000-01-01', '0.01', 'Semanal');
    $reports = app(BillingReportService::class);
    $prior = $reports->load($owner, 'previous');
    expect($prior['periodStart'])->toBe('2026-11-01')
        ->and($prior['periodEnd'])->toBe('2026-11-30')
        ->and($prior['totals']['confirmed_cents'])->toBe(0)
        ->and($prior['totals']['due_cents'])->toBe(505);
    $window = $reports->load($owner, '30');
    expect($window['periodStart'])->toBe('2026-11-23')
        ->and($window['periodEnd'])->toBe('2026-12-22')
        ->and($window['totals']['confirmed_cents'])->toBe(0);
    expect($reports->load($owner, '365')['totals']['due_cents'])->toBeGreaterThan(1002);
    expect(BillingOccurrence::count())->toBe(0);
});

test('reports require authentication and reject unknown periods', function () {
    $this->get(route('reports.index'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('reports.index', ['period' => 'invalid']))->assertSessionHasErrors('period');
});
