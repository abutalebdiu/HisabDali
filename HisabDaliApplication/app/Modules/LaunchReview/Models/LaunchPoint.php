<?php

namespace App\Modules\LaunchReview\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M26.05 One point a person looked at in a review, with what they saw. Written only by LaunchReviews. Added by hand (batch 18). */
class LaunchPoint extends Model
{
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['ok' => 'boolean', 'seen_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
