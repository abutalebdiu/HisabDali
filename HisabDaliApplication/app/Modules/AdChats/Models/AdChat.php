<?php

namespace App\Modules\AdChats\Models;

use App\Models\User;
use App\Modules\Classifieds\Models\Ad;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M80.06 One talk of the poster of an ad and one person about that ad; made and moved only by AdChats. Pages ask with ofPerson(). Added by hand (batch 20). */
class AdChat extends Model
{
    use HasUuids;

    /** Who asked about the ad, and whose ad it is. */
    public const BUYER = 'buyer';

    public const POSTER = 'poster';

    protected $table = 'ad_chats';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['last_no' => 'integer', 'buyer_unread' => 'integer', 'poster_unread' => 'integer', 'last_at' => 'datetime', 'delete_after' => 'datetime'];
    }

    public function ad(): BelongsTo
    {
        return $this->belongsTo(Ad::class);
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'poster_id');
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(AdChatMessage::class)->orderBy('message_no');
    }

    public function offers(): HasMany
    {
        return $this->hasMany(AdOffer::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(AdChatReport::class)->orderByDesc('created_at');
    }

    public function scopeOfPerson(Builder $query, User $user, ?string $side = null): Builder
    {
        return match ($side) {
            self::BUYER => $query->where('ad_chats.buyer_id', $user->getKey()),
            self::POSTER => $query->where('ad_chats.poster_id', $user->getKey()),
            default => $query->where(fn (Builder $q) => $q->where('ad_chats.buyer_id', $user->getKey())->orWhere('ad_chats.poster_id', $user->getKey())),
        };
    }

    public function sideOf(User $user): string
    {
        return (string) $this->poster_id === (string) $user->getKey() ? self::POSTER : self::BUYER;
    }

    public static function other(string $side): string
    {
        return $side === self::BUYER ? self::POSTER : self::BUYER;
    }

    public function personOf(string $side): string
    {
        return (string) ($side === self::BUYER ? $this->buyer_id : $this->poster_id);
    }

    /** The name the other one reads: the poster's is the name on the ad, but not while it is being changed and nobody has looked at it. */
    public function nameOf(string $side): string
    {
        $onAd = in_array($this->ad?->state, [null, Ad::DRAFT, Ad::REVIEW, Ad::FIX], true) ? null : $this->ad->contact_name;

        return (string) ($side === self::BUYER ? $this->buyer?->name : (filled($onAd) ? $onAd : $this->poster?->name));
    }

    public function unreadOf(string $side): int
    {
        return $side === self::BUYER ? $this->buyer_unread : $this->poster_unread;
    }

    public function auditType(): string
    {
        return 'ad_chat';
    }

    /** The number of the ad: the audit log is no copy of what people write. */
    public function auditLabel(): string
    {
        return (string) ($this->ad?->number ?? '-');
    }
}
