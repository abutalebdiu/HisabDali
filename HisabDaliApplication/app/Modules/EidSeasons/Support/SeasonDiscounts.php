<?php

namespace App\Modules\EidSeasons\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Modules\ClothGoods\Models\ClothGood;
use App\Modules\EidSeasons\Models\EidDiscount;
use App\Modules\EidSeasons\Models\EidSeason;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M62.05 The only writer of eid_discounts. A discount is set once by who may
 * (season.manage), within his own limit and the most the platform allows, as
 * ShopOffers does; at the counter it then counts against nobody's limit
 * (SeasonPrices). It is stopped, not changed: another one takes its place.
 * Discounts of two seasons never run on the same day. Added by hand (batch 38).
 */
final class SeasonDiscounts
{
    /**
     * @param  array{scope: string, category_id?: ?string, cloth_good_id?: ?string, item_id?: ?string, kind: string, percent_bp?: ?int, off_paisa?: ?int, from_on?: ?string, to_on?: ?string}  $data
     *
     * @throws SeasonException off, over, many, target, days_in, there, overlap, too_much, nothing_left, over_role
     */
    public static function add(Business $business, EidSeason $season, array $data, string $userId): EidDiscount
    {
        return Seasons::locked($business, function () use ($business, $season, $data, $userId) {
            $season = Seasons::query($business)->findOrFail($season->getKey());
            in_array($season->state(), ['coming', 'running'], true) || throw new SeasonException($season->off_at === null ? 'over' : 'off');
            $most = (int) SeasonSettings::get('discounts_max');
            $season->discounts()->whereNull('stopped_at')->count() < $most || throw new SeasonException('many', ['n' => Display::number($most)]);
            $row = self::row($business, $season, $data);
            [$from, $to] = $row->range();

            if ($from > $to || ($row->from_on !== null && $row->from_on->toDateString() !== $from) || ($row->to_on !== null && $row->to_on->toDateString() !== $to)) {
                throw new SeasonException('days_in', ['days' => $season->days()], 'to_on');
            }

            $season->discounts()->whereNull('stopped_at')->where('scope', $row->scope)->get()->contains(fn (EidDiscount $d) => $d->category_id === $row->category_id && $d->cloth_good_id === $row->cloth_good_id && $d->item_id === $row->item_id && self::meet($d->setRelation('season', $season), $from, $to))
                && throw new SeasonException('there', ['name' => $row->what()], 'scope');
            self::apart($business, $season, [$row]);
            self::fits($business, $row, $userId);
            $row->forceFill(['created_by' => $userId])->save();
            Audit::record('commerce.tailoring.season.discount_added', $row, summary: __('eid_seasons.audit.discount_added', ['what' => $row->auditLabel()], 'bn'), business: $business);

            return $row;
        });
    }

    public static function stop(Business $business, EidDiscount $discount): void
    {
        Seasons::locked($business, function () use ($business, $discount) {
            $row = EidDiscount::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with('season')->findOrFail($discount->getKey());

            if ($row->stopped_at === null) {
                $row->forceFill(['stopped_at' => now()])->save();
                Audit::record('commerce.tailoring.season.discount_stopped', $row, summary: __('eid_seasons.audit.discount_stopped', ['what' => $row->auditLabel()], 'bn'), business: $business);
            }
        });
    }

    /** The days of a season were moved: its discounts must still not meet those of another. @throws SeasonException overlap */
    public static function stillFit(Business $business, EidSeason $season): void
    {
        self::apart($business, $season, $season->discounts()->whereNull('stopped_at')->get()->each(fn (EidDiscount $d) => $d->setRelation('season', $season))->all(), 'ends_on');
    }

    /**
     * Goods whose price after this discount is below what they cost on average; for who may see costs.
     *
     * @return list<array{name: string, price: int, cost: int}> in paisa a piece
     */
    public static function belowCost(Business $business, EidSeason $season, array $data): array
    {
        $row = self::row($business, $season, $data);
        $items = self::items($business, $row);
        $costs = DB::table('item_costs')->where('business_id', $business->getKey())->whereIn('item_id', $items->modelKeys())->whereNotNull('avg_unit_cost')->pluck('avg_unit_cost', 'item_id');
        $out = [];

        foreach ($items as $item) {
            $price = self::price($item);
            $cost = isset($costs[$item->getKey()]) ? intdiv(Num::parse((string) $costs[$item->getKey()], Num::RATE) + 50, 100) : 0;
            $after = $price - min($price, self::offOne($row, $price));
            $cost > 0 && $after < $cost && $out[] = ['name' => (string) $item->name, 'price' => $after, 'cost' => $cost];
        }

        return $out;
    }

    /** Off one piece of this price. */
    private static function offOne(EidDiscount $row, int $price): int
    {
        return $row->kind === EidDiscount::PERCENT ? Num::mulDiv($price, (int) $row->percent_bp, 10000) : (int) $row->off_paisa;
    }

    /** @param array<string, mixed> $data @throws SeasonException target */
    private static function row(Business $business, EidSeason $season, array $data): EidDiscount
    {
        $scope = $data['scope'];
        $column = ['category' => 'category_id', 'good' => 'cloth_good_id', 'item' => 'item_id'][$scope] ?? null;
        $id = $column === null ? null : ($data[$column] ?? null);
        $there = match ($scope) {
            'category' => filled($id) && ProductCategory::query()->whereKey($id)->exists(),
            'good' => filled($id) && ClothGood::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($id)->exists(),
            'item' => filled($id) && Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('item_type', '!=', 'service')->whereKey($id)->exists(),
            default => true,
        };
        $there || throw new SeasonException('target', [], $column ?? 'scope');
        $row = new EidDiscount;
        $row->forceFill(['business_id' => $business->getKey(), 'season_id' => $season->getKey(), 'scope' => $scope, 'category_id' => null, 'cloth_good_id' => null, 'item_id' => null, 'kind' => $data['kind'], 'percent_bp' => $data['kind'] === EidDiscount::PERCENT ? $data['percent_bp'] : null,
            'off_paisa' => $data['kind'] === EidDiscount::TAKA ? $data['off_paisa'] : null, 'from_on' => $data['from_on'] ?? null, 'to_on' => $data['to_on'] ?? null]);
        $column === null || $row->forceFill([$column => $id]);

        return $row->setRelation('season', $season);
    }

    /** The most in percent, something left of every price, and the limit of who sets it. @throws SeasonException */
    private static function fits(Business $business, EidDiscount $row, string $userId): void
    {
        $field = $row->kind === EidDiscount::PERCENT ? 'percent' : 'off';
        $limit = DiscountLimits::limitFor($business, $userId);
        $most = (int) SeasonSettings::get('max_percent');
        $show = fn (float $n) => Display::digits(rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.'));
        // The percent is the same for every price; a sum has to be looked at beside each.
        $prices = $row->kind === EidDiscount::PERCENT ? [['', 1000000]] : self::items($business, $row)->map(fn (Item $i) => [(string) $i->name, self::price($i)])->filter(fn (array $p) => $p[1] > 0)->all();

        foreach ($prices as [$name, $price]) {
            $off = self::offOne($row, $price);
            $off < $price || throw new SeasonException('nothing_left', ['item' => $name, 'price' => Money::show($price)], $field);
            $off * 100 <= $price * $most || throw new SeasonException($name === '' ? 'too_much' : 'too_much_item', ['item' => $name, 'max' => Display::number($most)], $field);
            $limit === null || DiscountLimits::within($off, $price, $limit) || throw new SeasonException('over_role', ['max' => $show($limit)], $field);
        }
    }

    /** @param list<EidDiscount> $rows @throws SeasonException overlap */
    private static function apart(Business $business, EidSeason $season, array $rows, string $field = 'form'): void
    {
        $others = $rows === [] ? collect() : EidDiscount::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('season_id', '!=', $season->getKey())->whereNull('stopped_at')->with('season')->get()->filter(fn (EidDiscount $d) => $d->season->off_at === null);

        foreach ($rows as $row) {
            [$from, $to] = $row->range();

            if ($from <= $to && ($other = $others->first(fn (EidDiscount $d) => self::meet($d, $from, $to))) !== null) {
                throw new SeasonException('overlap', ['name' => $other->season->label(), 'days' => $other->season->days()], $field);
            }
        }
    }

    private static function meet(EidDiscount $row, string $from, string $to): bool
    {
        [$a, $b] = $row->range();

        return $a <= $b && $a <= $to && $b >= $from;
    }

    /** The goods it is for; never a service. @return Collection<int, Item> */
    private static function items(Business $business, EidDiscount $row): Collection
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Item::ACTIVE)->where('item_type', '!=', 'service')
            ->when($row->scope === 'item', fn ($q) => $q->whereKey($row->item_id))->when($row->scope === 'good', fn ($q) => $q->whereIn('id', DB::table('cloth_variants')->where('cloth_good_id', $row->cloth_good_id)->select('item_id')))
            ->when($row->scope === 'category', fn ($q) => $q->whereIn('category_id', SeasonPrices::below((string) $row->category_id)))->orderBy('name')->limit((int) SeasonSettings::get('items_max'))->get();
    }

    private static function price(Item $item): int
    {
        return $item->sell_price === null ? 0 : Money::toPaisa(Num::format(Num::parse((string) $item->sell_price, 2), 2));
    }
}
