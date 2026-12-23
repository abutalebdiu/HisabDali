<?php

namespace App\Modules\AdRatings\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M80.15 Whom the poster named as the buyer when the ad was marked as sold; that person is asked for an opinion. Written only by AdRatingAsks. Added by hand (batch 24). */
class AdRatingAsk extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'ad_rating_asks';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
