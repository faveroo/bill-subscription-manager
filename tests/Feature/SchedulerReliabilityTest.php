<?php

use App\Models\BillingCycle;
use App\Models\BillingOccurrence;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

function reminderSubscription(User $user, bool $active = true): Subscription
{
    return $user->subscriptions()->create([
        'name' => 'Fixture recurring charge',
        'price' => '12.34',
        'billing_cycle_id' => BillingCycle::where('name', 'Mensal')->firstOrFail()->id,
        'last_billing' => '2026-01-31',
        'first_due_date' => '2026-01-31',
        'next_billing_date' => '2026-01-31',
        'anchor_day' => 31,
        'notes' => '',
        'is_active' => $active,
    ]);
}

test('scheduler materializes expected occurrences without payment and is safe to retry', function () {
    $this->travelTo(CarbonImmutable::parse('2026-02-28 09:00:00', 'America/Sao_Paulo'));
    $user = User::factory()->create();
    $subscription = reminderSubscription($user);

    $this->artisan('app:update-next-billing')->assertSuccessful();
    $before = BillingOccurrence::where('subscription_id', $subscription->id)->count();
    expect($before)->toBeGreaterThan(0);

    $this->artisan('app:update-next-billing')->assertSuccessful();
    expect(BillingOccurrence::where('subscription_id', $subscription->id)->count())->toBe($before);
    expect(BillingOccurrence::where('subscription_id', $subscription->id)->whereNotNull('paid_at')->count())->toBe(0);
});

test('database reminders require opt in and are not duplicated nor exposed to other users', function () {
    $this->travelTo(CarbonImmutable::parse('2026-02-28 09:00:00', 'America/Sao_Paulo'));
    Mail::fake();
    $enabled = User::factory()->create();
    $enabled->forceFill(['billing_reminders_enabled' => true])->save();
    $disabled = User::factory()->create();
    $other = User::factory()->create();
    $other->forceFill(['billing_reminders_enabled' => true])->save();
    reminderSubscription($enabled);
    reminderSubscription($disabled);
    reminderSubscription($other, false);

    $this->artisan('app:update-next-billing')->assertSuccessful();
    $this->artisan('subscriptions:check-expiring')->assertSuccessful();
    expect($enabled->notifications()->count())->toBe(1);
    expect($disabled->notifications()->count())->toBe(0);
    expect($other->notifications()->count())->toBe(0);
    $this->artisan('subscriptions:check-expiring')->assertSuccessful();
    expect($enabled->notifications()->count())->toBe(1);
    expect(BillingOccurrence::whereNotNull('paid_at')->count())->toBe(0);
    Mail::assertNothingSent();

    $this->actingAs($other)->getJson('/notifications')->assertOk()
        ->assertJsonPath('unreadCount', 0);
});

test('reminders use the chosen civil timezone instead of UTC date', function () {
    $this->travelTo(CarbonImmutable::parse('2026-03-01 01:00:00', 'UTC'));
    $brazil = User::factory()->create();
    $brazil->forceFill(['billing_reminders_enabled' => true, 'billing_reminder_timezone' => 'America/Sao_Paulo'])->save();
    $utc = User::factory()->create();
    $utc->forceFill(['billing_reminders_enabled' => true, 'billing_reminder_timezone' => 'UTC'])->save();
    reminderSubscription($brazil);
    reminderSubscription($utc);
    $this->artisan('app:update-next-billing')->assertSuccessful();
    $this->artisan('subscriptions:check-expiring')->assertSuccessful();
    expect($brazil->notifications()->count())->toBe(1);
    expect($utc->notifications()->count())->toBe(0);
});

test('reminder settings are private and validate the timezone', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $this->actingAs($user)->getJson('/notifications/settings')->assertOk()->assertJsonPath('enabled', false);
    $this->patchJson('/notifications/settings', ['enabled' => true, 'timezone' => 'not-a-zone'])->assertUnprocessable();
    $this->patchJson('/notifications/settings', ['enabled' => true, 'timezone' => 'UTC', 'user_id' => $other->id])
        ->assertOk()->assertJsonPath('enabled', true)->assertJsonPath('timezone', 'UTC');
    expect((bool) $other->refresh()->billing_reminders_enabled)->toBeFalse();
});
