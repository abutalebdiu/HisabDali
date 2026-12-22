<?php

namespace App\Modules\AdReview\Models;

use App\Models\User;
use App\Modules\Classifieds\Models\Ad;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M80.07 One decision about an ad. Written only by App\Modules\AdReview\Support\AdReviews. Added by hand (batch 20). */
class AdDecision extends Model
{
    use HasUuids;

    public const LIVE = 'live';

    public const FIX = 'fix';

    public const REJECTED = 'rejected';

    public const DOWN = 'down';

    /** Not good for the poster's name (a fix is no refusal). */
    public const BAD = [self::REJECTED, self::DOWN];

    public const UPDATED_AT = null;

    protected $table = 'ad_decisions';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['by_machine' => 'boolean', 'flags' => 'array', 'looked_at' => 'datetime', 'created_at' => 'datetime'];
    }

    public function ad(): BelongsTo
    {
        return $this->belongsTo(Ad::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    /** Let through by the machine, and no admin has looked yet. */
    public function scopeToLook(Builder $query): Builder
    {
        return $query->where('by_machine', true)->whereNull('looked_at');
    }

    /** "ঝাপসা ছবি। দুই নম্বর ছবিটা বদলান": the reason and the admin's own words. @param array<string, string> $names AdRejectReason::names() */
    public function why(array $names): string
    {
        return collect([$this->reason_key === null ? null : ($names[$this->reason_key] ?? $this->reason_key), $this->words])->filter()->join(': ');
    }
}
