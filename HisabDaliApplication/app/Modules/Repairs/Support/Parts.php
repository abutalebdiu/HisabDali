<?php

namespace App\Modules\Repairs\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Repairs\Models\RepairPart;
use App\Modules\Repairs\Models\RepairTicket as T;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\StockSettings;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M63.03 Parts for a repair, and the only writer of repair_parts. A part of
 * the shop stays in the stock until the thing is handed back (then it is sold
 * with the bill); until then it is shown as "put on a repair" (held()), and
 * nobody puts more on than is left. A part in words is not out of the stock.
 * Added by hand (batch 38).
 */
final class Parts
{
    /** @param array<string, mixed> $data item_id or name; qty (text), rate_paisa (null = the list or later) @throws RepairException yes_first, moved, part, part_qty, part_left, many_parts, state */
    public static function add(T $ticket, array $data, string $userId): RepairPart
    {
        return DB::transaction(function () use ($ticket, $data, $userId) {
            $row = Tickets::lock($ticket);
            Tickets::open($row);
            $business = Business::query()->findOrFail($row->business_id);

            if ($row->failed()) {
                throw new RepairException('moved');
            }
            if (Steps::waitsYes($row, $business)) {
                throw new RepairException('yes_first', [], 'part');
            }
            if ($row->parts()->count() >= ($most = (int) RepairSettings::get('parts_max'))) {
                throw new RepairException('many_parts', ['n' => Display::number($most)], 'part');
            }

            $qty = Num::parse((string) ($data['qty'] ?? '1'), Num::QTY);
            $qty > 0 || throw new RepairException('part_qty', [], 'qty');
            $item = null;
            $name = Tickets::text($data['name'] ?? null, 120);

            if (filled($data['item_id'] ?? null)) {
                $item = (Str::isUuid($data['item_id']) ? self::choices($business)->find($data['item_id']) : null) ?? throw new RepairException('part', [], 'item_id');
                // Two people putting on the last one at once.
                DB::select('select pg_advisory_xact_lock(hashtext(?))', ['repair.parts:'.$business->getKey()]);
                $left = self::left($business, [(string) $item->getKey()])[(string) $item->getKey()];

                if ($qty > $left && ! StockSettings::allowsNegative($business)) {
                    throw new RepairException('part_left', ['name' => $item->name, 'left' => Display::quantity(Num::format(max(0, $left), 3)).' '.$item->unitSymbol()], 'qty');
                }

                $name = mb_substr((string) $item->name, 0, 120);
            }

            $name ?? throw new RepairException('part', [], 'name');
            $part = (new RepairPart)->forceFill(['ticket_id' => $row->getKey(), 'business_id' => $row->business_id, 'item_id' => $item?->getKey(), 'name' => $name, 'qty' => Num::format($qty, 3), 'rate_paisa' => isset($data['rate_paisa']) ? max(0, (int) $data['rate_paisa']) : null, 'created_by' => $userId]);
            $part->save();

            return $part;
        });
    }

    /** Written by mistake, or not used after all. @throws RepairException state */
    public static function drop(RepairPart $part): void
    {
        DB::transaction(function () use ($part) {
            Tickets::open(Tickets::lock($part->ticket));
            RepairPart::query()->withoutGlobalScope('business')->whereKey($part->getKey())->delete();
        });
    }

    /** Goods of the shop that lie on tickets which are not handed back yet. @param list<string>|null $itemIds @return array<string, int> item id => thousandths of the base unit */
    public static function held(Business $business, ?array $itemIds = null): array
    {
        return self::onTickets($business)->when($itemIds !== null, fn ($q) => $q->whereIn('p.item_id', $itemIds))->groupBy('p.item_id')->selectRaw('p.item_id, sum(p.qty) as qty')->pluck('qty', 'item_id')->map(fn ($q) => Num::parse((string) $q, Num::QTY))->all();
    }

    /** The same by item with the tickets, for a page. @return Collection<int, object{item_id: string, name: string, qty: string, tickets: string}> */
    public static function heldList(Business $business): Collection
    {
        return self::onTickets($business)->join('items as i', 'i.id', '=', 'p.item_id')->groupBy('p.item_id', 'i.name')->orderBy('i.name')->selectRaw("p.item_id, i.name, sum(p.qty) as qty, string_agg(distinct t.serial::text, ', ') as tickets")->get();
    }

    /** In the store a bill takes from, less what lies on tickets. @param list<string> $itemIds @return array<string, int> item id => thousandths */
    public static function left(Business $business, array $itemIds): array
    {
        $held = self::held($business, $itemIds);
        $store = SalesForms::defaultStore($business);
        $here = DB::table('stock_balances')->where('stock_location_id', $store)->whereIn('item_id', $itemIds)->pluck('qty_base', 'item_id');

        return collect($itemIds)->mapWithKeys(fn (string $id) => [$id => Num::parse((string) ($here[$id] ?? '0'), Num::QTY) - ($held[$id] ?? 0)])->all();
    }

    /** Goods that can be put on a repair. */
    public static function choices(Business $business): \Illuminate\Database\Eloquent\Builder
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Item::ACTIVE)->where('item_type', '!=', 'service')->where('track_stock', true)->with('baseUnit');
    }

    /** For the list of the form: what is there, "name · how many are left", with the price for who may see it. @return array<string, string> */
    public static function options(Business $business, bool $price): array
    {
        $items = self::choices($business)->orderBy('name')->get();
        $left = self::left($business, $items->modelKeys());

        return $items->filter(fn (Item $i) => $left[(string) $i->getKey()] > 0)->mapWithKeys(fn (Item $i) => [(string) $i->getKey() => $i->name.' · '.Display::quantity(Num::format($left[(string) $i->getKey()], 3)).' '.$i->unitSymbol().($price && $i->sell_price !== null ? ' · '.Display::money($i->sell_price) : '')])->all();
    }

    private static function onTickets(Business $business): \Illuminate\Database\Query\Builder
    {
        return DB::table('repair_parts as p')->join('repair_tickets as t', 't.id', '=', 'p.ticket_id')->where('p.business_id', $business->getKey())->whereNotNull('p.item_id')->whereIn('t.state', T::OPEN)->where(fn ($q) => $q->whereNull('t.outcome')->orWhere('t.outcome', '!=', T::FAILED));
    }
}
