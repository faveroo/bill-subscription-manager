<?php

use App\Models\BillingCycle;
use App\Models\BillingOccurrence;
use App\Models\User;
use App\Services\BillingLedgerService;
use App\Services\SubscriptionService;
use App\Data\Subscription\UpdateSubscriptionData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function reversalBatch(string $name = 'Synthetic review'): array
{
    return [
        'batch_id' => (string) Str::uuid(),
        'rows' => [[
            'name' => $name,
            'amount_cents' => 1299,
            'billing_cycle_id' => BillingCycle::where('name', 'Mensal')->firstOrFail()->id,
            'first_due_date' => today()->subDays(2)->toDateString(),
            'installment_count' => 3,
        ], [
            'name' => "$name two",
            'amount_cents' => 2300,
            'billing_cycle_id' => BillingCycle::where('name', 'Mensal')->firstOrFail()->id,
            'first_due_date' => today()->addDays(10)->toDateString(),
        ]],
    ];
}

test('explicit reversal preserves all imported rows and history, voids forecasts and blocks exact replay', function () {
    $owner = User::factory()->create();
    $batch = reversalBatch();
    $this->actingAs($owner)->postJson('/imports', $batch)->assertCreated();
    foreach ($owner->subscriptions()->get() as $sub) {
        app(BillingLedgerService::class)->generateThrough($sub, CarbonImmutable::today()->addMonths(2));
    }
    $count = BillingOccurrence::count();
    expect($count)->toBeGreaterThan(0);
    $this->withoutVite()->get('/imports')->assertInertia(fn (Assert $page) => $page
        ->where('importBatches.0.status', 'active')->where('importBatches.0.can_reverse', true));
    $url = '/imports/'.$batch['batch_id'].'/reverse';
    $this->postJson($url, ['confirm' => false])->assertUnprocessable();
    $this->postJson($url, ['confirm' => true])->assertOk()->assertJsonPath('status', 'reversed')
        ->assertJsonPath('deactivated_count', 2)->assertJsonPath('replayed', false);
    $this->postJson($url, ['confirm' => true])->assertOk()->assertJsonPath('replayed', true);
    expect($owner->subscriptions()->count())->toBe(2)
        ->and($owner->subscriptions()->where('is_active', true)->count())->toBe(0)
        ->and(BillingOccurrence::count())->toBe($count)
        ->and(BillingOccurrence::whereNotNull('voided_at')->count())->toBe($count)
        ->and(DB::table('billing_history')->where('type', 'A')->count())->toBe(2)
        ->and(DB::table('billing_history')->where('type', 'C')->count())->toBe(2)
        ->and(DB::table('billing_history')->where('type', 'P')->count())->toBe(0);
    $this->postJson('/imports', $batch)->assertConflict()->assertJsonPath('status', 'reversed');
    $batch['batch_id'] = (string) Str::uuid();
    $this->postJson('/imports', $batch)->assertConflict()->assertJsonPath('status', 'reversed');
    $this->withoutVite()->get('/imports')->assertInertia(fn (Assert $page) => $page
        ->where('importBatches.0.status', 'reversed')->where('importBatches.0.can_reverse', false));
    $sub = $owner->subscriptions()->firstOrFail();
    $this->patch(route('subscriptions.toggleActive', $sub->id))->assertSessionHasErrors('error');
    $this->get(route('subscriptions.edit', $sub->id))->assertRedirect(route('subscriptions.show', $sub->id));
    expect($sub->refresh()->is_active)->toBeFalse();
});

test('reversal fails atomically when one commitment has a confirmed payment', function () {
    $owner = User::factory()->create();
    $batch = reversalBatch();
    $this->actingAs($owner)->postJson('/imports', $batch)->assertCreated();
    $sub = $owner->subscriptions()->firstOrFail();
    $ledger = app(BillingLedgerService::class);
    $ledger->generateThrough($sub, CarbonImmutable::today());
    $ledger->confirmPayment($owner, $sub->occurrences()->firstOrFail()->id, null);
    $this->postJson('/imports/'.$batch['batch_id'].'/reverse', ['confirm' => true])->assertConflict();
    expect($owner->subscriptions()->where('is_active', true)->count())->toBe(2)
        ->and(BillingOccurrence::whereNotNull('paid_at')->count())->toBe(1)
        ->and(DB::table('reviewed_imports')->value('reversed_at'))->toBeNull();
});

test('manual edits restored to original value and legacy receipts cannot auto-reverse', function () {
    $owner = User::factory()->create();
    $batch = reversalBatch();
    $this->actingAs($owner)->postJson('/imports', $batch)->assertCreated();
    $sub = $owner->subscriptions()->firstOrFail();
    $original = $sub->name;
    $service = app(SubscriptionService::class);
    $service->update($sub, new UpdateSubscriptionData(name: 'Changed'));
    $service->update($sub, new UpdateSubscriptionData(name: $original));
    $this->postJson('/imports/'.$batch['batch_id'].'/reverse', ['confirm' => true])->assertConflict();
    expect($owner->subscriptions()->where('is_active', true)->count())->toBe(2);
    DB::table('reviewed_imports')->update(['snapshot_hashes' => null]);
    $this->postJson('/imports/'.$batch['batch_id'].'/reverse', ['confirm' => true])->assertConflict();
    $this->withoutVite()->get('/imports')->assertInertia(fn (Assert $page) => $page
        ->where('importBatches.0.status', 'legacy_unverifiable')->where('importBatches.0.can_reverse', false));
});

test('reversal receipts are private and a cancelled or tampered item blocks entire batch', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $batch = reversalBatch();
    $this->actingAs($owner)->postJson('/imports', $batch)->assertCreated();
    $url = '/imports/'.$batch['batch_id'].'/reverse';
    $this->actingAs($other)->postJson($url, ['confirm' => true])->assertNotFound();
    $this->withoutVite()->get('/imports')->assertInertia(fn (Assert $page) => $page->has('importBatches', 0));

    $sub = $owner->subscriptions()->firstOrFail();
    $sub->forceFill(['notes' => 'Changed outside the service'])->saveQuietly();
    $this->actingAs($owner)->postJson($url, ['confirm' => true])->assertConflict();
    expect($owner->subscriptions()->where('is_active', true)->count())->toBe(2);
    $sub->forceFill(['notes' => ''])->saveQuietly();
    app(SubscriptionService::class)->toggle($sub);
    $this->postJson($url, ['confirm' => true])->assertConflict();
    expect($owner->subscriptions()->where('is_active', true)->count())->toBe(1);
});
