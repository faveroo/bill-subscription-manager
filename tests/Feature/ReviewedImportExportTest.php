<?php

use App\Models\BillingCycle;
use App\Models\BillingOccurrence;
use App\Models\User;
use App\Services\BillingLedgerService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function reviewedBatch(array $changes = []): array
{
    return [
        'batch_id' => (string) Str::uuid(),
        'rows' => [array_replace([
            'name' => 'Synthetic merchant',
            'amount_cents' => 1299,
            'billing_cycle_id' => BillingCycle::where('name', 'Mensal')->firstOrFail()->id,
            'first_due_date' => today()->addDays(2)->toDateString(),
            'installment_count' => 3,
        ], $changes)],
    ];
}

test('reviewed imports keep deliberate duplicates and exact retries without payment', function () {
    $user = User::factory()->create();
    $batch = reviewedBatch();
    $batch['rows'][] = $batch['rows'][0];
    $created = $this->actingAs($user)->postJson('/imports', $batch)
        ->assertCreated()->assertJsonPath('imported_count', 2)->assertJsonPath('replayed', false)->json();
    $replayed = $this->postJson('/imports', $batch)
        ->assertOk()->assertJsonPath('replayed', true)->json();
    expect($replayed['subscription_ids'])->toBe($created['subscription_ids']);
    expect($user->subscriptions()->count())->toBe(2)
        ->and($user->subscriptions()->pluck('source')->unique()->all())->toBe(['reviewed_import'])
        ->and(BillingOccurrence::whereNotNull('paid_at')->count())->toBe(0)
        ->and(DB::table('billing_history')->where('type', 'P')->count())->toBe(0);
    $batch['rows'][0]['amount_cents'] = 1300;
    $this->postJson('/imports', $batch)->assertConflict();
    expect($user->subscriptions()->count())->toBe(2);
});

test('reordered reviews replay across batch IDs and partial overlaps are atomic', function () {
    $user = User::factory()->create();
    $batch = reviewedBatch();
    $batch['rows'][] = array_replace($batch['rows'][0], ['name' => 'Other fixture']);
    $created = $this->actingAs($user)->postJson('/imports', $batch)->assertCreated()->json();
    $newBatch = ['batch_id' => (string) Str::uuid(), 'rows' => array_reverse($batch['rows'])];
    $response = $this->postJson('/imports', $newBatch)->assertOk()->assertJsonPath('replayed', true)->json();
    expect($response['subscription_ids'])->toBe($created['subscription_ids']);
    $newBatch['batch_id'] = (string) Str::uuid();
    $newBatch['rows'][0]['name'] = 'New independent item';
    $this->postJson('/imports', $newBatch)->assertConflict();
    expect($user->subscriptions()->count())->toBe(2);
    expect(DB::table('reviewed_imports')->count())->toBe(1);
});

test('JSON import throttle does not turn a failure into HTML redirect', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    for ($i = 0; $i < 10; $i++) {
        $this->postJson('/imports', [])->assertUnprocessable();
    }
    $this->postJson('/imports', [])->assertStatus(429)->assertJsonStructure(['message']);
    expect($user->subscriptions()->count())->toBe(0);
});

test('reviewed imports validate every row and reject raw data or ownership fields', function () {
    $user = User::factory()->create();
    $batch = reviewedBatch();
    $batch['rows'][] = array_replace($batch['rows'][0], ['amount_cents' => -1]);
    $this->actingAs($user)->postJson('/imports', $batch)->assertUnprocessable();
    $batch['rows'][1]['amount_cents'] = 1;
    $batch['rows'][1]['billing_cycle_id'] = 999999;
    $this->postJson('/imports', $batch)->assertUnprocessable();
    $largeBatch = reviewedBatch();
    $largeBatch['rows'] = array_fill(0, 101, $largeBatch['rows'][0]);
    $this->postJson('/imports', $largeBatch)->assertUnprocessable();
    $batch = reviewedBatch(['user_id' => 999]);
    $this->postJson('/imports', $batch)->assertUnprocessable();
    $batch = reviewedBatch();
    $batch['raw_statement'] = 'SYNTHETIC';
    $this->postJson('/imports', $batch)->assertUnprocessable();
    $this->post('/imports', reviewedBatch())->assertStatus(415);
    expect($user->subscriptions()->count())->toBe(0)
        ->and(DB::table('reviewed_imports')->count())->toBe(0);
});

test('batch receipts and exports are tenant scoped, anonymous access denied', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $batch = reviewedBatch(['name' => 'Owner Secret Test']);
    $this->postJson('/imports', $batch)->assertUnauthorized();
    $this->getJson('/exports/ledger?format=json')->assertUnauthorized();
    $ownerId = $this->actingAs($owner)->postJson('/imports', $batch)->assertCreated()->json('subscription_ids.0');
    $batch['rows'][0]['name'] = 'Other Synthetic';
    $otherId = $this->actingAs($other)->postJson('/imports', $batch)->assertCreated()->json('subscription_ids.0');
    expect($otherId)->not->toBe($ownerId);
    $this->getJson('/exports/ledger?format=json')->assertOk()
        ->assertJsonPath('records.0.subscription_id', $otherId)
        ->assertJsonMissing(['name' => 'Owner Secret Test']);
    $this->assertDatabaseCount('reviewed_imports', 2);
});

test('export distinguishes actual payment, overdue forecast, future forecast, cancellation and legacy evidence', function () {
    $owner = User::factory()->create();
    $this->travelTo(CarbonImmutable::parse('2026-03-01'));
    $batch = reviewedBatch(['name' => '=SYNTHETIC()', 'first_due_date' => '2026-01-01', 'installment_count' => 4]);
    $this->actingAs($owner)->postJson('/imports', $batch)->assertCreated();
    $sub = $owner->subscriptions()->sole();
    $ledger = app(BillingLedgerService::class);
    $ledger->generateThrough($sub, CarbonImmutable::parse('2026-04-01'));
    $ledger->confirmPayment($owner, $sub->occurrences()->where('installment_index', 0)->firstOrFail()->id, 1300);
    $sub->occurrences()->where('installment_index', 2)->update(['voided_at' => now()]);
    $sub->billingHistories()->create(['user_id' => $owner->id, 'event_date' => now(), 'amount' => '12.99', 'type' => 'P']);

    $data = $this->getJson('/exports/ledger?format=json')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->json();
    $records = collect($data['records']);
    expect($records->pluck('status')->all())->toBe(['active', 'confirmed_payment', 'overdue_unconfirmed', 'cancelled', 'forecast_unconfirmed', 'legacy_unverified'])
        ->and($records->where('status', 'confirmed_payment')->sole()['paid_amount_cents'])->toBe(1300)
        ->and($records->where('status', 'forecast_unconfirmed')->sole()['paid_amount_cents'])->toBeNull();
    expect($records->pluck('currency')->unique()->all())->toBe(['BRL']);
    $csv = $this->get('/exports/ledger?format=csv')->assertOk();
    expect($csv->streamedContent())->toContain("'=SYNTHETIC()")->toContain('legacy_unverified')->toContain('confirmed_payment');
    $sub->update(['name' => '＝SYNTHETIC()']);
    $csvFullwidth = $this->get('/exports/ledger?format=csv')->assertOk();
    expect($csvFullwidth->streamedContent())->toContain("'＝SYNTHETIC()");
});

test('import mutation uses web request forgery protection', function () {
    $route = app('router')->getRoutes()->getByName('imports.store');
    $this->getJson('/exports/ledger?format=json')->assertUnauthorized();
    expect($route->gatherMiddleware())->toContain('web')->toContain('auth');
    $expanded = app('router')->gatherRouteMiddleware($route);
    expect(collect($expanded)->contains(fn ($name) => str_contains($name, 'Csrf') || str_contains($name, 'RequestForgery')))->toBeTrue();
});
