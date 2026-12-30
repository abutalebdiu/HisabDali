<?php

namespace App\Modules\ExpiryWatch\Support;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\FeedGoods\Models\FeedGood;
use App\Modules\Lots\Models\Lot;
use App\Modules\Lots\Support\LotTracker;
use App\Modules\Lots\Support\LotView;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockException;
use App\Modules\Stock\Support\StockQty;
use App\Support\Access\Access;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * M60.04 Lots of a feed shop that are out of date or soon will be: read from
 * M09 each time, nothing is kept. Throwing away is an ordinary stock paper
 * (damage) with this lot, taken back on the page of that paper. Added by hand
 * (batch 37).
 */
final class Watch
{
    public const REPORT = 'commerce.feed_shop.expiry';

    public const OVER = 'over';

    /** @return list<string> */
    public static function tabs(): array
    {
        return [self::OVER, ...array_map(strval(...), (array) WatchSettings::get('within'))];
    }

    /** Lots with stock left and a day on the packet. $f: kind, company (as Goods::filtered). @param array<string, mixed> $f @return Builder<Lot> */
    public static function query(Business $b, array $f = []): Builder
    {
        $company = (string) ($f['company'] ?? '');

        return Lot::query()->withoutGlobalScope('business')->select('lots.*', 'feed_goods.kind as good_kind', 'feed_goods.company_party_id as good_party_id', 'feed_goods.company_name as good_company')
            ->join('items', 'items.id', '=', 'lots.item_id')->leftJoin('feed_goods', 'feed_goods.item_id', '=', 'lots.item_id')
            ->where('lots.business_id', $b->getKey())->where('lots.status', Lot::OPEN)->where('lots.qty_balance', '>', 0)->whereNotNull('lots.expires_on')->where('items.track_expiry', true)
            ->when(filled($f['kind'] ?? null), fn ($q) => $q->where('feed_goods.kind', $f['kind']))
            ->when(Str::isUuid($company), fn ($q) => $q->where(fn ($w) => $w->where('feed_goods.company_party_id', $company)->orWhere('lots.party_id', $company)))
            ->when(str_starts_with($company, 'n:'), fn ($q) => $q->whereNull('feed_goods.company_party_id')->whereRaw('lower(feed_goods.company_name) = ?', [mb_strtolower(mb_substr($company, 2))]));
    }

    /** @param Builder<Lot> $query @return Builder<Lot> */
    public static function tab(Builder $query, string $tab, string $today): Builder
    {
        return $tab === self::OVER ? $query->where('lots.expires_on', '<', $today) : $query->whereBetween('lots.expires_on', [$today, self::plus($today, (int) $tab)]);
    }

    /** Lots on each tab. @param array<string, mixed> $f @return array<string, int> */
    public static function counts(Business $b, array $f, string $today): array
    {
        $out = [];

        foreach (self::tabs() as $tab) {
            $out[$tab] = self::tab(self::query($b, $f), $tab, $today)->count();
        }

        return $out;
    }

    /** With what a row shows, the first to end on top. @param Builder<Lot> $query @return Builder<Lot> */
    public static function ordered(Builder $query): Builder
    {
        return $query->with(['item.baseUnit', 'item.packUnit', 'party'])->orderBy('lots.expires_on')->orderByRaw('lower(items.name)')->orderBy('lots.id');
    }

    /**
     * What the rest of each lot cost when it came: its share of the paper
     * that brought it, before any later correction. In one query; a lot
     * without a cost is left out.
     *
     * @param  iterable<Lot>  $lots
     * @return array<string, int> lot id => paisa
     */
    public static function costs(iterable $lots): array
    {
        $left = collect($lots)->mapWithKeys(fn (Lot $l) => [(string) $l->id => Num::parse((string) $l->qty_balance, Num::QTY)]);

        if ($left->isEmpty()) {
            return [];
        }

        return DB::table('lot_allocations as a')->join('stock_movements as m', 'm.id', '=', 'a.stock_movement_id')->whereIn('a.lot_id', $left->keys())->where('a.qty_base', '>', 0)->where('m.qty_base', '>', 0)
            ->whereIn('m.movement_type', ['purchase_in', 'opening', 'adjust_in', 'process_in'])->groupBy('a.lot_id')->selectRaw('a.lot_id, sum(m.total_cost_paisa * a.qty_base / m.qty_base) as cost, sum(a.qty_base) as qty')->get()
            ->mapWithKeys(fn ($r) => [(string) $r->lot_id => (int) round((float) $r->cost * $left[(string) $r->lot_id] / 1000 / max(0.001, (float) $r->qty))])->all();
    }

    /**
     * The purchase each lot came with when goods can still go back on it, for
     * who may give back: lot id => address of the common page of returns.
     *
     * @param  iterable<Lot>  $lots
     * @return array<string, string>
     */
    public static function returns(iterable $lots): array
    {
        $by = collect($lots)->filter(fn (Lot $l) => $l->source_type === 'purchase' && Str::isUuid((string) $l->source_ref_id))->mapWithKeys(fn (Lot $l) => [(string) $l->id => (string) $l->source_ref_id]);

        if ($by->isEmpty() || ! Access::allows('core.purchase.return.create')) {
            return [];
        }

        $posted = Voucher::query()->whereIn('id', $by->unique()->values())->where('voucher_type', 'purchase')->where('status', Voucher::POSTED)->pluck('id')->map(strval(...))->flip();

        return $by->filter(fn (string $id) => $posted->has($id))->map(fn (string $id, string $lot) => route('panel.purchases.return_create', ['purchase' => $id, 'lot' => $lot]))->all();
    }

    /** One lot of the shop, or 404. */
    public static function find(Business $b, string $id): Lot
    {
        Str::isUuid($id) || abort(404);

        return self::ordered(self::query($b))->whereKey($id)->first() ?? abort(404);
    }

    /** Where it stands: store id => name and how much. @return array<string, array{name: string, qty: int}> */
    public static function stores(Lot $lot): array
    {
        $in = array_filter(LotTracker::storeBalances((string) $lot->id), fn (int $q) => $q > 0);
        $names = StockLocation::query()->withoutGlobalScope('business')->where('business_id', $lot->business_id)->whereIn('id', array_keys($in))->get()->reject->isTransit()->pluck('name', 'id');

        return collect($in)->filter(fn (int $q, string $id) => $names->has($id))->map(fn (int $q, string $id) => ['name' => (string) $names[$id], 'qty' => $q])->all();
    }

    /**
     * "Thrown away": a stock paper of the kind damage for this lot, in the
     * base unit of the good.
     *
     * @param  array{store_id: string, qty: string, reason: string, done_on: string, form_key: string}  $data
     *
     * @throws StockException and those of Lots and Posting
     */
    public static function throwAway(Business $b, Lot $lot, array $data, string $userId): StockEntry
    {
        return DB::transaction(function () use ($b, $lot, $data, $userId) {
            // The lot first: a form sent twice at once waits here and gets the first paper.
            Lot::query()->withoutGlobalScope('business')->whereKey($lot->getKey())->lockForUpdate()->first();
            $key = strtolower($data['form_key']);
            $before = StockEntry::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('client_uuid', $key)->first();

            return $before ?? Adjustments::create($b, 'damage', [
                'item_id' => (string) $lot->item_id, 'store_id' => $data['store_id'], 'qty' => $data['qty'], 'unit_id' => (string) $lot->item->base_unit_id, 'reason' => $data['reason'], 'date' => $data['done_on'],
                'lot_id' => (string) $lot->getKey(), 'confirm_expired' => true,
            ], userId: $userId, clientUuid: $key);
        });
    }

    public static function company(Lot $lot, array $names): string
    {
        return (string) ($names[(string) $lot->getAttribute('good_party_id')] ?? $lot->getAttribute('good_company'));
    }

    /** @param Collection<int, Lot> $lots @param array<string, int>|null $costs null = may not be seen @param array<string, string> $names companies by party id @param array<string, string> $filters */
    public static function paper(Business $b, User $user, Collection $lots, ?array $costs, array $names, array $filters, string $format): Response
    {
        $today = WatchSettings::today();
        $keys = ['expiry', 'days', 'name', 'kind', 'company', 'lot', 'left', ...($costs === null ? [] : ['cost']), 'supplier', 'source'];

        return ReportExport::respond($b, $user, ReportRegistry::find(self::REPORT), ReportPeriod::make('custom', $today, $today),
            array_map(fn (string $k) => ['key' => $k, 'label' => \App\Modules\FeedGoods\Support\ShopWords::say('expiry_watch.columns.'.$k, [], $b), 'money' => $k === 'cost', 'align' => $k === 'cost' ? 'right' : 'left'], $keys),
            $lots->map(fn (Lot $l) => [
                'expiry' => Fmt::date($l->expires_on->toDateString()), 'days' => self::left($l, $today), 'name' => (string) $l->item->name, 'kind' => self::kind($l), 'company' => self::company($l, $names), 'lot' => $l->lot_no, 'left' => StockQty::text($l->item, $l->qty_balance, $b),
                'supplier' => (string) $l->party?->name, 'source' => LotView::source($l),
            ] + ($costs === null ? [] : ['cost' => isset($costs[(string) $l->id]) ? Fmt::money($costs[(string) $l->id]) : '']))->all(),
            $costs === null ? null : ['expiry' => __('expiry_watch.total'), 'cost' => Fmt::money(array_sum($costs))], $format, $costs !== null, $filters);
    }

    /** "আর ১২ দিন", "৩ দিন আগে শেষ", "আজই শেষ দিন". */
    public static function left(Lot $lot, string $today): string
    {
        $n = (int) $lot->daysLeft($today);

        return (string) __('expiry_watch.'.($n < 0 ? 'ended' : ($n === 0 ? 'last_day' : 'in_days')), ['n' => \App\Support\Display::number(abs($n))]);
    }

    public static function kind(Lot $lot): string
    {
        return (string) __(in_array($lot->getAttribute('good_kind'), FeedGood::KINDS, true) ? 'feed_goods.options.kind.'.$lot->getAttribute('good_kind') : 'expiry_watch.other_goods');
    }

    public static function plus(string $today, int $days): string
    {
        return CarbonImmutable::parse($today)->addDays($days)->toDateString();
    }
}
