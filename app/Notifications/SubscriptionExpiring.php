<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class SubscriptionExpiring extends Notification
{
    public function __construct(
        public int $subscriptionId,
        public string $subscriptionName,
        public string $nextBillingDate,
        public int $daysBefore,
        public ?int $occurrenceId = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $daysText = match ($this->daysBefore) {
            0 => 'hoje',
            1 => 'amanhã',
            default => "em {$this->daysBefore} dias",
        };

        return [
            'message' => "Cobrança prevista de \"{$this->subscriptionName}\" para {$daysText}.",
            'kind' => 'due',
            'subscription_id' => $this->subscriptionId,
            'occurrence_id' => $this->occurrenceId,
            'subscription_name' => $this->subscriptionName,
            'next_billing_date' => $this->nextBillingDate,
            'days_before' => $this->daysBefore,
            'action_url' => "/subscriptions/{$this->subscriptionId}",
        ];
    }
}
