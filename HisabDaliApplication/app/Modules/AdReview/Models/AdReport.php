<?php

namespace App\Modules\AdReview\Models;

use App\Models\User;
use App\Modules\Classifieds\Models\Ad;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M80.08 What one person told us about an ad. Written only by App\Modules\AdReview\Support\AdReports. Added by hand (batch 20). */
class AdReport extends Model
{
    use HasUuids;

    /** Words: ad_review.report.reasons. */
    public const REASONS = ['fraud', 'wrong_category', 'forbidden', 'sold', 'same_again', 'offensive', 'other'];

    public const OPEN = 'open';

    public const CLOSED = 'closed';

    /** Nothing wrong; the ad was sent back or taken off; and something was done about the person. */
    public const FINE = 'fine';

    public const DOWN = 'down';

    public const PERSON = 'person';

    protected $table = 'ad_reports';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['closed_at' => 'datetime'];
    }

    public function ad(): BelongsTo
    {
        return $this->belongsTo(Ad::class);
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'poster_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('state', self::OPEN);
    }
}
