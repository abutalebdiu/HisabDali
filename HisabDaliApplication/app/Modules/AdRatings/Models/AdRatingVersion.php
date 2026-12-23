<?php

namespace App\Modules\AdRatings\Models;

use App\Support\Casts\JsonObject;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M80.15 What an opinion said before it was changed. Written only by AdRatings, read only by HisabDali. Added by hand (batch 24). */
class AdRatingVersion extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'ad_rating_versions';

    protected $guarded = ['*'];

    protected $attributes = ['words' => '{}'];

    protected function casts(): array
    {
        return ['stars' => 'integer', 'words' => JsonObject::class, 'written_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
