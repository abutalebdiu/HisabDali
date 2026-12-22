<?php

namespace App\Modules\PriceOffers\Models;

use App\Modules\Listings\Models\OnlineListingVariant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M16.05 What the seller allows for one row of a listing; written only by PriceTalks. lowest_paisa never goes to a buyer. Added by hand (batch 17). */
class PriceTalk extends Model
{
    use HasUuids;

    protected $table = 'price_talks';

    protected $guarded = ['*'];

    protected $hidden = ['lowest_paisa', 'auto_accept'];

    protected function casts(): array
    {
        return ['is_on' => 'boolean', 'min_qty' => 'decimal:3', 'lowest_paisa' => 'integer', 'auto_accept' => 'boolean'];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(OnlineListingVariant::class, 'online_listing_variant_id')->withoutGlobalScope('business');
    }
}
