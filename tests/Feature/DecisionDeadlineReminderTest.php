<?php

use App\Models\BillingCycle;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

function deadlineFixture(User $user, bool $active = true): Subscription
{
    return $user->subscriptions()->create([
        'name' => 'Synthetic notice dates',
        'price' => '12.34',
        'billing_cycle_id' => BillingCycle::where('name', 'Mensal')->firstOrFail()->id,
        'last_billing' => '2026-01-31',
        'first_due_date' => '2026-01-31',
        'next_billing_date' => '2026-01-31',
        'anchor_day' => 31,
        'notes' => '',
        'is_active' => $active,
        'trial_ends_on' => '2026-02-28',
        'renewal_review_on' => '2026-02-28',
        'cancellation_deadline_on' => '2026-02-28',
    ]);
}

test('decision dates and due date on the same day produce distinct opted-in database reminders without side effects', function () {
    $this->travelTo(CarbonImmutable::parse('2026-02-28 09:00:00', 'America/Sao_Paulo'));
    Mail::fake();
    $owner = User::factory()->create();
    $owner->forceFill(['billing_reminders_enabled' => true])->save();
    $other = User::factory()->create();
    $inactive = User::factory()->create();
    $inactive->forceFill(['billing_reminders_enabled' => true])->save();
    $subscription = deadlineFixture($owner);
    deadlineFixture($other);
    deadlineFixture($inactive, false);
    $this->artisan('app:update-next-billing')->assertSuccessful();
    $this->artisan('subscriptions:check-expiring')->assertSuccessful();
    $this->artisan('subscriptions:check-expiring')->assertSuccessful();

    $messages = $owner->notifications()->get();
    expect($messages->pluck('data.kind')->sort()->values()->all())->toBe(['cancellation_deadline', 'due', 'renewal_review', 'trial_end']);
    expect($messages->pluck('id')->unique()->count())->toBe(4)
        ->and($messages->pluck('data.action_url')->unique()->all())->toBe(["/subscriptions/{$subscription->id}"])
        ->and($messages->pluck('data.days_before')->all())->toBe([0, 0, 0, 0]);
    expect($other->notifications()->count())->toBe(0)
        ->and($inactive->notifications()->count())->toBe(0)
        ->and($subscription->refresh()->is_active)->toBeTrue()
        ->and($subscription->occurrences()->whereNotNull('paid_at')->count())->toBe(0)
        ->and($subscription->billingHistories()->count())->toBe(0);
    Mail::assertNothingSent();
});

test('editing a decision deadline permits a new date but reverting a date cannot duplicate an old reminder', function () {
    $this->travelTo(CarbonImmutable::parse('2026-02-28 09:00:00', 'America/Sao_Paulo'));
    $owner = User::factory()->create();
    $owner->forceFill(['billing_reminders_enabled' => true])->save();
    $subscription = deadlineFixture($owner);
    $this->artisan('subscriptions:check-expiring')->assertSuccessful();
    $subscription->forceFill(['trial_ends_on' => '2026-03-01', 'renewal_review_on' => null, 'cancellation_deadline_on' => '2026-02-27'])->save();
    $this->artisan('subscriptions:check-expiring')->assertSuccessful();
    $subscription->forceFill(['trial_ends_on' => '2026-02-28'])->save();
    $this->artisan('subscriptions:check-expiring')->assertSuccessful();

    $trials = $owner->notifications()->get()->filter(fn ($n) => $n->data['kind'] === 'trial_end');
    expect($owner->notifications()->count())->toBe(4)
        ->and($trials->pluck('data.deadline_date')->sort()->values()->all())->toBe(['2026-02-28', '2026-03-01']);
});

test('decision deadlines honor user civil date and do not replay yesterday after UTC date changes', function () {
    $this->travelTo(CarbonImmutable::parse('2026-03-01 01:00:00', 'UTC'));
    $brazil = User::factory()->create();
    $brazil->forceFill(['billing_reminders_enabled' => true, 'billing_reminder_timezone' => 'America/Sao_Paulo'])->save();
    $utc = User::factory()->create();
    $utc->forceFill(['billing_reminders_enabled' => true, 'billing_reminder_timezone' => 'UTC'])->save();
    deadlineFixture($brazil);
    deadlineFixture($utc);
    $this->artisan('subscriptions:check-expiring')->assertSuccessful();
    expect($brazil->notifications()->count())->toBe(3)->and($utc->notifications()->count())->toBe(0);
});
