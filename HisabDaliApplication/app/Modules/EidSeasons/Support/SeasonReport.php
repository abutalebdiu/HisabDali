<?php

namespace App\Modules\EidSeasons\Support;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\ClothGoods\Support\ClothSold;
use App\Modules\EidSeasons\Models\EidSeason;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Sales\Support\SalesSettings;
use App\Modules\Stock\Support\StockQty;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * M62.05 A season in figures, out of the common sales and returns of its days
 * whatever way they were sold: by day, category, good, size and colour, what
 * was given off (by the season, by hand), what is left after cost, sewing
 * orders taken, and day 1 beside day 1 of another season. Reads only. Added by
 * hand (batch 38).
 */
final class SeasonReport
{
    public const REPORT = 'commerce.tailoring.eid_season';

    public const BY = ['day', 'category', 'good'];

    /** First day and the last one that has been, or null before it began; some days of it when they are asked for. @return array{0: string, 1: string}|null */
    public static function span(EidSeason $season, ?string $from = null, ?string $to = null): ?array
    {
        $last = min($season->ends_on->toDateString(), Seasons::today());
        $to = $to === null ? $last : min($to, $last);
        $from = max($season->starts_on->toDateString(), $from ?? '');

        return $from <= $to ? [$from, $to] : null;
    }

    /** @return array<string, int> day => what was sold less what came back, in paisa; every day of the time */
    public static function days(Business $business, string $from, string $to): array
    {
        $out = [];

        for ($day = CarbonImmutable::parse($from); $day->toDateString() <= $to; $day = $day->addDay()) {
            $out[$day->toDateString()] = 0;
        }

        foreach (self::papers($business, $from, $to)->groupBy('v.voucher_date')->selectRaw("v.voucher_date::text as day, sum(v.total_paisa * (case when v.voucher_type = 'sale' then 1 else -1 end)) as n")->get() as $r) {
            $out[$r->day] = (int) $r->n;
        }

        return $out;
    }

    /** @return array{sold: int, back: int, net: int, memos: int, average: int, season: int, hand: int, orders: int, sewing: int} */
    public static function sums(Business $business, EidSeason $season, string $from, string $to): array
    {
        $r = self::papers($business, $from, $to)->selectRaw("count(*) filter (where v.voucher_type = 'sale') as memos, coalesce(sum(v.total_paisa) filter (where v.voucher_type = 'sale'), 0) as sold, coalesce(sum(v.total_paisa) filter (where v.voucher_type = 'sale_return'), 0) as back")->first();
        $off = self::papers($business, $from, $to)->where('v.voucher_type', 'sale')->join('voucher_lines as l', 'l.voucher_id', '=', 'v.id')->where('l.line_kind', VoucherLine::ITEM)->selectRaw("coalesce(sum(l.discount_paisa), 0) as all_off, coalesce(sum((l.meta->'eid_discount'->>'paisa')::bigint), 0) as season")->first();
        $orders = DB::table('tailor_orders')->where('business_id', $business->getKey())->where('state', '!=', 'cancelled')->whereBetween('taken_on', [$from, $to])->selectRaw('count(*) as n, coalesce(sum(total_paisa), 0) as paisa')->first();
        [$memos, $sold] = [(int) $r->memos, (int) $r->sold];

        return ['sold' => $sold, 'back' => (int) $r->back, 'net' => $sold - (int) $r->back, 'memos' => $memos, 'average' => $memos === 0 ? 0 : (int) round($sold / $memos), 'season' => (int) $off->season, 'hand' => (int) $off->all_off - (int) $off->season, 'orders' => (int) $orders->n, 'sewing' => (int) $orders->paisa];
    }

    /** Income of these sales and returns less the cost of the goods, from the books; for who may see costs. @return array{cost: int, earned: int} */
    public static function earned(Business $business, string $from, string $to): array
    {
        $r = self::papers($business, $from, $to)->join('ledger_entries as e', 'e.id', '=', 'v.journal_entry_id')->join('ledger_lines as g', 'g.entry_id', '=', 'e.id')->join('accounts as a', 'a.id', '=', 'g.account_id')
            ->selectRaw("coalesce(sum(g.credit) filter (where a.account_type = 'income'), 0) - coalesce(sum(g.debit) filter (where a.account_type = 'income'), 0) as income, coalesce(sum(g.debit) filter (where a.code = ?), 0) - coalesce(sum(g.credit) filter (where a.code = ?), 0) as cost", [SalesSettings::account('cogs'), SalesSettings::account('cogs')])->first();

        return ['cost' => (int) $r->cost, 'earned' => (int) $r->income - (int) $r->cost];
    }

    /** What was sold less what came back, after discounts. @return list<array{name: string, paisa: int}> the most money first */
    public static function categories(Business $business, string $from, string $to): array
    {
        $en = app()->getLocale() === 'en';

        return self::papers($business, $from, $to)->join('voucher_lines as l', 'l.voucher_id', '=', 'v.id')->where('l.line_kind', VoucherLine::ITEM)->join('items as i', 'i.id', '=', 'l.item_id')->leftJoin('product_categories as c', 'c.id', '=', 'i.category_id')->groupBy('c.id', 'c.name_bn', 'c.name_en')
            ->selectRaw("c.name_bn, c.name_en, sum((l.amount_paisa - coalesce(l.discount_paisa, 0)) * (case when v.voucher_type = 'sale' then 1 else -1 end)) as n")->orderByDesc('n')->get()->map(fn ($r) => ['name' => (string) (($en ? $r->name_en : $r->name_bn) ?? __('eid_seasons.no_category')), 'paisa' => (int) $r->n])->all();
    }

    /** Clothes by good, size and colour. @return array{good: list<array<string, mixed>>, size: list<array<string, mixed>>, colour: list<array<string, mixed>>} */
    public static function clothes(Business $business, string $from, string $to): array
    {
        $rows = ClothSold::of($business, ReportPeriod::make('custom', $from, $to))['rows'];

        return ['good' => ClothSold::by($rows, 'good'), 'size' => ClothSold::by($rows, 'size'), 'colour' => ClothSold::by($rows, 'colour')];
    }

    /** Goods bought in these days and still here. @return Collection<int, array{item: Item, bought: float, left: float}> the most left first */
    public static function left(Business $business, string $from, string $to): Collection
    {
        $bought = DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->where('v.business_id', $business->getKey())->where('v.status', Voucher::POSTED)->where('v.voucher_type', 'purchase')->whereBetween('v.voucher_date', [$from, $to])->where('l.line_kind', VoucherLine::ITEM)->groupBy('l.item_id')->selectRaw('l.item_id, sum(l.qty_base) as n')->pluck('n', 'item_id');

        return $bought->isEmpty() ? collect() : Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', $bought->keys())->with(['baseUnit', 'stockCost'])->get()
            ->map(fn (Item $i) => ['item' => $i, 'bought' => (float) $bought[$i->getKey()], 'left' => min((float) $bought[$i->getKey()], $i->stockQty())])->filter(fn (array $r) => $r['left'] > 0)->sortByDesc('left')->take((int) SeasonSettings::get('left_max'))->values();
    }

    /**
     * Day 1 beside day 1; only the days of this season that are looked at.
     *
     * @param  array<string, int>  $days  of this season, as days()
     * @return array{rows: list<array{n: int, day: string, now: int, then: int}>, now: int, then: int}
     */
    public static function beside(Business $business, EidSeason $season, array $days, EidSeason $other): array
    {
        $before = (int) $season->starts_on->diffInDays(CarbonImmutable::parse((string) array_key_first($days)));
        $from = CarbonImmutable::parse($other->starts_on->toDateString())->addDays($before);
        $then = array_values(self::days($business, $from->toDateString(), min($from->addDays(count($days) - 1)->toDateString(), $other->ends_on->toDateString())));
        $rows = array_map(fn (string $day, int $i) => ['n' => $before + $i + 1, 'day' => $day, 'now' => $days[$day], 'then' => $then[$i] ?? 0], array_keys($days), array_keys(array_keys($days)));

        return ['rows' => $rows, 'now' => array_sum($days), 'then' => array_sum(array_column($rows, 'then'))];
    }

    /** @param array{0: string, 1: string} $span */
    public static function respond(Business $business, User $user, EidSeason $season, array $span, string $by, string $format): Response
    {
        [$from, $to] = $span;
        $rows = match ($by) {
            'day' => array_map(fn (string $day, int $n) => ['name' => Display::date(CarbonImmutable::parse($day)), 'paisa' => $n], array_keys($all = self::days($business, $from, $to)), $all),
            'category' => self::categories($business, $from, $to),
            default => array_map(fn (array $r) => ['name' => $r['word'], 'qty' => $r['qty'], 'paisa' => $r['paisa']], self::clothes($business, $from, $to)['good']),
        };
        $columns = array_values(array_filter([['key' => 'name', 'label' => (string) __('eid_seasons.by.'.$by)], $by === 'good' ? ['key' => 'qty', 'label' => (string) __('eid_seasons.cols.qty'), 'align' => 'right'] : null, ['key' => 'paisa', 'label' => (string) __('eid_seasons.cols.net'), 'money' => true, 'numeric' => true, 'align' => 'right']]));

        return ReportExport::respond($business, $user, ReportRegistry::find(self::REPORT), ReportPeriod::make('custom', $from, $to), $columns, array_map(fn (array $r) => ['paisa' => Money::show($r['paisa'])] + $r, $rows), $rows === [] ? null : ['name' => (string) __('reports.total'), 'qty' => '', 'paisa' => Money::show(array_sum(array_column($rows, 'paisa')))], $format, true, [(string) __('eid_seasons.singular') => $season->label()]);
    }

    /** "১২ পিস" */
    public static function qty(Item $item, float $qty): string
    {
        return StockQty::text($item, $qty);
    }

    private static function papers(Business $business, string $from, string $to): Builder
    {
        return DB::table('vouchers as v')->where('v.business_id', $business->getKey())->where('v.status', Voucher::POSTED)->whereIn('v.voucher_type', ['sale', 'sale_return'])->whereBetween('v.voucher_date', [$from, $to]);
    }
}
