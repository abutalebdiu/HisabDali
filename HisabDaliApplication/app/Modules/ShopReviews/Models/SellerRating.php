<?php

namespace App\Modules\ShopReviews\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M20.03 A buyer's stars for the seller, once for each seller's part of an order; written only by Reviews. Added by hand (batch 17). */
class SellerRating extends Model
{
    use HasUuids;

    /** Goods as described, sending, talking. */
    public const PARTS = ['as_described', 'sending', 'talking'];

    protected $table = 'seller_ratings';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return array_fill_keys(self::PARTS, 'integer');
    }
}
