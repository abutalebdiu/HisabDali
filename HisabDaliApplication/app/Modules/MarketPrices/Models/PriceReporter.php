<?php

namespace App\Modules\MarketPrices\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M29.01 Somebody the admin trusts: what they tell counts as checked. Added by hand (batch 25). */
class PriceReporter extends Model
{
    use HasUuids;

    protected $table = 'price_reporters';

    protected $guarded = [];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
