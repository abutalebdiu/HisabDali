<?php

namespace App\Modules\Listings\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M15.05 A wholesale step: from min_qty (in the row's unit) each costs price_paisa. Added by hand (batch 12). */
class OnlineListingTier extends Model
{
    use HasUuids;

    protected $table = 'online_listing_tiers';

    protected $fillable = ['min_qty', 'price_paisa'];

    protected function casts(): array
    {
        return ['min_qty' => 'decimal:3', 'price_paisa' => 'integer'];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(OnlineListingVariant::class, 'online_listing_variant_id');
    }
}
