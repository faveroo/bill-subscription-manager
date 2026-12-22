<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubscriptionPriceHistory extends Model
{
    protected $table = 'subscription_price_history';
    protected $fillable = ['amount_cents', 'effective_index'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'effective_index' => 'integer'];
    }
}
