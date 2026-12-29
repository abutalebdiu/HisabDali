<?php

namespace App\Modules\FurnitureMakes\Support;

use App\Models\Business;
use App\Modules\FurnitureGoods\Models\FurnitureGood;
use App\Modules\FurnitureMakes\Models\FurnitureMake;
use App\Modules\Items\Models\Item;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Stock\Support\Num;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M71.02 Figures of the workshop, read from the lines of the vouchers and from
 * the movements of the stock; nothing is stored. Quantities are thousandths of
 * the item's own unit (cubic feet for wood), sums are paisa. Added by hand
 * (batch 42).
 */
final class MakeFigures
{
    /** Kinds of movement of wood in the report, in the order of the page. */
    public const MOVES = ['bought', 'other_in', 'sawn_in', 'sawn_out', 'show', 'order', 'other_out'];

    /**
     * Lines of these entries: make_id, item_id, name, side (out, in), left
     * (bool), qty, paisa, kind of the good and symbols of the unit.
     *
     * @param  list<string>  $makeIds
     * @return Collection<int, \stdClass>
     */
    public static function lines(array $makeIds): Collection
    {
        return $makeIds === [] ? collect() : DB::table('furniture_makes as m')->join('voucher_lines as l', 'l.voucher_id', '=', 'm.voucher_id')->join('items as i', 'i.id', '=', 'l.item_id')->leftJoin('units as u', 'u.id', '=', 'i.base_unit_id')->leftJoin('furniture_goods as g', 'g.item_id', '=', 'l.item_id')
            ->whereIn('m.id', $makeIds)->selectRaw("m.id as make_id, l.item_id, i.name, coalesce(l.meta->>'side', 'out') as side, coalesce(l.meta->>'left', '') = 'true' as is_left, l.qty_base as qty, l.amount_paisa as paisa, g.kind, u.symbol_bn, u.symbol_en")->orderBy('m.id')->orderBy('l.id')->get();
    }

    public static function unit(object $line): string
    {
        return (string) (app()->getLocale() === 'en' ? $line->symbol_en : $line->symbol_bn);
    }

    /**
     * Entries with what went in and came out.
     *
     * @param  iterable<FurnitureMake>  $makes
     * @return array<string, array{out: list<\stdClass>, in: list<\stdClass>, left: list<\stdClass>, paisa: int, wood_out: int, wood_in: int, percent: ?string}> by id; percent: planks out of the cubic feet that went in, one decimal
     */
    public static function of(iterable $makes): array
    {
        $makes = collect($makes);
        $lines = self::lines($makes->map(fn (FurnitureMake $m) => (string) $m->getKey())->values()->all())->groupBy('make_id');
        $out = [];

        foreach ($makes as $m) {
            $mine = $lines[(string) $m->getKey()] ?? collect();
            $sum = fn (Collection $rows) => (int) $rows->sum(fn ($l) => Num::parse((string) $l->qty, Num::QTY));
            [$went, $came] = [$mine->where('side', 'out')->values(), $mine->where('side', 'in')->where('is_left', false)->values()];
            [$woodOut, $woodIn] = [$sum($went->whereIn('kind', FurnitureGood::TIMBER)), $sum($came->whereIn('kind', FurnitureGood::TIMBER))];
            $out[(string) $m->getKey()] = [
                'out' => $went->all(), 'in' => $came->all(), 'left' => $mine->where('side', 'in')->where('is_left', true)->values()->all(), 'paisa' => (int) $went->sum('paisa'), 'wood_out' => $woodOut, 'wood_in' => $woodIn,
                'percent' => $m->kind === FurnitureMake::SAW && $woodOut > 0 ? Num::format(Num::mulDiv($woodIn, 1000, $woodOut), 1) : null,
            ];
        }

        return $out;
    }

    /**
     * Some days: wood by species with what came and went (cubic feet, out of
     * the movements of the stock), furniture that was made for the showroom,
     * goods used on orders and what all of it was worth.
     *
     * @return array{wood: list<array{species: string, kind: string, before: int, after: int, bought: int, other_in: int, sawn_in: int, sawn_out: int, show: int, order: int, other_out: int}>, percent: ?string, made: list<array{item: Item, qty: int, paisa: int}>, orders: list<array{operation_id: string, code: string, paisa: int}>, goods: list<array{item: Item, show: int, order: int, paisa: int}>, sums: array{saw: int, show: int, use: int}, counts: array<string, int>}
     */
    public static function report(Business $b, ReportPeriod $p): array
    {
        $days = [$p->from->toDateString(), $p->to->toDateString()];
        $makes = FurnitureMake::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('state', FurnitureMake::DONE)->whereBetween('day', $days)->with('operation')->get()->keyBy(fn (FurnitureMake $m) => (string) $m->getKey());
        $lines = self::lines(array_map(strval(...), $makes->modelKeys()));
        $items = Item::query()->withoutGlobalScope('business')->whereIn('id', $lines->pluck('item_id')->unique()->all())->with(['baseUnit', 'packUnit'])->get()->keyBy(fn (Item $i) => (string) $i->getKey());
        $made = $goods = $orders = [];
        $sums = array_fill_keys(FurnitureMake::KINDS, 0);

        foreach ($lines as $l) {
            [$make, $id, $qty, $paisa] = [$makes[$l->make_id], (string) $l->item_id, Num::parse((string) $l->qty, Num::QTY), (int) $l->paisa];

            if ($l->side === 'in') {
                if ($make->kind === FurnitureMake::SHOW) {
                    $made[$id] ??= ['item' => $items[$id], 'qty' => 0, 'paisa' => 0];
                    $made[$id]['qty'] += $qty;
                    $made[$id]['paisa'] += $paisa;
                }

                continue;
            }

            $sums[$make->kind] += $paisa;

            if ($make->kind !== FurnitureMake::SAW) {
                $goods[$id] ??= ['item' => $items[$id], 'show' => 0, 'order' => 0, 'paisa' => 0];
                $goods[$id][$make->kind === FurnitureMake::SHOW ? 'show' : 'order'] += $qty;
                $goods[$id]['paisa'] += $paisa;
            }
            if ($make->kind === FurnitureMake::USE) {
                $op = (string) $make->operation_id;
                $orders[$op] ??= ['operation_id' => $op, 'code' => (string) $make->operation?->code, 'paisa' => 0];
                $orders[$op]['paisa'] += $paisa;
            }
        }

        $byName = fn (array $rows) => collect($rows)->sortBy(fn (array $r) => mb_strtolower((string) $r['item']->name))->values()->all();
        $wood = self::wood($b, $days[0], $days[1]);
        [$went, $came] = [-array_sum(array_column($wood, 'sawn_out')), array_sum(array_column($wood, 'sawn_in'))];

        return ['wood' => $wood, 'percent' => $went > 0 ? Num::format(Num::mulDiv($came, 1000, $went), 1) : null, 'made' => $byName($made), 'orders' => collect($orders)->sortBy('code')->values()->all(), 'goods' => $byName($goods), 'sums' => $sums, 'counts' => array_replace(array_fill_keys(FurnitureMake::KINDS, 0), $makes->countBy('kind')->all())];
    }

    /**
     * Wood by species and kind: before, what came and went, after. A movement
     * that was taken back counts at the day it was taken back, against the
     * same column, so before + all columns = after = what the stock says.
     *
     * @return list<array<string, mixed>>
     */
    private static function wood(Business $b, string $from, string $to): array
    {
        $rows = DB::table('stock_movements as m')->join('furniture_goods as g', 'g.item_id', '=', 'm.item_id')->leftJoin('stock_movements as x', 'x.id', '=', 'm.reverses_movement_id')
            ->leftJoin('furniture_makes as k', fn ($j) => $j->whereRaw('k.voucher_id::text = coalesce(x.source_id, m.source_id)'))
            ->where('m.business_id', $b->getKey())->whereIn('g.kind', FurnitureGood::TIMBER)->where('m.occurred_on', '<=', $to)->whereNotIn('m.movement_type', ['transfer_in', 'transfer_out'])
            ->groupBy('g.kind', DB::raw('1'), DB::raw('3'), DB::raw('4'))
            ->selectRaw("coalesce(g.species, '') as species, g.kind as good_kind, m.occurred_on < ?::date as earlier, case when k.kind = 'saw' then case when coalesce(x.qty_base, m.qty_base) < 0 then 'sawn_out' else 'sawn_in' end when k.kind = 'show' then 'show' when k.kind = 'use' then 'order' when coalesce(x.movement_type, m.movement_type) = 'purchase_in' then 'bought' when coalesce(x.qty_base, m.qty_base) < 0 then 'other_out' else 'other_in' end as what, sum(m.qty_base) as qty", [$from])->get();
        $out = [];

        foreach ($rows as $r) {
            $key = $r->species.'|'.$r->good_kind;
            $out[$key] ??= ['species' => (string) $r->species, 'kind' => (string) $r->good_kind, 'before' => 0, 'after' => 0] + array_fill_keys(self::MOVES, 0);
            $qty = Num::parse((string) $r->qty, Num::QTY);
            $out[$key][$r->earlier ? 'before' : $r->what] += $qty;
            $out[$key]['after'] += $qty;
        }

        // Species with nothing at all in these days and nothing left are not worth a line.
        $out = array_filter($out, fn (array $r) => array_filter(array_diff_key($r, ['species' => 0, 'kind' => 0])) !== []);
        usort($out, fn (array $x, array $y) => [$x['species'] === '', $x['species'], $x['kind']] <=> [$y['species'] === '', $y['species'], $y['kind']]);

        return $out;
    }
}
