<?php

namespace App\Modules\BuildQuotes\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\BuildGoods\Models\BuildGood;
use App\Modules\BuildGoods\Support\BuildUnits;
use App\Modules\BuildQuotes\Models\BuildQuote;
use App\Modules\PriceChanges\Models\PriceChange;
use App\Modules\PriceChanges\Support\PriceNow;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\QuotationLine;
use App\Modules\Quotations\Models\QuotationLink;
use App\Modules\Quotations\Support\QuotationSettings;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M64.05 Quotations for big orders to read: the list, what is in stock beside
 * what is asked, sums by kind, what would be earned, whose prices changed, and
 * what of an order is billed and delivered. Added by hand (batch 39).
 */
final class QuoteBook
{
    public const SHOWS = ['open', 'soon', 'won', 'lost', 'all'];

    public const WON = [Quotation::ACCEPTED, ...Quotation::ORDER_STATUSES];

    public const LOST = [Quotation::REJECTED, Quotation::EXPIRED, Quotation::CANCELLED];

    /** Those whose place another one took are only in "all". @return Builder<BuildQuote> */
    public static function list(Business $b, string $show, string $q = ''): Builder
    {
        $like = '%'.addcslashes(mb_strtolower($q), '%_\\').'%';
        $soon = CarbonImmutable::parse(QuotationSettings::today())->addDays(QuoteSettings::get('soon_days'))->toDateString();
        $on = fn (Builder $w, array $states) => $w->whereIn('q.status', $states);

        return Quotes::query($b)->select('build_quotes.*')->join('quotations as q', 'q.id', '=', 'build_quotes.quotation_id')->with(['quotation.party', 'site', 'after'])
            ->when($show !== 'all', fn ($w) => $w->whereNotExists(fn ($x) => $x->selectRaw('1')->from('build_quotes as n')->whereColumn('n.before_id', 'build_quotes.id')))
            ->when($show === 'open', fn ($w) => $on($w, Quotation::OPEN)->orderBy('q.valid_until'))->when($show === 'soon', fn ($w) => $on($w, Quotation::OPEN)->where('q.valid_until', '<=', $soon)->orderBy('q.valid_until'))
            ->when($show === 'won', fn ($w) => $on($w, self::WON))->when($show === 'lost', fn ($w) => $on($w, self::LOST))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->whereRaw('lower(build_quotes.work) like ?', [$like])->orWhereRaw('lower(q.number) like ?', [$like])->orWhereRaw('lower(q.order_number) like ?', [$like])->orWhereRaw('lower(q.prospect_name) like ?', [$like])
                ->orWhereExists(fn ($p) => $p->selectRaw('1')->from('parties')->whereColumn('parties.id', 'q.party_id')->whereRaw('lower(parties.name) like ?', [$like]))))
            ->orderByDesc('q.quote_date')->orderByDesc('build_quotes.created_at');
    }

    /** open, soon, won or lost. */
    public static function group(Quotation $q): string
    {
        return match (true) {
            in_array($q->status, self::WON, true) => 'won',
            in_array($q->status, self::LOST, true) => 'lost',
            $q->valid_until->toDateString() <= CarbonImmutable::parse(QuotationSettings::today())->addDays(QuoteSettings::get('soon_days'))->toDateString() => 'soon',
            default => 'open',
        };
    }

    /**
     * Goods whose company changed the selling price after they were written on
     * the quotation: quotation id => item ids.
     *
     * @param  list<string>  $quotationIds
     * @return array<string, list<string>>
     */
    public static function changedItems(Business $b, array $quotationIds): array
    {
        return $quotationIds === [] ? [] : DB::table('quotation_lines as l')->join('price_change_lines as p', 'p.item_id', '=', 'l.item_id')->join('price_changes as c', 'c.id', '=', 'p.price_change_id')
            ->where('l.business_id', $b->getKey())->whereIn('l.quotation_id', $quotationIds)->where('c.state', PriceChange::APPLIED)->where('p.skipped', false)->whereNotNull('p.set_sell')->whereColumn('c.applied_at', '>', 'l.created_at')
            ->distinct()->get(['l.quotation_id', 'l.item_id'])->groupBy('quotation_id')->map(fn (Collection $g) => $g->pluck('item_id')->map(strval(...))->values()->all())->all();
    }

    /**
     * Each line with stock, cost and what is earned, sums by kind and in all.
     * Sums in paisa; stock in thousandths of the unit of the line.
     *
     * @return array{rows: list<array{line: QuotationLine, unit: string, have: ?int, short: bool, buy: ?int, earn: ?int, below: bool, hire: bool}>, kinds: list<array{kind: string, qty: string}>, hire: int, goods: int, earn: int, unknown: int, below: int}
     */
    public static function figures(Business $b, Quotation $q): array
    {
        $lines = $q->lines()->with(['item.baseUnit', 'item.packUnit', 'item.stockCost', 'unit'])->get();
        $items = $lines->pluck('item')->filter()->unique('id')->values();
        $ids = $items->map(fn ($i) => (string) $i->getKey())->all();
        [$buys, $kinds] = [PriceNow::lines($b, $ids, 'buy'), BuildGood::query()->withoutGlobalScope('business')->whereIn('item_id', $ids)->pluck('kind', 'item_id')];
        $out = ['rows' => [], 'kinds' => [], 'hire' => 0, 'goods' => 0, 'earn' => 0, 'unknown' => 0, 'below' => 0];
        // Two lines of one good share the stock.
        [$asked, $sums] = [[], []];

        foreach ($lines as $l) {
            $asked[(string) $l->item_id] = ($asked[(string) $l->item_id] ?? 0) + Num::toBase($l->qtyMilli(), self::factor($b, $l));
        }

        foreach ($lines as $l) {
            $id = (string) $l->item_id;

            if (Quotes::isHire($l)) {
                $out['hire'] += $l->netPaisa();
                $out['rows'][] = ['line' => $l, 'unit' => $l->unitLabel(), 'have' => null, 'short' => false, 'buy' => null, 'earn' => null, 'below' => false, 'hire' => true];

                continue;
            }

            $factor = self::factor($b, $l);
            $stock = $l->item->track_stock ? Num::parse(number_format($l->item->stockQty(), 3, '.', ''), Num::QTY) : null;
            $buy = PriceNow::buy($l->item, $factor, $buys->get($id));
            $earn = $buy === null ? null : $l->netPaisa() - Num::mulDiv($l->qtyMilli(), $buy, 1000);
            $out['rows'][] = ['line' => $l, 'unit' => BuildUnits::word((string) $l->unit?->key), 'have' => $stock === null ? null : Num::mulDiv($stock, 1000000, $factor), 'short' => $stock !== null && $asked[$id] > $stock, 'buy' => $buy, 'earn' => $earn, 'below' => $earn !== null && $earn < 0, 'hire' => false];
            $out['goods'] += $l->netPaisa();
            $out['earn'] += $earn ?? 0;
            $out['unknown'] += $earn === null ? 1 : 0;
            $out['below'] += $earn !== null && $earn < 0 ? 1 : 0;

            // "রড ৬.৫ টন": in the unit the kind is spoken of.
            if (($kind = $kinds->get($id)) !== null) {
                $units = ItemUnits::options($l->item, $b);
                $key = BuildUnits::priceUnit($kind, (string) $l->item->baseUnit?->key, array_column($units, 'key'));
                $of = collect($units)->firstWhere('key', $key)['factor'] ?? 1000000;
                $sums[$kind.'|'.$key] = ($sums[$kind.'|'.$key] ?? 0) + Num::mulDiv(Num::toBase($l->qtyMilli(), $factor), 1000000, $of);
            }
        }

        foreach ($sums as $at => $milli) {
            [$kind, $key] = explode('|', $at);
            $out['kinds'][] = ['kind' => (string) __('build_goods.options.kind.'.$kind), 'qty' => \App\Support\Display::quantity(Num::format($milli, 3)).' '.BuildUnits::word($key)];
        }

        return $out;
    }

    /**
     * What of an order is billed, delivered and left, by good, in spoken
     * units. Delivered is what a challan that arrived has, of the bills of the
     * order or of the order itself.
     *
     * @return list<array{name: string, ordered: string, billed: string, sent: string, left: string, done: bool}>
     */
    public static function progress(Business $b, Quotation $q): array
    {
        $lines = $q->lines()->with(['item.baseUnit', 'item.packUnit', 'unit'])->get()->reject(Quotes::isHire(...));
        $sales = QuotationLink::query()->withoutGlobalScope('business')->where('quotation_id', $q->getKey())->where('kind', QuotationLink::INVOICE)->pluck('voucher_id')->all();
        $sent = [];
        $add = function (string $item, mixed $qty, int $factor) use (&$sent) {
            $sent[$item] = ($sent[$item] ?? 0) + Num::toBase(Num::parse((string) $qty, Num::QTY), $factor);
        };
        $arrived = fn () => DB::table('challan_lines as cl')->join('challans as ch', 'ch.id', '=', 'cl.challan_id')->where('ch.business_id', $b->getKey())->where('ch.status', 'delivered');
        $sales === [] || $arrived()->join('voucher_lines as vl', 'vl.id', '=', 'cl.source_line_id')->join('vouchers as v', 'v.id', '=', 'vl.voucher_id')->whereIn('v.id', $sales)->where('v.status', Voucher::POSTED)->get(['cl.item_id', 'cl.qty', 'vl.factor'])->each(fn ($r) => $add((string) $r->item_id, $r->qty, Num::parse((string) ($r->factor ?? '1'), Num::FACTOR)));
        $factors = $lines->mapWithKeys(fn (QuotationLine $l) => [(string) $l->id => self::factor($b, $l)]);
        $arrived()->whereIn('cl.source_line_id', $factors->keys()->all())->get(['cl.item_id', 'cl.qty', 'cl.source_line_id'])->each(fn ($r) => $add((string) $r->item_id, $r->qty, $factors[(string) $r->source_line_id]));
        $out = [];

        foreach ($lines->groupBy('item_id') as $id => $of) {
            $item = $of->first()->item;
            $ordered = (int) $of->sum(fn (QuotationLine $l) => Num::toBase($l->qtyMilli(), $factors[(string) $l->id]));
            $billed = (int) $of->sum(fn (QuotationLine $l) => Num::toBase($l->invoicedMilli(), $factors[(string) $l->id]));
            $gone = $sent[(string) $id] ?? 0;
            $say = fn (int $milli) => BuildUnits::spoken($item, Num::format($milli, 3));
            $out[] = ['name' => $item->name, 'ordered' => $say($ordered), 'billed' => $say($billed), 'sent' => $say($gone), 'left' => $say(max(0, $ordered - $gone)), 'done' => $gone >= $ordered];
        }

        return $out;
    }

    /**
     * Quotations given in some days (without those another one took the place
     * of), and what customers said yes to in those days.
     *
     * @return array{rows: Collection<int, BuildQuote>, given: int, given_sum: int, won: int, won_sum: int, lost: int, lost_sum: int}
     */
    public static function period(Business $b, string $from, string $to): array
    {
        $rows = self::list($b, 'all')->whereNotExists(fn ($x) => $x->selectRaw('1')->from('build_quotes as n')->whereColumn('n.before_id', 'build_quotes.id'))->whereBetween('q.quote_date', [$from, $to])->get();
        $start = CarbonImmutable::parse($from, 'Asia/Dhaka')->startOfDay()->utc();
        $end = CarbonImmutable::parse($to, 'Asia/Dhaka')->endOfDay()->utc();
        $won = Quotes::query($b)->join('quotations as q', 'q.id', '=', 'build_quotes.quotation_id')->whereIn('q.status', self::WON)->whereBetween('q.accepted_at', [$start, $end])->selectRaw('count(*) as n, coalesce(sum(q.total_paisa + q.vat_paisa), 0) as s')->toBase()->first();
        $lost = $rows->filter(fn (BuildQuote $r) => self::group($r->quotation) === 'lost');
        $sum = fn (Collection $of) => (int) $of->sum(fn (BuildQuote $r) => $r->quotation->grandPaisa());

        return ['rows' => $rows, 'given' => $rows->count(), 'given_sum' => $sum($rows), 'won' => (int) $won->n, 'won_sum' => (int) $won->s, 'lost' => $lost->count(), 'lost_sum' => $sum($lost)];
    }

    /** Base units in one unit of the line, in millionths. */
    private static function factor(Business $b, QuotationLine $l): int
    {
        return ItemUnits::factor($l->item, $b, (string) $l->unit_id) ?? 1000000;
    }
}
