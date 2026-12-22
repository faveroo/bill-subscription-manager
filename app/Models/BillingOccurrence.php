<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillingOccurrence extends Model
{
    protected $fillable = ['installment_index', 'due_date', 'amount_cents'];

    protected function casts(): array
    {
        return [
            'due_date' => 'immutable_date:Y-m-d', 'amount_cents' => 'integer',
            'paid_at' => 'immutable_datetime', 'voided_at' => 'immutable_datetime', 'paid_amount_cents' => 'integer',
            'installment_index' => 'integer',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function payload(CarbonImmutable $today): array
    {
        $status = $this->paid_at ? 'paid' : ($this->due_date->toDateString() < $today->toDateString() ? 'overdue' : 'pending');

        return [
            'id' => $this->id,
            'subscription_id' => $this->subscription_id,
            'installment_index' => $this->installment_index,
            'name' => $this->subscription->name,
            'due_date' => $this->due_date->toDateString(),
            'amount_cents' => $this->amount_cents,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'paid_amount_cents' => $this->paid_amount_cents,
            'status' => $status,
        ];
    }
}
