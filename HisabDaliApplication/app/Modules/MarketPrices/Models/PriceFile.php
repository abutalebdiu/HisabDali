<?php

namespace App\Modules\MarketPrices\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M29.01 A file of prices taken in: all its rows, or none. Added by hand (batch 25). */
class PriceFile extends Model
{
    use HasUuids;

    protected $table = 'price_files';

    protected $guarded = [];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
