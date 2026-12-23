<?php

namespace App\Modules\PriceBoard\Models;

use App\Modules\MarketPrices\Models\PriceMarket;
use App\Modules\MarketPrices\Models\PriceSubject;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M29.02 A price somebody follows. Written only by PriceBoard\Support\Watches and WatchNews; pages ask Watches::mine(). Added by hand (batch 25). */
class PriceWatch extends Model
{
    use HasUuids;

    protected $table = 'price_watches';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'news_on' => 'boolean', 'percent' => 'integer', 'above_milli' => 'integer', 'below_milli' => 'integer', 'above_hit' => 'boolean', 'below_hit' => 'boolean',
            'seen_milli' => 'integer', 'seen_day' => 'date:Y-m-d', 'told_at' => 'datetime',
        ];
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(PriceSubject::class, 'price_subject_id');
    }

    public function market(): BelongsTo
    {
        return $this->belongsTo(PriceMarket::class, 'price_market_id');
    }
}
