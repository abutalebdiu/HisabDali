<?php

namespace App\Modules\EidSeasons\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\ProductCategory;
use App\Modules\ClothGoods\Models\ClothGood;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M62.05 What is given off in a season, for the whole shop, a category, a cloth good or one item. Written by App\Modules\EidSeasons\Support\SeasonDiscounts only. Added by hand (batch 38). */
class EidDiscount extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** From the narrowest to the widest: the narrowest wins. */
    public const SCOPES = ['item', 'good', 'category', 'shop'];

    public const PERCENT = 'percent';

    public const TAKA = 'taka';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['percent_bp' => 'integer', 'off_paisa' => 'integer', 'from_on' => 'date:Y-m-d', 'to_on' => 'date:Y-m-d', 'stopped_at' => 'immutable_datetime'];
    }

    public function season(): BelongsTo
    {
        return $this->belongsTo(EidSeason::class, 'season_id')->withoutGlobalScope('business');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class);
    }

    public function good(): BelongsTo
    {
        return $this->belongsTo(ClothGood::class, 'cloth_good_id')->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    /** First and last day it counts: its own days, never outside the season. @return array{0: string, 1: string} */
    public function range(): array
    {
        $season = $this->season;

        return [max($season->starts_on->toDateString(), $this->from_on?->toDateString() ?? ''), min($season->ends_on->toDateString(), $this->to_on?->toDateString() ?? '9999-12-31')];
    }

    /** "সব মাল", "পাঞ্জাবি" */
    public function what(): string
    {
        return match ($this->scope) {
            'category' => (string) (app()->getLocale() === 'en' ? $this->category?->name_en : $this->category?->name_bn),
            'good' => (string) $this->good?->name,
            'item' => (string) $this->item?->name,
            default => (string) __('eid_seasons.scopes.shop'),
        };
    }

    /** "২০%", "একটায় ৳50.00" */
    public function howMuch(): string
    {
        return $this->kind === self::PERCENT ? Display::digits(rtrim(rtrim(number_format($this->percent_bp / 100, 2, '.', ''), '0'), '.')).'%' : (string) __('eid_seasons.off_each', ['sum' => Money::show((int) $this->off_paisa)]);
    }

    public function auditLabel(): string
    {
        return $this->season->label().': '.$this->what().' '.$this->howMuch();
    }
}
