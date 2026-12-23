<?php

namespace App\Modules\MarketPrices\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M29.01 One price told of a thing at a market on a day. Written only by
 * Support\Prices, read by the board only through Support\PriceBook: who told
 * it (user_id) is never for a page outside the admin. Added by hand (batch 25).
 */
class MarketPrice extends Model
{
    use HasUuids;

    public const KINDS = ['wholesale', 'farm', 'retail'];

    public const WAITING = 'waiting';

    public const NEW = 'new';

    public const CHECKED = 'checked';

    public const REFUSED = 'refused';

    /** Sources of the office: checked from the start. */
    public const OFFICE = ['admin', 'file', 'service'];

    /** Told by somebody with an account. */
    public const PEOPLE = ['person', 'reporter'];

    protected $table = 'market_prices';

    protected $guarded = [];

    protected $hidden = ['user_id', 'checked_by'];

    protected function casts(): array
    {
        return [
            'day' => 'date:Y-m-d', 'told_low_paisa' => 'integer', 'told_high_paisa' => 'integer',
            'low_milli' => 'integer', 'high_milli' => 'integer', 'middle_milli' => 'integer',
            'checked_at' => 'datetime', 'replaced_at' => 'datetime',
        ];
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(PriceSubject::class, 'price_subject_id');
    }

    public function market(): BelongsTo
    {
        return $this->belongsTo(PriceMarket::class, 'price_market_id');
    }

    public function teller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Those that count: not waiting, not refused, not corrected. */
    public function scopeCounting(Builder $query): Builder
    {
        return $query->whereNull('market_prices.replaced_at')->whereIn('market_prices.state', [self::NEW, self::CHECKED]);
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('market_prices.replaced_at');
    }

    public function isByPeople(): bool
    {
        return in_array($this->source, self::PEOPLE, true);
    }
}
