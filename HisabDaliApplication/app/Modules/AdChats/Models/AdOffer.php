<?php

namespace App\Modules\AdChats\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M80.05 A price somebody named for an ad. A "yes" is no sale: HisabDali holds no money and no goods. Written only by AdOffers. Added by hand (batch 20). */
class AdOffer extends Model
{
    use HasUuids;

    /** Waits for the poster. */
    public const OPEN = 'open';

    /** The poster named another price: waits for the asker. */
    public const OTHER = 'other';

    public const YES = 'yes';

    public const NO = 'no';

    /** A new one took its place; the asker took it back. */
    public const REPLACED = 'replaced';

    public const BACK = 'back';

    protected $table = 'ad_offers';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::OPEN];

    protected function casts(): array
    {
        return ['price_paisa' => 'integer', 'other_paisa' => 'integer', 'answered_at' => 'datetime'];
    }

    public function chat(): BelongsTo
    {
        return $this->belongsTo(AdChat::class, 'ad_chat_id');
    }

    public function scopeWaiting(Builder $query): Builder
    {
        return $query->whereIn('ad_offers.state', [self::OPEN, self::OTHER]);
    }

    /** What the two agreed on. */
    public function agreedPaisa(): int
    {
        return $this->other_paisa ?? $this->price_paisa;
    }
}
