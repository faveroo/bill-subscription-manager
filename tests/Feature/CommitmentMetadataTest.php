<?php

use App\Models\BillingCycle;
use App\Models\BillingOccurrence;
use App\Models\Subscription;
use App\Models\User;
use App\Services\BillingLedgerService;
use App\Services\CommitmentDecisionService;
use Carbon\CarbonImmutable;

function commitmentPayload(array $extra = []): array
{
    return array_merge([
        'name' => 'Synthetic contract',
        'price' => '30.01',
        'billing_cycle_id' => BillingCycle::where('name', 'Mensal')->firstOrFail()->id,
        'first_due_date' => '2026-12-31',
    ], $extra);
}

test('all kinds and absolute optional dates persist without payments or automatic actions', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22'));
    $owner = User::factory()->create();
    $this->actingAs($owner);
    foreach (['fixed', 'variable', 'installment', 'contract'] as $kind) {
        $this->post(route('subscriptions.store'), commitmentPayload([
            'commitment_kind' => $kind,
            'installment_count' => $kind === 'installment' ? 3 : null,
            'trial_ends_on' => '2026-12-25',
            'renewal_review_on' => '2027-01-10',
            'cancellation_deadline_on' => '2026-12-20',
        ]))->assertSessionHasNoErrors();
    }
    expect($owner->subscriptions()->count())->toBe(4)
        ->and($owner->subscriptions()->where('commitment_kind', 'installment')->sole()->installment_count)->toBe(3)
        ->and($owner->subscriptions()->where('commitment_kind', 'contract')->sole()->cancellation_deadline_on->toDateString())->toBe('2026-12-20')
        ->and($owner->subscriptions()->where('is_active', true)->count())->toBe(4)
        ->and(BillingOccurrence::query()->whereNotNull('paid_at')->count())->toBe(0);
});

test('legacy count infers installment and kind validation prevents unbounded plans', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22'));
    $owner = User::factory()->create();
    $this->actingAs($owner);
    foreach ([
        ['commitment_kind' => 'installment'],
        ['commitment_kind' => 'installment', 'installment_count' => 601],
        ['commitment_kind' => 'fixed', 'installment_count' => 3],
    ] as $invalid) {
        $this->post(route('subscriptions.store'), commitmentPayload($invalid))->assertSessionHasErrors('installment_count');
    }
    $this->post(route('subscriptions.store'), commitmentPayload(['commitment_kind' => 'unknown']))->assertSessionHasErrors('commitment_kind');
    $this->post(route('subscriptions.store'), commitmentPayload(['trial_ends_on' => '2026-02-30']))->assertSessionHasErrors('trial_ends_on');
    expect($owner->subscriptions()->count())->toBe(0);
    $this->post(route('subscriptions.store'), commitmentPayload(['installment_count' => 2]))->assertSessionHasNoErrors();
    expect($owner->subscriptions()->sole()->commitment_kind)->toBe('installment');
});

test('decision dates are account-private active bounded and do not cancel commitments', function () {
    $today = CarbonImmutable::parse('2026-12-22');
    $this->travelTo($today);
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $this->actingAs($owner)->post(route('subscriptions.store'), commitmentPayload([
        'name' => 'Owner',
        'trial_ends_on' => '2026-12-22',
        'renewal_review_on' => '2027-03-01',
        'cancellation_deadline_on' => '2026-12-20',
    ]))->assertSessionHasNoErrors();
    $this->actingAs($other)->post(route('subscriptions.store'), commitmentPayload([
        'name' => 'Other private', 'trial_ends_on' => '2026-12-22',
    ]))->assertSessionHasNoErrors();

    $ownerSubscription = $owner->subscriptions()->sole();
    $list = app(CommitmentDecisionService::class)->list($owner, $today);
    expect(array_column($list['decisionDeadlines'], 'kind'))->toBe(['cancellation_deadline', 'trial_end'])
        ->and(array_column($list['decisionDeadlines'], 'status'))->toBe(['overdue', 'pending'])
        ->and(array_column($list['decisionDeadlines'], 'name'))->toBe(['Owner', 'Owner'])
        ->and($ownerSubscription->refresh()->is_active)->toBeTrue();

    $this->actingAs($owner)->patch(route('subscriptions.toggleActive', $ownerSubscription->id))->assertRedirect();
    expect(app(CommitmentDecisionService::class)->list($owner, $today)['decisionDeadlines'])->toBe([]);
});

test('owner can edit and clear deadline metadata but not replan finite recorded installments', function () {
    $today = CarbonImmutable::parse('2026-12-22');
    $this->travelTo($today);
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $this->actingAs($owner)->post(route('subscriptions.store'), commitmentPayload([
        'commitment_kind' => 'installment', 'installment_count' => 3,
        'trial_ends_on' => '2026-12-25',
    ]))->assertSessionHasNoErrors();
    $sub = $owner->subscriptions()->sole();
    app(BillingLedgerService::class)->generateThrough($sub, CarbonImmutable::parse('2027-01-31'));
    $payload = [
        'name' => 'Edited', 'price' => '30.01', 'billing_cycle_id' => $sub->billing_cycle_id,
        'last_billing' => $sub->last_billing->toDateString(), 'commitment_kind' => 'installment',
        'installment_count' => 3, 'trial_ends_on' => null, 'renewal_review_on' => '2027-01-05',
    ];
    $this->actingAs($other)->put(route('subscriptions.update', $sub), $payload)->assertForbidden();
    $this->actingAs($owner)->put(route('subscriptions.update', $sub), $payload)->assertSessionHasNoErrors();
    expect($sub->refresh()->trial_ends_on)->toBeNull()
        ->and($sub->renewal_review_on->toDateString())->toBe('2027-01-05')
        ->and($sub->occurrences()->count())->toBe(2);
    $this->put(route('subscriptions.update', $sub), array_merge($payload, ['installment_count' => 1]))->assertSessionHasErrors('installment_count');
    expect($sub->refresh()->installment_count)->toBe(3);
});
