<?php

namespace App\Modules\EidSeasons\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Modules\EidSeasons\Models\EidDiscount;
use App\Modules\Items\Models\Item;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M62.05 The discount of the season on a line of the counter or of the common
 * sale form. The page fills it in as the line's own discount; here the server
 * works out for the day of the bill how much of it is the season's:
 *
 *  - the narrowest rule wins (item, cloth good, nearest category, shop), never
 *    two on a line, never on a service;
 *  - at most what the line's own discount is: what the seller took off is not
 *    given;
 *  - mark() writes it on the line (meta eid_discount: season_id, discount_id,
 *    paisa), aside() takes it out of what counts against the seller's own
 *    limit, after working it out once more (SalesService and SaleType).
 *
 * Bills of a service, of the online shop and so on never call mark(). A
 * discount that was stopped still counts for bills of that day, since a
 * counter without internet did not hear of it. Added by hand (batch 38).
 */
final class SeasonPrices
{
    /**
     * @param  list<string>  $itemIds
     * @param  bool  $stopped  those that were stopped on this very day too
     * @return array<string, EidDiscount> item id => the one that counts on this day
     */
    public static function on(Business|string $business, array $itemIds, string $day, bool $stopped = true): array
    {
        $rules = self::rules($business, $day, $day)->filter(fn (EidDiscount $d) => $d->stopped_at === null || ($end = $d->stopped_at->setTimezone('Asia/Dhaka')->toDateString()) > $day || ($stopped && $end === $day));

        return $rules->isEmpty() ? [] : array_map(fn (array $some) => $some[0], array_filter(self::candidates($business, $rules, $itemIds)));
    }

    /** What the rule takes off this line. */
    public static function off(EidDiscount $rule, int $amountPaisa, int $qtyBase): int
    {
        return min($amountPaisa, $rule->kind === EidDiscount::PERCENT ? Num::mulDiv($amountPaisa, (int) $rule->percent_bp, 10000) : Num::mulDiv(max(0, $qtyBase), (int) $rule->off_paisa, 1000));
    }

    /** @param list<array<string, mixed>> $lines of SaleBuilder @return list<array<string, mixed>> */
    public static function mark(Business $business, array $lines, string $day): array
    {
        $own = array_filter($lines, fn (array $l) => $l['line_kind'] === 'item' && (int) ($l['meta']['line_discount_paisa'] ?? 0) > 0);

        foreach ($own === [] ? [] : self::parts($business, $own, $day) as $i => $part) {
            $lines[$i]['meta']['eid_discount'] = $part;
        }

        return $lines;
    }

    /**
     * The bill without what the season gives, for DiscountLimits::check. The
     * meta of a line is believed only as far as it can be worked out again.
     *
     * @param  iterable<mixed>  $lines  all lines of the sale (arrays or voucher lines)
     * @param  list<array{amount: int, discount: int, name: string}>  $own  one for each item line, in order
     * @return array{0: int, 1: int, 2: list<array{amount: int, discount: int, name: string}>}
     */
    public static function aside(Business $business, string $day, iterable $lines, int $subtotal, int $discount, array $own): array
    {
        $items = array_values(array_filter([...$lines], fn ($l) => data_get($l, 'line_kind') === 'item'));
        $marked = array_filter($items, fn ($l) => ! empty(((array) data_get($l, 'meta', []))['eid_discount']));

        foreach ($marked === [] ? [] : self::parts($business, $marked, $day) as $i => $part) {
            $paisa = min($part['paisa'], (int) (((array) data_get($items[$i], 'meta'))['eid_discount']['paisa'] ?? 0));
            $subtotal -= $paisa;
            $discount -= $paisa;

            if (isset($own[$i])) {
                $own[$i] = ['amount' => $own[$i]['amount'] - $paisa, 'discount' => $own[$i]['discount'] - $paisa] + $own[$i];
            }
        }

        return [$subtotal, $discount, $own];
    }

    /** What the pages need to fill it in: rules, and for each item those that may count, the narrowest first; null = no season. @return array{rules: list<array<string, mixed>>, items: array<string, list<int>>, units: array<string, array<string, int>>}|null */
    public static function forPage(Business $business): ?array
    {
        $today = Seasons::today();
        $rules = self::rules($business, CarbonImmutable::parse($today)->subDays(31)->toDateString(), CarbonImmutable::parse($today)->addDays(7)->toDateString())->filter(fn (EidDiscount $d) => $d->stopped_at === null)->values();

        if ($rules->isEmpty()) {
            return null;
        }

        $at = $rules->map(fn (EidDiscount $d) => (string) $d->getKey())->flip();
        $items = array_map(fn (array $some) => array_map(fn (EidDiscount $d) => $at[(string) $d->getKey()], $some), array_filter(self::candidates($business, $rules, null)));
        $byPiece = array_keys(array_filter($items, fn (array $some) => array_filter($some, fn (int $i) => $rules[$i]->kind === EidDiscount::TAKA) !== []));
        $units = $byPiece === [] ? [] : array_map(fn (array $u) => array_map(fn (array $o) => (int) $o['factor'], $u['options']), ItemUnits::forMany(Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', $byPiece)->with(['baseUnit', 'packUnit'])->get(), $business));

        return ['rules' => $rules->map(fn (EidDiscount $d) => ['words' => (string) __('eid_seasons.line', ['name' => $d->season->label(), 'off' => $d->howMuch()]), 'kind' => $d->kind, 'percent' => $d->percent_bp === null ? null : rtrim(rtrim(number_format($d->percent_bp / 100, 2, '.', ''), '0'), '.'), 'off' => $d->off_paisa, 'from' => $d->range()[0], 'to' => $d->range()[1]])->all(), 'items' => $items, 'units' => $units];
    }

    /** A category and all below it. @return list<string> */
    public static function below(string $categoryId): array
    {
        $parents = self::parents();

        return array_values(array_filter(array_keys($parents), fn (string $id) => in_array($categoryId, self::way($parents, $id), true)));
    }

    /** @param array<int, mixed> $lines @return array<int, array{season_id: string, discount_id: string, paisa: int}> by the key of the line */
    private static function parts(Business $business, array $lines, string $day): array
    {
        $ids = array_values(array_unique(array_map(fn ($l) => (string) data_get($l, 'item_id'), $lines)));
        $rules = self::on($business, $ids, $day);
        // On the day a rule was stopped the pages give what comes after it, a counter without internet still the stopped one: the one that gives more counts.
        $stands = array_filter($rules, fn (EidDiscount $r) => $r->stopped_at !== null) === [] ? [] : self::on($business, $ids, $day, false);
        $out = [];

        foreach ($rules === [] ? [] : $lines as $i => $line) {
            $off = fn (?EidDiscount $rule) => $rule === null ? 0 : min((int) (((array) data_get($line, 'meta'))['line_discount_paisa'] ?? 0), self::off($rule, (int) data_get($line, 'amount_paisa'), Num::parse((string) data_get($line, 'qty_base'), Num::QTY)));
            $id = (string) data_get($line, 'item_id');
            $rule = $off($stands[$id] ?? null) > $off($rules[$id] ?? null) ? $stands[$id] : ($rules[$id] ?? null);
            $paisa = $off($rule);
            $paisa > 0 && $out[$i] = ['season_id' => (string) $rule->season_id, 'discount_id' => (string) $rule->getKey(), 'paisa' => $paisa];
        }

        return $out;
    }

    /** Rules of seasons with a day between these. @return Collection<int, EidDiscount> */
    private static function rules(Business|string $business, string $from, string $to): Collection
    {
        // A shop that switched the module off has no page left to stop a discount on.
        if (! ModuleSwitch::on($business instanceof Business ? $business : Business::query()->findOrFail($business), 'M62')) {
            return collect();
        }

        return EidDiscount::query()->withoutGlobalScope('business')->where('eid_discounts.business_id', $business instanceof Business ? $business->getKey() : $business)->whereHas('season', fn ($q) => $q->withoutGlobalScope('business')->where('starts_on', '<=', $to)->where('ends_on', '>=', $from))
            ->with(['season', 'category', 'good', 'item'])->orderByDesc('created_at')->get()->filter(function (EidDiscount $d) use ($from, $to) {
                [$a, $b] = $d->range();

                return $a <= $b && $a <= $to && $b >= $from;
            })->values();
    }

    /** @param Collection<int, EidDiscount> $rules @param list<string>|null $itemIds null = all @return array<string, list<EidDiscount>> narrowest first */
    private static function candidates(Business|string $business, Collection $rules, ?array $itemIds): array
    {
        $by = $rules->groupBy('scope');
        $goods = isset($by['good']) ? DB::table('cloth_variants')->whereIn('cloth_good_id', $by['good']->pluck('cloth_good_id'))->pluck('cloth_good_id', 'item_id') : collect();
        $parents = isset($by['category']) ? self::parents() : [];
        $out = [];

        foreach (DB::table('items')->where('business_id', $business instanceof Business ? $business->getKey() : $business)->where('item_type', '!=', 'service')->when($itemIds !== null, fn ($q) => $q->whereIn('id', $itemIds), fn ($q) => $q->where('status', Item::ACTIVE))->get(['id', 'category_id']) as $item) {
            $some = collect($by['item'] ?? [])->where('item_id', $item->id)->concat(collect($by['good'] ?? [])->where('cloth_good_id', $goods[$item->id] ?? ''));

            foreach ($parents === [] ? [] : self::way($parents, (string) $item->category_id) as $category) {
                $some = $some->concat($by['category']->where('category_id', $category));
            }

            $out[(string) $item->id] = $some->concat($by['shop'] ?? [])->values()->all();
        }

        return $out;
    }

    /** @return array<string, ?string> category id => the one above it */
    private static function parents(): array
    {
        return ProductCategory::query()->pluck('parent_id', 'id')->all();
    }

    /** A category, the one above it, and so on. @param array<string, ?string> $parents @return list<string> */
    private static function way(array $parents, string $id): array
    {
        $way = [];

        while ($id !== '' && ! in_array($id, $way, true) && array_key_exists($id, $parents)) {
            $way[] = $id;
            $id = (string) $parents[$id];
        }

        return $way;
    }
}
