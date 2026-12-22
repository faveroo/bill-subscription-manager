<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;


class Subscription extends Model
{
    protected $fillable = [
        'subscription_id',
        'user_id',
        'name',
        'price',
        'category_id',
        'next_billing_date',
        'billing_cycle_id',
        'last_billing',
        'is_active',
        'notified_at',
        'inactivated_at',
        //NO BANCO, O CAMPO ESTA COMO SERIVE, TEM QUE AJUSTAR
        'serive_url',
        'login_identifier', 
        'notes',
        'first_due_date',
        'anchor_day',
        'installment_count',
        'commitment_kind',
        'trial_ends_on',
        'renewal_review_on',
        'cancellation_deadline_on',
    ];

    public function casts(): array
    {
        return [
            'notified_at' => 'array',
            'last_billing' => 'date:Y-m-d',
            'next_billing_date' => 'date:Y-m-d',
            'is_active' => 'boolean',
            'price' => 'decimal:2',
            'first_due_date' => 'immutable_date:Y-m-d',
            'anchor_day' => 'integer',
            'installment_count' => 'integer',
            'manual_revision' => 'integer',
            'import_reversed_at' => 'immutable_datetime',
            'ledger_resume_on' => 'immutable_date:Y-m-d',
            'trial_ends_on' => 'immutable_date:Y-m-d',
            'renewal_review_on' => 'immutable_date:Y-m-d',
            'cancellation_deadline_on' => 'immutable_date:Y-m-d',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function billingCycle(): BelongsTo
    {
        return $this->belongsTo(BillingCycle::class, 'billing_cycle_id');
    }

    public function occurrences(): HasMany
    {
        return $this->hasMany(BillingOccurrence::class);
    }

    public function priceHistory(): HasMany
    {
        return $this->hasMany(SubscriptionPriceHistory::class);
    }

    public function billingHistories(): HasMany
    {
        return $this->hasMany(BillingHistory::class);
    }


   public function getNextBillingDate()
    {
        $date = Carbon::parse($this->attributes['last_billing']);
        
        // Garante que temos o objeto do ciclo de cobrança carregado
        $billingCycle = $this->billingCycle ?? BillingCycle::find($this->billing_cycle_id);

        if (!$billingCycle) {
            throw new \Exception('Ciclo de cobrança não encontrado');
        }

        return match ($billingCycle->name) {
            'Semanal' => $date->addWeek(),
            'Mensal' => $date->addMonthNoOverflow(),
            'Trimestral' => $date->addMonthsNoOverflow(3),
            'Anual' => $date->addYear(),
            default => throw new \Exception('Ciclo de cobrança desconhecido'),
        };
    }

    protected static function booted()
    {
        static::saving(function ($subscription) {
            if (!$subscription->first_due_date) {
                $subscription->next_billing_date = $subscription->getNextBillingDate();
            }
        });
    }
}
