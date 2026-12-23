<?php

namespace App\Modules\PressStock\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressJobs\Support\Jobs;
use App\Modules\PressRates\Models\PressPaper;
use App\Modules\PressStock\Models\PressGood;
use App\Modules\PressStock\Models\PressUse;
use App\Modules\Stock\Support\Num;
use App\Support\Access\Access;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M46.04 What there is of paper and ink, what the open jobs still need
 * (sheets of the estimate behind a job, less what was used on it) and what
 * is short. Quantities are thousandths of the base unit. Reads only. Added
 * by hand (batch 29).
 */
final class PaperStock
{
    /** May this member see what goods are worth? */
    public static function seesValue(): bool
    {
        return Access::allows('core.ledger.ledger.view') || JobCost::sees();
    }

    /**
     * The goods of the press: papers that have an item, then ink, plates and the rest.
     *
     * @return list<array{item: Item, kind: string, now: int, value: int, need: int, short: int, low: bool}>
     */
    public static function rows(Business $business): array
    {
        $need = self::needs($business)['items'];
        $rows = [];

        foreach (self::goods($business) as $id => [$item, $kind]) {
            $now = $item->stockCost ? Num::parse((string) $item->stockCost->qty_on_hand, Num::QTY) : 0;
            $wants = $need[$id] ?? 0;

            // A paper nobody uses any more and that is finished is only in the way.
            if ($item->isArchived() && $now === 0 && $wants === 0) {
                continue;
            }

            $rows[] = ['item' => $item, 'kind' => $kind, 'now' => $now, 'value' => (int) ($item->stockCost->value_paisa ?? 0), 'need' => $wants, 'short' => max(0, $wants - $now), 'low' => $item->low_stock_qty !== null && $now <= Num::parse((string) $item->low_stock_qty, Num::QTY)];
        }

        return $rows;
    }

    /** @return array<string, array{0: Item, 1: string}> item id => item, kind (paper, ink, plate, chemical, other) */
    public static function goods(Business $business): array
    {
        $papers = PressPaper::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereNotNull('item_id')->pluck('item_id')->map(fn ($id) => (string) $id)->all();
        $kinds = PressGood::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->pluck('kind', 'item_id')->all();
        $kinds = array_fill_keys($papers, 'paper') + $kinds;
        $order = array_flip(['paper', ...PressGood::KINDS]);

        return Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey(array_keys($kinds))->where('track_stock', true)->where('item_type', '<>', 'service')->with(['baseUnit', 'packUnit', 'stockCost'])->orderBy('name')->get()
            ->sortBy(fn (Item $i) => $order[$kinds[(string) $i->getKey()]])->mapWithKeys(fn (Item $i) => [(string) $i->getKey() => [$i, $kinds[(string) $i->getKey()]]])->all();
    }

    /** Papers in use that have no item yet, so nothing can be counted of them. @return Collection<int, PressPaper> */
    public static function withoutItem(Business $business): Collection
    {
        return PressPaper::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('active', true)->whereNull('item_id')->orderBy('sort')->orderBy('name')->get();
    }

    /**
     * What the jobs that are still to be made need.
     *
     * @return array{items: array<string, int>, papers: array<string, int>} by item; by paper for papers without an item
     */
    public static function needs(Business $business): array
    {
        $jobs = Jobs::query($business)->whereIn('state', PressJob::TO_DO)->whereNotNull('estimate_id')->with('estimate')->get();
        $plans = self::plans($business, $jobs);
        $used = self::used($jobs->map(fn (PressJob $j) => (string) $j->getKey())->all());
        $out = ['items' => [], 'papers' => []];

        foreach ($plans as $job => $rows) {
            foreach (self::byItem($rows) as $item => $milli) {
                $out['items'][$item] = ($out['items'][$item] ?? 0) + max(0, $milli - ($used[$job][$item]['qty'] ?? 0));
            }

            foreach ($rows as $row) {
                if ($row['item_id'] === null && ! $row['own'] && $row['sheets'] !== null) {
                    $out['papers'][$row['paper_id']] = ($out['papers'][$row['paper_id']] ?? 0) + $row['sheets'];
                }
            }
        }

        return $out;
    }

    /**
     * Whole sheets of each part, as the estimate behind the job reckoned them.
     *
     * @param  iterable<PressJob>  $jobs
     * @return array<string, list<array{paper_id: string, item_id: ?string, name: string, sheets: ?int, own: bool}>> by job id; [] without an estimate
     */
    public static function plans(Business $business, iterable $jobs): array
    {
        // Only an item that is counted can stand for sheets, not one kept by the kilo.
        $items = DB::table('press_papers as p')->join('items as i', 'i.id', '=', 'p.item_id')->join('units as n', 'n.id', '=', 'i.base_unit_id')->where('p.business_id', $business->getKey())->where('n.dimension', 'count')->pluck('p.item_id', 'p.id')->all();
        $out = [];

        foreach ($jobs as $job) {
            $option = JobCost::option($job);
            $rows = [];

            foreach ($option === null ? [] : (array) ($job->estimate->result['parts'] ?? []) as $key => $part) {
                $id = (string) $part['paper_id'];
                $full = $option['sheets'][$key]['full'] ?? null;
                $rows[] = ['paper_id' => $id, 'item_id' => isset($items[$id]) ? (string) $items[$id] : null, 'name' => (string) ($job->estimate->rates['papers'][$id]['name'] ?? ''), 'sheets' => $full === null ? null : (int) $full, 'own' => (bool) ($part['own_paper'] ?? false)];
            }

            $out[(string) $job->getKey()] = $rows;
        }

        return $out;
    }

    /** Two parts on the same paper are one heap of paper. @param list<array<string, mixed>> $plan @return array<string, int> item id => thousandths */
    public static function byItem(array $plan): array
    {
        $out = [];

        foreach ($plan as $row) {
            if ($row['item_id'] !== null && ! $row['own'] && $row['sheets'] !== null) {
                $out[$row['item_id']] = ($out[$row['item_id']] ?? 0) + $row['sheets'] * 1000;
            }
        }

        return $out;
    }

    /** @param list<string> $jobIds @return array<string, array<string, array{qty: int, spoilt: int, cost: int}>> job id => item id => what stands */
    public static function used(array $jobIds): array
    {
        $out = [];

        foreach ($jobIds === [] ? [] : DB::table('press_use_lines as l')->join('press_uses as u', 'u.id', '=', 'l.use_id')->whereIn('u.job_id', $jobIds)->where('u.state', PressUse::DONE)->groupBy('u.job_id', 'l.item_id')->selectRaw('u.job_id, l.item_id, sum(l.qty_base) as qty, sum(l.spoilt_base) as spoilt, sum(l.cost_paisa) as cost')->get() as $r) {
            $out[$r->job_id][$r->item_id] = ['qty' => Num::parse((string) $r->qty, Num::QTY), 'spoilt' => Num::parse((string) $r->spoilt, Num::QTY), 'cost' => (int) $r->cost];
        }

        return $out;
    }

    /**
     * Beside each other for the page of a job: reckoned, used, spoilt.
     *
     * @return list<array{name: string, item: ?Item, plan: ?int, used: int, spoilt: int, own: bool}>
     */
    public static function beside(Business $business, PressJob $job): array
    {
        $job->loadMissing('estimate');
        $plan = self::plans($business, [$job])[(string) $job->getKey()];
        $used = self::used([(string) $job->getKey()])[(string) $job->getKey()] ?? [];
        $byItem = self::byItem($plan);
        $items = Item::query()->withoutGlobalScope('business')->whereKey(array_unique([...array_keys($byItem), ...array_keys($used)]))->with(['baseUnit', 'packUnit'])->orderBy('name')->get()->keyBy(fn (Item $i) => (string) $i->getKey());
        $rows = [];

        foreach (array_unique([...array_keys($byItem), ...array_keys($used)]) as $id) {
            isset($items[$id]) && $rows[] = ['name' => (string) $items[$id]->name, 'item' => $items[$id], 'plan' => $byItem[$id] ?? null, 'used' => $used[$id]['qty'] ?? 0, 'spoilt' => $used[$id]['spoilt'] ?? 0, 'own' => false];
        }

        foreach ($plan as $row) {
            if ($row['own'] || $row['item_id'] === null) {
                $rows[] = ['name' => $row['name'], 'item' => null, 'plan' => $row['sheets'] === null ? null : $row['sheets'] * 1000, 'used' => 0, 'spoilt' => 0, 'own' => $row['own']];
            }
        }

        return $rows;
    }
}
