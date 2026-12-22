<?php

namespace App\Modules\Sellers\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * M24.05 One step of a seller application or licence, with its reason.
 * Rows are only added (App\Modules\Sellers\Support\DecisionLog). Added by
 * hand (batch 10).
 */
class SellerDecision extends Model
{
    use HasUuids;

    public const PROFILE = 'profile';

    public const LICENCE = 'licence';

    /** An online listing (M15.12, batch 12). */
    public const LISTING = 'listing';

    /** Only created_at: a row never changes. */
    public const UPDATED_AT = null;

    protected $table = 'seller_decisions';

    protected $fillable = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Seller decisions are never changed.'));
        static::deleting(fn () => throw new LogicException('Seller decisions are never deleted.'));
    }

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** Who did it, for the seller: an admin's name is not shown to them. */
    public function actorLabel(bool $forAdmin): string
    {
        return match ($this->actor_type) {
            'system' => __('sellers.history.by_system'),
            'admin' => $forAdmin ? (string) ($this->actor?->name ?? __('sellers.history.by_us')) : __('sellers.history.by_us'),
            default => (string) ($this->actor?->name ?? '—'),
        };
    }
}
