<?php

use App\Models\BillingCycle;
use App\Models\BillingOccurrence;
use App\Models\Subscription;
use App\Models\User;
use App\Services\BillingLedgerService;
use Carbon\CarbonImmutable;

function ledgerSubscription(User $user, string $first, string $cycle = 'Mensal', ?int $count = null): Subscription
{
    return $user->subscriptions()->create([
        'name' => 'Synthetic commitment', 'price' => '19.99',
        'last_billing' => $first, 'first_due_date' => $first, 'next_billing_date' => $first,
        'anchor_day' => (int) substr($first, 8, 2), 'installment_count' => $count,
        'billing_cycle_id' => BillingCycle::where('name', $cycle)->firstOrFail()->id,
        'notes' => '',
    ]);
}

test('anchor generates month ends and finite installments idempotently', function () {
    $sub = ledgerSubscription(User::factory()->create(), '2026-01-31', count: 3);
    $ledger = app(BillingLedgerService::class);
    $through = CarbonImmutable::parse('2026-07-31');
    $ledger->generateThrough($sub, $through);
    $ledger->generateThrough($sub, $through);

    expect($sub->occurrences()->orderBy('installment_index')->pluck('due_date')->map->toDateString()->all())
        ->toBe(['2026-01-31', '2026-02-28', '2026-03-31']);
    expect($sub->occurrences()->pluck('amount_cents')->all())->toBe([1999, 1999, 1999]);
    expect($sub->occurrences()->whereNotNull('paid_at')->count())->toBe(0);
});

test('annual leap dates recover and weekly quarterly dates use fixed anchors', function () {
    $first = CarbonImmutable::parse('2024-02-29');
    expect(BillingLedgerService::dueDate($first, 'Anual', 1)->toDateString())->toBe('2025-02-28')
        ->and(BillingLedgerService::dueDate($first, 'Anual', 4)->toDateString())->toBe('2028-02-29')
        ->and(BillingLedgerService::dueDate(CarbonImmutable::parse('2026-01-31'), 'Trimestral', 2)->toDateString())->toBe('2026-07-31')
        ->and(BillingLedgerService::dueDate(CarbonImmutable::parse('2026-01-31'), 'Semanal', 1)->toDateString())->toBe('2026-02-07');
});

test('payment is explicit, tenant scoped and idempotent with immutable actual amount', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $sub = ledgerSubscription($owner, '2026-01-31');
    app(BillingLedgerService::class)->generateThrough($sub, CarbonImmutable::parse('2026-02-01'));
    $occurrence = $sub->occurrences()->firstOrFail();

    $this->actingAs($other)->post(route('occurrences.pay', $occurrence->id), ['paid_amount_cents' => 2001])->assertNotFound();
    expect($occurrence->refresh()->paid_at)->toBeNull();
    $this->actingAs($owner)->post(route('occurrences.pay', $occurrence->id), ['paid_amount_cents' => 2001])->assertRedirect();
    $paid = $occurrence->refresh()->paid_at;
    $this->post(route('occurrences.pay', $occurrence->id), ['paid_amount_cents' => 2001])->assertRedirect();
    expect($occurrence->refresh()->paid_amount_cents)->toBe(2001)
        ->and($occurrence->amount_cents)->toBe(1999)
        ->and($occurrence->paid_at->equalTo($paid))->toBeTrue();
    $this->post(route('occurrences.pay', $occurrence->id), ['paid_amount_cents' => 3000])->assertSessionHasErrors('paid_amount_cents');
    expect($occurrence->refresh()->paid_amount_cents)->toBe(2001);
    expect($sub->billingHistories()->count())->toBe(1)
        ->and($sub->billingHistories()->sole()->verification_status)->toBe('confirmed');
});

test('quick create with no legacy metadata preserves specified first due and price history', function () {
    $owner = User::factory()->create();
    $this->travelTo(CarbonImmutable::parse('2026-01-01'));
    $this->actingAs($owner)->post(route('subscriptions.store'), [
        'name' => 'Quick entry', 'price' => '10.01', 'first_due_date' => '2026-01-31',
        'billing_cycle_id' => BillingCycle::where('name', 'Mensal')->firstOrFail()->id,
    ])->assertSessionHasNoErrors();
    $sub = $owner->subscriptions()->sole();
    expect($sub->first_due_date->toDateString())->toBe('2026-01-31')
        ->and($sub->next_billing_date->toDateString())->toBe('2026-01-31')
        ->and($sub->priceHistory()->sole()->amount_cents)->toBe(1001);
    $ledger = app(BillingLedgerService::class);
    $ledger->generateThrough($sub, CarbonImmutable::parse('2026-02-28'));
    $this->travelTo(CarbonImmutable::parse('2026-01-31'));
    app(\App\Services\SubscriptionService::class)->update($sub, new \App\Data\Subscription\UpdateSubscriptionData(price: '12.23'));
    $ledger->generateThrough($sub, CarbonImmutable::parse('2026-02-28'));
    expect($sub->occurrences()->orderBy('installment_index')->pluck('amount_cents')->all())->toBe([1001, 1223])
        ->and($sub->priceHistory()->orderBy('id')->pluck('amount_cents')->all())->toBe([1001, 1223]);
});

test('legacy paid record is retained but never counted as verified payment', function () {
    $owner = User::factory()->create();
    $sub = ledgerSubscription($owner, '2026-01-31');
    $history = $sub->billingHistories()->create([
        'user_id' => $owner->id, 'event_date' => now(), 'amount' => '19.99', 'type' => 'P',
    ]);
    expect($history->verification_status)->toBe('legacy_unverified')
        ->and(BillingOccurrence::query()->whereNotNull('paid_at')->count())->toBe(0);
});

test('price change reprices generated future estimates but not overdue or prepaid obligations', function () {
    $owner = User::factory()->create();
    $this->travelTo(CarbonImmutable::parse('2026-02-01'));
    $sub = ledgerSubscription($owner, '2026-01-31');
    $ledger = app(BillingLedgerService::class);
    $ledger->generateThrough($sub, CarbonImmutable::parse('2026-04-30'));
    $futurePaid = $sub->occurrences()->where('installment_index', 2)->firstOrFail();
    $ledger->confirmPayment($owner, $futurePaid->id, 1998);
    app(\App\Services\SubscriptionService::class)->update($sub, new \App\Data\Subscription\UpdateSubscriptionData(price: '22.50'));
    expect($sub->occurrences()->orderBy('installment_index')->pluck('amount_cents')->all())->toBe([1999, 2250, 1999, 2250])
        ->and($futurePaid->refresh()->paid_amount_cents)->toBe(1998)
        ->and($sub->priceHistory()->latest('id')->firstOrFail()->effective_index)->toBe(1);
});

test('cancellation voids future estimates but preserves due history and explicit payments', function () {
    $owner = User::factory()->create();
    $this->travelTo(CarbonImmutable::parse('2026-02-01'));
    $sub = ledgerSubscription($owner, '2026-01-31');
    $ledger = app(BillingLedgerService::class);
    $ledger->generateThrough($sub, CarbonImmutable::parse('2026-03-31'));
    $paid = $sub->occurrences()->where('installment_index', 2)->firstOrFail();
    $ledger->confirmPayment($owner, $paid->id, null);
    app(\App\Services\SubscriptionService::class)->toggle($sub);
    expect($sub->occurrences()->whereNull('voided_at')->count())->toBe(2)
        ->and($paid->refresh()->paid_at)->not->toBeNull();
    $voided = $sub->occurrences()->whereNotNull('voided_at')->sole();
    $this->actingAs($owner)->post(route('occurrences.pay', $voided->id), [])->assertSessionHasErrors('paid_amount_cents');
});

test('billing date follows account civil timezone at UTC month boundary', function () {
    $this->travelTo(CarbonImmutable::parse('2026-03-01 01:00:00', 'UTC'));
    $owner = User::factory()->create();
    $other = User::factory()->create();

    // Keep this test runnable on the standalone ledger branch before adding
    // the scheduler-preference migration in the integrated branch.
    $owner->forceFill(['billing_reminder_timezone' => 'America/Sao_Paulo']);
    $other->forceFill(['billing_reminder_timezone' => 'Asia/Tokyo']);
    expect(BillingLedgerService::todayFor($owner)->toDateString())->toBe('2026-02-28')
        ->and(BillingLedgerService::todayFor($other)->toDateString())->toBe('2026-03-01');

    $this->actingAs($owner);
    expect((new \App\Services\DashboardLoaderService)->load()['ledgerToday'])->toBe('2026-02-28');
    $this->actingAs($other);
    expect((new \App\Services\DashboardLoaderService)->load()['ledgerToday'])->toBe('2026-03-01');
});
