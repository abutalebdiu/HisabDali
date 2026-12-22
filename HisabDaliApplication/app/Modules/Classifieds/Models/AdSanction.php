<?php

namespace App\Modules\Classifieds\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M80.08 Somebody's ads stand last, are hidden, or the person is shut out of
 * ads, from one time to another. Written only by
 * App\Modules\AdReview\Support\AdSanctions; read by Ad::scopeShown() and
 * whyNot() here. Added by hand (batch 20).
 */
class AdSanction extends Model
{
    use HasUuids;

    public const LOW = 'low';

    public const HIDDEN = 'hidden';

    public const BANNED = 'banned';

    protected $table = 'ad_sanctions';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['step' => 'integer', 'from_at' => 'datetime', 'until_at' => 'datetime', 'lifted_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function ad(): BelongsTo
    {
        return $this->belongsTo(Ad::class);
    }

    /** Holds right now. */
    public function scopeRunning(Builder $query): Builder
    {
        return $query->whereNull('lifted_at')->where('from_at', '<=', now())->where(fn (Builder $q) => $q->whereNull('until_at')->orWhere('until_at', '>', now()));
    }

    public function isRunning(): bool
    {
        return $this->lifted_at === null && $this->from_at->lte(now()) && ($this->until_at === null || $this->until_at->isFuture());
    }

    /** Shut out of ads now: no new ad, chat, offer or call. */
    public static function banOf(string $userId): ?self
    {
        return static::query()->running()->where('user_id', $userId)->where('kind', self::BANNED)->orderByRaw('until_at DESC NULLS FIRST')->first();
    }
}
