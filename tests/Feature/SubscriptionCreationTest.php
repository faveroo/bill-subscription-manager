<?php

use App\Models\BillingCycle;
use App\Models\Category;
use App\Models\Subscription;
use App\Models\User;
use Carbon\Carbon;

function subscriptionPayload(?int $freeTrialDays = null): array
{
    return [
        'name' => 'Synthetic subscription',
        'price' => 25,
        'last_billing' => '2026-01-01',
        'billing_cycle_id' => BillingCycle::where('name', 'Mensal')->firstOrFail()->id,
        'category_id' => Category::create(['name' => 'Teste'])->id,
        'service_url' => 'https://example.com',
        'login_identifier' => 'test@example.com',
        'notes' => 'Synthetic test only',
        'free_trial_days' => $freeTrialDays,
    ];
}

test('subscriptions may be created without a free trial', function (?int $days, bool $omit) {
    $this->travelTo(Carbon::parse('2026-01-10'));
    $user = User::factory()->create();
    $payload = subscriptionPayload($days);
    if ($omit) {
        unset($payload['free_trial_days']);
    }

    $this->actingAs($user)->post(route('subscriptions.store'), $payload)->assertSessionHasNoErrors();
    $subscription = Subscription::sole();
    expect($subscription->user_id)->toBe($user->id)
        ->and($subscription->last_billing->toDateString())->toBe('2026-01-01')
        ->and($subscription->next_billing_date->toDateString())->toBe('2026-02-01');
})->with([[null, false], [null, true], [0, false]]);

test('free trial correctly shifts the next billing date and rejects invalid duration', function () {
    $this->travelTo(Carbon::parse('2026-01-10'));
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('subscriptions.store'), subscriptionPayload(-1))
        ->assertSessionHasErrors('free_trial_days');
    $this->post(route('subscriptions.store'), subscriptionPayload(366))
        ->assertSessionHasErrors('free_trial_days');
    expect(Subscription::count())->toBe(0);

    $this->post(route('subscriptions.store'), subscriptionPayload(14))->assertSessionHasNoErrors();
    expect(Subscription::sole()->next_billing_date->toDateString())->toBe('2026-02-15');
});
