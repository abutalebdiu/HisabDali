<?php

namespace App\Modules\AdChats\Models;

use App\Models\User;
use App\Modules\Classifieds\Models\Ad;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M80.05 Somebody asks the poster of an ad to call them. The poster sees the number only until it is done. Written only by AdCalls. Added by hand (batch 20). */
class AdCall extends Model
{
    use HasUuids;

    public const TIMES = ['any', 'morning', 'noon', 'afternoon', 'evening'];

    protected $table = 'ad_calls';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }

    public function ad(): BelongsTo
    {
        return $this->belongsTo(Ad::class);
    }

    /** Who wants to be called. */
    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopeWaiting(Builder $query): Builder
    {
        return $query->whereNull('ad_calls.done_at');
    }

    public function isWaiting(): bool
    {
        return $this->done_at === null;
    }
}
