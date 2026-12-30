<?php

namespace App\Modules\SafeDeals\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M80.18 The two of a safe deal do not agree. Either they settle it, or an
 * admin decides, and one of them may ask once for another look; money moves
 * only when it is final. Written only by Support\SafeDealTroubles.
 *
 *     open ─┬─(both agree)───────────────────────▶ final
 *           └─▶ decided ─┬─(nobody asked again)──▶ final
 *                        └─▶ appealed ─(another admin)─▶ final
 *
 * Added by hand (batch 48).
 */
class SafeDealTrouble extends Model
{
    use HasUuids;

    public const OPEN = 'open';

    public const DECIDED = 'decided';

    public const APPEALED = 'appealed';

    public const FINAL = 'final';

    /** What the buyer can say is wrong. */
    public const BUYER_REASONS = ['not_as_said', 'broken', 'missing', 'fake', 'not_come', 'other'];

    /** What the seller can say: no code or no word though the thing was given, it did not come back. */
    public const SELLER_REASONS = ['no_code', 'no_word', 'not_back', 'other'];

    protected $table = 'safe_deal_troubles';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::OPEN, 'offer_goods' => false, 'goods_back' => false];

    protected function casts(): array
    {
        return ['offer_paisa' => 'integer', 'back_paisa' => 'integer', 'offer_goods' => 'boolean', 'goods_back' => 'boolean', 'other_at' => 'datetime', 'decided_at' => 'datetime', 'appeal_until' => 'datetime', 'appealed_at' => 'datetime', 'final_at' => 'datetime'];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(SafeDeal::class, 'safe_deal_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(SafeDealPhoto::class)->orderBy('created_at')->orderBy('id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function finisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'final_by');
    }

    public function auditLabel(): string
    {
        return (string) $this->deal?->number;
    }
}
