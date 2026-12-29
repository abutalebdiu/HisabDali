<?php

namespace App\Modules\BookSeasons\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\BookGoods\Models\BookGood;
use App\Modules\BookGoods\Support\BookShelf;
use App\Modules\BookSeasons\Models\PublisherTerm;
use App\Modules\Items\Models\Item;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\PurchaseDues;
use App\Modules\Purchases\Support\PurchaseMath;
use App\Modules\Stock\Support\Num;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M66.04 What can go back to one supplier on a day: his purchases that stand,
 * what of each was not returned yet and is on hand, and until when by his
 * terms. A good that was never bought from him on a purchase (opening stock)
 * is not here. Quantities are thousandths of the smallest unit, sums paisa.
 * Reads only. Added by hand (batch 40).
 */
final class ReturnOffer
{
    /**
     * @param  array<string, array{item: Item, good: ?BookGood, have: int, in_time: int, late: int, soonest: ?int, parts: list<array{line: VoucherLine, voucher_id: string, number: string, day: string, last_day: ?string, days_left: ?int, late: bool, left: int, store: string}>}>  $goods  by item id
     * @param  array<string, array<string, int>>  $stores  on hand by item id and store id
     * @param  array{bought: int, returned: int, most: int}|null  $limit  by the percent of the terms, null when none was typed
     */
    private function __construct(public readonly Party $party, public readonly ?PublisherTerm $terms, public readonly string $day, public readonly array $goods, private readonly array $stores, public readonly ?array $limit) {}

    public static function of(Business $b, Party $party, ?string $day = null): self
    {
        $day ??= SeasonSettings::today();
        $terms = Terms::of($b, (string) $party->getKey());
        $lines = VoucherLine::query()->withoutGlobalScope('business')->select('voucher_lines.*', 'vouchers.number as paper', 'vouchers.voucher_date as bought_on')->join('vouchers', 'vouchers.id', '=', 'voucher_lines.voucher_id')
            ->where('vouchers.business_id', $b->getKey())->where('vouchers.voucher_type', 'purchase')->where('vouchers.status', Voucher::POSTED)->where('vouchers.party_id', $party->getKey())->where('vouchers.voucher_date', '<=', $day)
            ->where('voucher_lines.line_kind', VoucherLine::ITEM)->whereNotNull('voucher_lines.stock_location_id')
            // The newest last day first: what is taken back longest goes back first.
            ->orderByDesc('vouchers.voucher_date')->orderByDesc('vouchers.created_at')->orderBy('voucher_lines.line_no')->limit((int) SeasonSettings::get('lines_max'))->get();
        // The same count as the common page of returns, for all purchases at once.
        $left = PurchaseDues::returnable((new Voucher)->setRelation('lines', $lines));
        $ids = $lines->pluck('item_id')->map(strval(...))->unique()->values()->all();
        $items = Item::query()->withoutGlobalScope('business')->whereIn('id', $ids)->with(['baseUnit', 'packUnit'])->get()->keyBy(fn (Item $i) => (string) $i->getKey());
        $books = BookShelf::of($b, $ids);
        $stores = [];

        foreach ($ids === [] ? [] : DB::table('stock_balances')->where('business_id', $b->getKey())->whereIn('item_id', $ids)->groupBy('item_id', 'stock_location_id')->selectRaw('item_id, stock_location_id, sum(qty_base) as n')->get() as $r) {
            $stores[(string) $r->item_id][(string) $r->stock_location_id] = max(0, Num::parse((string) $r->n, Num::QTY));
        }

        $goods = [];
        $inTime = [];

        foreach ($lines as $line) {
            $bought = substr((string) $line->bought_on, 0, 10);
            $last = $terms?->return_days === null ? null : CarbonImmutable::parse($bought)->addDays($terms->return_days)->toDateString();
            $late = $last !== null && $last < $day;
            $late || $inTime[] = $line;
            $n = $left[$line->id]['left'] ?? 0;
            $id = (string) $line->item_id;

            if ($n <= 0 || ! isset($items[$id])) {
                continue;
            }

            $goods[$id] ??= ['item' => $items[$id], 'good' => $books->get($id), 'have' => array_sum($stores[$id] ?? []), 'in_time' => 0, 'late' => 0, 'soonest' => null, 'parts' => []];
            $goods[$id]['parts'][] = ['line' => $line, 'voucher_id' => (string) $line->voucher_id, 'number' => (string) $line->paper, 'day' => $bought, 'last_day' => $last, 'days_left' => $last === null ? null : (int) CarbonImmutable::parse($day)->diffInDays(CarbonImmutable::parse($last), false), 'late' => $late, 'left' => $n, 'store' => (string) $line->stock_location_id];
        }

        foreach ($goods as $id => $g) {
            $rest = $stores[$id] ?? [];
            [$goods[$id]['in_time'], $goods[$id]['late']] = array_map(function (bool $late) use ($g, &$rest) {
                $sum = 0;

                foreach ($g['parts'] as $part) {
                    if ($part['late'] === $late && ($n = min($part['left'], $rest[$part['store']] ?? 0)) > 0) {
                        $rest[$part['store']] -= $n;
                        $sum += $n;
                    }
                }

                return $sum;
            }, [false, true]);
            $goods[$id]['soonest'] = collect($g['parts'])->where('late', false)->whereNotNull('days_left')->min('days_left');
        }

        $goods = array_filter($goods, fn (array $g) => $g['in_time'] + $g['late'] > 0);
        uasort($goods, fn (array $x, array $y) => strcmp(mb_strtolower((string) $x['item']->name), mb_strtolower((string) $y['item']->name)));

        return new self($party, $terms, $day, $goods, $stores, self::limit($terms, collect($inTime)));
    }

    /**
     * From which purchases so many of each good go back: those still in time first, the newest last day first; late ones only after a yes.
     *
     * @param  array<string, int>  $wanted  item id => thousandths
     * @return array<string, list<array{line: VoucherLine, voucher_id: string, number: string, day: string, last_day: ?string, late: bool, qty: int, value: int}>> by purchase id
     */
    public function share(array $wanted, bool $late): array
    {
        $out = [];

        foreach ($wanted as $id => $need) {
            $g = $this->goods[$id] ?? throw new SeasonException('not_from_him', [], 'qty.'.$id);

            if ($need > $g['in_time'] + $g['late']) {
                throw new SeasonException('not_so_many', ['name' => $g['item']->name, 'n' => self::text($g['in_time'] + $g['late'], $g['item'])], 'qty.'.$id);
            }

            if ($need > $g['in_time'] && ! $late) {
                throw new SeasonException('late', ['name' => $g['item']->name, 'n' => self::text($g['in_time'], $g['item'])], 'late_ok');
            }

            $rest = $this->stores[$id] ?? [];

            foreach ([false, true] as $round) {
                foreach ($g['parts'] as $part) {
                    if ($part['late'] !== $round || $need <= 0 || ($n = min($need, $part['left'], $rest[$part['store']] ?? 0)) <= 0) {
                        continue;
                    }

                    $rest[$part['store']] -= $n;
                    $need -= $n;
                    $out[$part['voucher_id']][] = ['qty' => $n, 'value' => PurchaseMath::returnValue($part['line']->netPaisa(), $n, Num::parse((string) $part['line']->qty_base, Num::QTY))] + $part;
                }
            }

            // Late and early goods stood in one store: what the count above promised is not there.
            $need > 0 && throw new SeasonException('not_so_many', ['name' => $g['item']->name, 'n' => self::text($wanted[$id] - $need, $g['item'])], 'qty.'.$id);
        }

        return $out;
    }

    /** Whether so much more is above the percent he takes back. */
    public function over(int $value): bool
    {
        return $this->limit !== null && $this->limit['returned'] + $value > $this->limit['most'];
    }

    public static function text(int $milli, Item $item): string
    {
        return trim(Display::quantity(Num::format($milli, Num::QTY)).' '.$item->unitSymbol());
    }

    /** @param Collection<int, VoucherLine> $lines of purchases that are still in time @return array{bought: int, returned: int, most: int}|null */
    private static function limit(?PublisherTerm $terms, Collection $lines): ?array
    {
        if ($terms?->most_percent_bp === null) {
            return null;
        }

        $bought = (int) $lines->sum(fn (VoucherLine $l) => $l->netPaisa());
        $returned = $lines->isEmpty() ? 0 : (int) DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->whereIn('l.ref_line_id', $lines->pluck('id')->all())->where('v.voucher_type', 'purchase_return')->where('v.status', Voucher::POSTED)->sum('l.amount_paisa');

        return ['bought' => $bought, 'returned' => $returned, 'most' => intdiv($bought * $terms->most_percent_bp, 10000)];
    }
}
