<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['subscription_id', 'event_date', 'amount', 'user_id', 'type', 'billing_occurrence_id'])]
class BillingHistory extends Model
{
    protected $table = 'billing_history';
    protected $appends = ['verification_status'];

    public function getVerificationStatusAttribute(): string
    {
        return $this->type === 'P' ? ($this->billing_occurrence_id ? 'confirmed' : 'legacy_unverified') : 'event';
    }
    
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
