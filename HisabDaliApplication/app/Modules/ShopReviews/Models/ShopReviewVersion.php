<?php

namespace App\Modules\ShopReviews\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M20.03 What a review said before its buyer changed it; HisabDali alone reads it. Added by hand (batch 17). */
class ShopReviewVersion extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'shop_review_versions';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['stars' => 'integer', 'photos' => 'integer', 'written_at' => 'datetime'];
    }
}
