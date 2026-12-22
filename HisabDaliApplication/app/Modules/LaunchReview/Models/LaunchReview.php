<?php

namespace App\Modules\LaunchReview\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M26.05 One security review before the marketplace opens to everybody. Written only by LaunchReviews. Added by hand (batch 18). */
class LaunchReview extends Model
{
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['checks' => 'array', 'checked_at' => 'datetime', 'sign1_at' => 'datetime', 'sign2_at' => 'datetime', 'passed_at' => 'datetime', 'valid_until' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function points(): HasMany
    {
        return $this->hasMany(LaunchPoint::class);
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function firstSigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sign1_by');
    }

    public function secondSigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sign2_by');
    }

    /** open, passed, old or ended. */
    public function stateKey(): string
    {
        return match (true) {
            $this->ended_at !== null => 'ended',
            $this->passed_at === null => 'open',
            $this->valid_until->isPast() => 'old',
            default => 'passed',
        };
    }
}
