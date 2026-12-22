<?php

use App\Models\BillingCycle;
use App\Models\Category;
use App\Models\Subscription;
use App\Models\User;
use App\Services\DashboardLoaderService;
use Carbon\Carbon;

function makeQuarterlySubscription(User $user): Subscription
{
    $category = Category::create(['name' => 'Teste']);

    return $user->subscriptions()->create([
        'name' => 'Quarterly subscription',
        'price' => 25,
        'category_id' => $category->id,
        'billing_cycle_id' => BillingCycle::where('name', 'Trimestral')->firstOrFail()->id,
        'last_billing' => '2026-01-31',
        'notes' => 'Synthetic test only',
    ]);
}

test('quarterly subscriptions appear on the dashboard without overflowing month end', function () {
    $this->travelTo(Carbon::parse('2026-01-31 12:00:00'));
    $user = User::factory()->create();
    $subscription = makeQuarterlySubscription($user);
    $this->actingAs($user);

    expect($subscription->next_billing_date->toDateString())->toBe('2026-04-30');
    expect((new DashboardLoaderService)->totalAnnually())->toBe(75.0);
    $this->withoutVite()->get(route('dashboard'))->assertOk();
});

test('guest cannot access the dashboard or subscriptions', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->get(route('subscriptions.index'))->assertRedirect(route('login'));
});

test('an authenticated user cannot toggle or edit another users subscription', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $subscription = makeQuarterlySubscription($owner);

    $this->actingAs($other)->get(route('subscriptions.edit', $subscription->id))->assertNotFound();
    $this->patch(route('subscriptions.toggleActive', $subscription->id))->assertRedirect();
    expect($subscription->refresh()->is_active)->toBeTrue();
    $this->put(route('subscriptions.update', $subscription), [
        'name' => 'Invalid modification',
        'price' => 100,
        'billing_cycle_id' => $subscription->billing_cycle_id,
        'category_id' => $subscription->category_id,
        'last_billing' => '2026-01-31',
    ])->assertForbidden();
    expect($subscription->refresh()->name)->toBe('Quarterly subscription');
});

test('owner toggle reports refreshed status and foreign edits are rejected before validation', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $subscription = makeQuarterlySubscription($owner);

    $this->actingAs($other)->put(route('subscriptions.update', $subscription), [])->assertForbidden();
    $this->actingAs($owner)->patch(route('subscriptions.toggleActive', $subscription->id))
        ->assertSessionHas('success', 'Compromisso inativado com sucesso!');
    expect($subscription->refresh()->is_active)->toBeFalse();
    $this->patch(route('subscriptions.toggleActive', $subscription->id))
        ->assertSessionHas('success', 'Compromisso ativado com sucesso!');
    expect($subscription->refresh()->is_active)->toBeTrue();
});
