<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class SubscriptionDeadlineApproaching extends Notification
{
    public function __construct(
        public int $subscriptionId,
        public string $subscriptionName,
        public string $kind,
        public string $deadlineDate,
        public int $daysBefore,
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
        $when = match ($this->daysBefore) {
            0 => 'hoje',
            1 => 'amanhã',
            default => "em {$this->daysBefore} dias",
        };
        $message = match ($this->kind) {
            'trial_end' => "O período de teste de \"{$this->subscriptionName}\" termina {$when}.",
            'renewal_review' => "A revisão de renovação de \"{$this->subscriptionName}\" está prevista para {$when}.",
            'cancellation_deadline' => "A data-limite informada para decidir sobre o cancelamento de \"{$this->subscriptionName}\" é {$when}.",
        };

        return [
            'message' => $message,
            'kind' => $this->kind,
            'subscription_id' => $this->subscriptionId,
            'subscription_name' => $this->subscriptionName,
            'deadline_date' => $this->deadlineDate,
            'days_before' => $this->daysBefore,
            'action_url' => "/subscriptions/{$this->subscriptionId}",
        ];
    }
}
