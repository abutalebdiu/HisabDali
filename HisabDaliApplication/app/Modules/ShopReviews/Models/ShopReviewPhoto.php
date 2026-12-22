<?php

namespace App\Modules\ShopReviews\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M20.03 A picture of a review; the files are on the private disk and given out only while the review is shown (ReviewPhotos). Added by hand (batch 17). */
class ShopReviewPhoto extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'shop_review_photos';

    protected $guarded = ['*'];

    public function review(): BelongsTo
    {
        return $this->belongsTo(ShopReview::class, 'shop_review_id');
    }
}
