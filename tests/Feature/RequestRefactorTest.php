<?php

use App\Models\BillingCycle;
use App\Models\User;
use App\Services\SubscriptionDetailsService;

test('auth form requests reject invalid input before credentials are used', function () {
    $this->postJson('/login', ['email' => 'not-an-email', 'password' => []])
        ->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
    $this->postJson('/register', ['email' => 'invalid', 'password' => 'short'])
        ->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'password']);
});

test('JSON-only review cannot be supplied through query parameters', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->postJson('/imports?batch_id=3b1eaad1-f17a-4d61-ac14-542ac75ece58', ['rows' => []])
        ->assertUnprocessable()->assertJsonValidationErrors(['batch_id', 'rows']);
    $this->postJson('/imports/3b1eaad1-f17a-4d61-ac14-542ac75ece58/reverse?confirm=1', [])
        ->assertUnprocessable()->assertJsonValidationErrors('confirm');
    $this->postJson('/imports/3b1eaad1-f17a-4d61-ac14-542ac75ece58/reverse', ['confirm' => 1])
        ->assertUnprocessable()->assertJsonValidationErrors('confirm');
});

test('details service never returns another account commitment', function () {
    $owner = User::factory()->create();
    $foreign = User::factory()->create();
    $subscription = $owner->subscriptions()->create([
        'name' => 'Synthetic commitment', 'price' => '19.99',
        'last_billing' => '2026-01-31', 'first_due_date' => '2026-01-31', 'next_billing_date' => '2026-01-31',
        'anchor_day' => 31, 'billing_cycle_id' => BillingCycle::where('name', 'Mensal')->firstOrFail()->id,
        'notes' => '',
    ]);
    $details = app(SubscriptionDetailsService::class);

    expect($details->load($foreign, $subscription->id))->toBeNull()
        ->and($subscription->occurrences()->count())->toBe(0);
});
