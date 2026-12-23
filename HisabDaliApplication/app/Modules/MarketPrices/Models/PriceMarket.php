<?php

namespace App\Modules\MarketPrices\Models;

use App\Models\District;
use App\Models\Upazila;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** M29.01 A haat, bazar, arat or wholesale market of a city. Kept at /admin/price_markets, proposed by people from the panel. Added by hand (batch 25). */
class PriceMarket extends Model
{
    use HasUuids;

    public const PROPOSED = 'proposed';

    public const ACTIVE = 'active';

    public const CLOSED = 'closed';

    public const REFUSED = 'refused';

    public const STATES = [self::PROPOSED, self::ACTIVE, self::CLOSED, self::REFUSED];

    public const TYPES = ['haat', 'bazar', 'arat', 'city'];

    protected $table = 'price_markets';

    protected $fillable = ['name_bn', 'name_en', 'type', 'upazila_id', 'days', 'state', 'position'];

    protected $attributes = ['type' => 'haat', 'state' => self::ACTIVE, 'position' => 0];

    protected function casts(): array
    {
        return ['days' => 'array', 'position' => 'integer'];
    }

    public function upazila(): BelongsTo
    {
        return $this->belongsTo(Upazila::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by');
    }

    /** What is sold there; none = everything. */
    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(PriceSubject::class, 'price_market_subjects');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('price_markets.state', self::ACTIVE)->orderBy('position')->orderBy('name_bn');
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(price_markets.name_bn) like ?', [$like])
            ->orWhereRaw("lower(coalesce(price_markets.name_en, '')) like ?", [$like])
            ->orWhereHas('upazila', fn (Builder $u) => $u->whereRaw('lower(name_bn) like ?', [$like])->orWhereRaw("lower(coalesce(name_en, '')) like ?", [$like])));
    }

    public function label(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'en' && filled($this->name_en) ? $this->name_en : $this->name_bn;
    }

    /** "সাভার, ঢাকা"; load upazila and district with it on lists. */
    public function placeLabel(): string
    {
        return implode(', ', array_filter([$this->upazila?->label(), $this->district?->label()]));
    }

    public function auditLabel(): string
    {
        return $this->name_bn;
    }

    /** Does it sit on this day (Y-m-d)? */
    public function sitsOn(string $day): bool
    {
        return blank($this->days) || in_array((int) date('w', strtotime($day.' 12:00:00 UTC')), array_map(intval(...), $this->days), true);
    }

    /** "রবি, বুধ", or "প্রতিদিন". */
    public function daysLabel(): string
    {
        return blank($this->days) ? (string) __('market_prices.every_day')
            : implode(', ', array_map(fn ($d) => (string) __('market_prices.days.'.(int) $d), $this->days));
    }
}
