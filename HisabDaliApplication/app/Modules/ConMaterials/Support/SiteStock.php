<?php

namespace App\Modules\ConMaterials\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\ConMaterials\Models\ConMaterialLine;
use App\Modules\ConMaterials\Models\ConMaterialPaper;
use App\Modules\ConMaterials\Support\Types\ConMaterialType;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Models\StockMovement;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockView;
use App\Support\Access\Access;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M45.04 What came to the sites, went back, was used and is there: read from
 * the movements of the site's store, whatever page wrote them. Reads only.
 * Quantities in thousandths of the base unit, sums in paisa. Added by hand
 * (batch 28).
 */
final class SiteStock
{
    /** What goods are worth is for who may read the books (as with inputs of a field). */
    public static function seesValue(): bool
    {
        return Access::allows('core.ledger.ledger.view') || Access::allows('service.contractor.profit.view');
    }

    /**
     * Each item of each site: came - back - used - missing = now.
     *
     * @param  iterable<ConProject>  $projects
     * @return array<string, list<array{item: Item, came: int, back: int, used: int, missing: int, now: int, value: int}>> project id => rows by name of the item
     */
    public static function of(Business $business, iterable $projects): array
    {
        $projects = collect($projects);
        $out = $projects->mapWithKeys(fn (ConProject $p) => [(string) $p->getKey() => []])->all();
        $stores = $projects->filter(fn (ConProject $p) => $p->store_id !== null)->mapWithKeys(fn (ConProject $p) => [(string) $p->store_id => (string) $p->getKey()])->all();

        if ($stores === []) {
            return $out;
        }

        $rows = DB::table('stock_movements as m')->leftJoin('stock_movements as o', 'o.id', '=', 'm.reverses_movement_id')->where('m.business_id', $business->getKey())->whereIn('m.stock_location_id', array_keys($stores))->groupBy('m.stock_location_id', 'm.item_id')
            ->selectRaw("m.stock_location_id as store, m.item_id, sum(m.qty_base) as now, sum(case when coalesce(o.movement_type, m.movement_type) in ('transfer_in', 'purchase_in', 'opening', 'sale_return_in', 'harvest_in') then m.qty_base else 0 end) as came,
                -sum(case when coalesce(o.movement_type, m.movement_type) in ('transfer_out', 'purchase_return_out') then m.qty_base else 0 end) as back, -sum(case when coalesce(o.movement_type, m.movement_type) = 'consume_out' then m.qty_base else 0 end) as gone")->get();
        $lost = DB::table('con_material_lines as l')->join('con_material_papers as p', 'p.id', '=', 'l.paper_id')->where('p.business_id', $business->getKey())->whereIn('p.from_store_id', array_keys($stores))->where('p.state', ConMaterialPaper::DONE)->where('l.part', ConMaterialLine::LOSS)
            ->groupBy('p.from_store_id', 'l.item_id')->selectRaw('p.from_store_id as store, l.item_id, sum(l.qty_base) as qty')->get()->mapWithKeys(fn (object $r) => [$r->store.'|'.$r->item_id => self::milli($r->qty)]);
        $ids = $rows->pluck('item_id')->unique()->all();
        $items = Item::query()->withoutGlobalScope('business')->whereKey($ids)->with(['baseUnit', 'packUnit'])->get()->keyBy(fn (Item $i) => (string) $i->getKey());
        $costs = DB::table('item_costs')->whereIn('item_id', $ids)->get()->keyBy('item_id');

        foreach ($rows->sortBy(fn (object $r) => $items[$r->item_id]->name ?? '', SORT_NATURAL) as $r) {
            if (! isset($items[$r->item_id])) {
                continue;
            }

            [$came, $back, $now] = [self::milli($r->came), self::milli($r->back), self::milli($r->now)];
            $used = self::milli($r->gone) - ($lost[$r->store.'|'.$r->item_id] ?? 0);

            // A paper crossed out leaves nothing to show.
            if ($came !== 0 || $back !== 0 || $used !== 0 || $now !== 0) {
                $out[$stores[$r->store]][] = ['item' => $items[$r->item_id], 'came' => $came, 'back' => $back, 'used' => $used, 'missing' => $came - $back - $used - $now, 'now' => $now, 'value' => StockView::shareOf($costs[$r->item_id] ?? null, $now)];
            }
        }

        return $out;
    }

    /**
     * @param  iterable<ConProject>  $projects
     * @return array<string, array{sent: int, used: int, on_site: int, lost: int}> project id => paisa
     */
    public static function figures(string $businessId, iterable $projects): array
    {
        $projects = collect($projects);
        $out = $projects->mapWithKeys(fn (ConProject $p) => [(string) $p->getKey() => ['sent' => 0, 'used' => 0, 'on_site' => 0, 'lost' => 0]])->all();

        if ($out === []) {
            return [];
        }

        $stores = $projects->filter(fn (ConProject $p) => $p->store_id !== null)->mapWithKeys(fn (ConProject $p) => [(string) $p->store_id => (string) $p->getKey()])->all();

        if ($stores !== []) {
            $sent = DB::table('stock_movements as m')->leftJoin('stock_movements as o', 'o.id', '=', 'm.reverses_movement_id')->where('m.business_id', $businessId)->whereIn('m.stock_location_id', array_keys($stores))
                ->whereNotIn(DB::raw('coalesce(o.movement_type, m.movement_type)'), ['consume_out', 'adjust_in', 'adjust_out', 'damage_out'])->groupBy('m.stock_location_id')->selectRaw('m.stock_location_id as store, sum(m.total_cost_paisa) as paisa')->pluck('paisa', 'store');
            $held = StockView::storeValues(Business::query()->findOrFail($businessId), array_keys($stores));

            foreach ($stores as $store => $id) {
                $out[$id]['sent'] = (int) ($sent[$store] ?? 0);
                $out[$id]['on_site'] = (int) ($held[$store] ?? 0);
            }
        }

        $operations = $projects->mapWithKeys(fn (ConProject $p) => [(string) $p->operation_id => (string) $p->getKey()])->all();
        $books = DB::table('ledger_lines as ll')->join('accounts as a', 'a.id', '=', 'll.account_id')->join('ledger_entries as e', 'e.id', '=', 'll.entry_id')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('ll.business_id', $businessId)->whereIn('ll.operation_id', array_keys($operations))->where('v.voucher_type', 'con_material')->whereIn('a.code', [ConMaterialType::COST, ConMaterialType::LOSS])
            ->groupBy('ll.operation_id', 'a.code')->selectRaw('ll.operation_id, a.code, sum(ll.debit) - sum(ll.credit) as net')->get();

        foreach ($books as $row) {
            $out[$operations[$row->operation_id]][$row->code === ConMaterialType::LOSS ? 'lost' : 'used'] = (int) $row->net;
        }

        return $out;
    }

    /** Sites on the first page: those that take entries, and those that are over but still hold goods. With client and store. @return Collection<int, ConProject> */
    public static function sites(Business $business): Collection
    {
        return Projects::seen($business)->with(['party', 'operation'])->where(fn ($q) => $q->whereIn('con_projects.state', ConProject::OPEN)->orWhereExists(fn ($s) => $s->selectRaw('1')->from('stock_balances')->whereColumn('stock_balances.stock_location_id', 'con_projects.store_id')->where('qty_base', '!=', 0)))
            ->orderByRaw("case con_projects.state when 'active' then 0 when 'paused' then 1 when 'planned' then 2 else 3 end")->orderByDesc('con_projects.starts_on')->orderBy('con_projects.name')->get();
    }

    /** The register of one item on one site, newest first. @return LengthAwarePaginator<int, StockMovement> */
    public static function register(ConProject $project, Item $item, int $each): LengthAwarePaginator
    {
        return StockMovement::query()->withoutGlobalScope('business')->where('stock_movements.business_id', $project->business_id)->where('stock_movements.stock_location_id', $project->store_id)->where('stock_movements.item_id', $item->getKey())
            ->leftJoin('stock_movements as o', 'o.id', '=', 'stock_movements.reverses_movement_id')->select('stock_movements.*', DB::raw('coalesce(o.movement_type, stock_movements.movement_type) as really'))
            ->orderByDesc('stock_movements.created_at')->orderByDesc('stock_movements.id')->paginate($each)->withQueryString();
    }

    /** Papers of these movements: "source_type|source_id" => paper. @param iterable<StockMovement> $movements @return array<string, ConMaterialPaper> */
    public static function papersOf(iterable $movements): array
    {
        $movements = collect($movements);
        $own = (new ConMaterialPaper)->getMorphClass();
        $voucher = (new Voucher)->getMorphClass();
        $with = ['project:id,name,business_id', 'toProject:id,name,business_id', 'fromStore', 'toStore'];
        $out = [];

        foreach (ConMaterialPaper::query()->withoutGlobalScope('business')->whereKey($movements->where('source_type', $own)->pluck('source_id')->unique()->all())->with($with)->get() as $paper) {
            $out[$own.'|'.$paper->getKey()] = $paper;
        }
        foreach (ConMaterialPaper::query()->withoutGlobalScope('business')->whereIn('voucher_id', $movements->where('source_type', $voucher)->pluck('source_id')->unique()->all())->with($with)->get() as $paper) {
            $out[$voucher.'|'.$paper->voucher_id] = $paper;
        }

        return $out;
    }

    private static function milli(mixed $value): int
    {
        return Num::parse((string) ($value ?? '0'), Num::QTY);
    }
}
