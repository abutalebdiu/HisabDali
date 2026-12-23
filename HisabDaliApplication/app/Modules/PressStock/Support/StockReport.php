<?php

namespace App\Modules\PressStock\Support;

use App\Models\Business;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Items\Models\Item;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressJobs\Support\Jobs;
use App\Modules\PressStock\Models\PressUse;
use App\Modules\Stock\Support\Num;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M46.04 Reports of paper and ink: by job (sheets reckoned and used, how
 * many were spoilt), by item and month, and what jobs cost against their
 * price and estimate. Cells are ready to show. Reads only. Added by hand
 * (batch 29).
 */
final class StockReport
{
    public const USED = 'service.press.paper';

    public const COSTS = 'service.press.job_costs';

    public const BY = ['job', 'item'];

    private const COST_SUMS = ['price', 'paper', 'outside', 'other', 'cost', 'left'];

    /** @return list<array<string, mixed>> */
    public static function columns(string $by): array
    {
        $c = fn (string $key) => ['key' => $key, 'label' => (string) __('press_stock.columns.'.$key), 'align' => in_array($key, ['job', 'item', 'month'], true) ? 'left' : 'right'] + ($key === 'value' ? ['money' => true] : []);

        return array_map($c, $by === 'job' ? ['job', 'reckoned', 'sheets', 'spoilt', 'percent', 'value'] : ['month', 'item', 'used', 'spoilt', 'percent', 'value']);
    }

    /**
     * Jobs that took something in these days, each with all it took: only so can it stand beside the estimate. Sheets are those of papers.
     *
     * @return array{rows: list<array<string, string>>, totals: ?array<string, string>, jobs: list<string>}
     */
    public static function byJob(Business $business, string $from, string $until): array
    {
        $ids = DB::table('press_uses')->where('business_id', $business->getKey())->where('state', PressUse::DONE)->whereBetween('day', [$from, $until])->distinct()->pluck('job_id')->map(fn ($id) => (string) $id)->all();
        $jobs = Jobs::query($business)->whereKey($ids)->with('estimate')->orderByDesc('serial')->get();
        $papers = array_filter(PaperStock::goods($business), fn (array $g) => $g[1] === 'paper');
        $plans = PaperStock::plans($business, $jobs);
        $used = PaperStock::used($ids);
        $rows = [];
        $sum = ['sheets' => 0, 'spoilt' => 0, 'value' => 0];

        foreach ($jobs as $job) {
            $mine = $used[(string) $job->getKey()] ?? [];
            $paper = array_intersect_key($mine, $papers);
            [$sheets, $spoilt, $value] = [array_sum(array_column($paper, 'qty')), array_sum(array_column($paper, 'spoilt')), array_sum(array_column($mine, 'cost'))];
            $plan = array_sum(PaperStock::byItem($plans[(string) $job->getKey()]));
            $rows[] = ['job' => $job->number().', '.$job->name, 'reckoned' => $plan === 0 ? '—' : Fmt::qty($plan), 'sheets' => Fmt::qty($sheets), 'spoilt' => Fmt::qty($spoilt), 'percent' => self::percent($spoilt, $sheets), 'value' => Fmt::money($value)];
            $sum = ['sheets' => $sum['sheets'] + $sheets, 'spoilt' => $sum['spoilt'] + $spoilt, 'value' => $sum['value'] + $value];
        }

        return ['rows' => $rows, 'jobs' => $jobs->map(fn (PressJob $j) => (string) $j->getKey())->all(), 'totals' => $rows === [] ? null : ['job' => (string) __('reports.total'), 'reckoned' => '', 'sheets' => Fmt::qty($sum['sheets']), 'spoilt' => Fmt::qty($sum['spoilt']), 'percent' => self::percent($sum['spoilt'], $sum['sheets']), 'value' => Fmt::money($sum['value'])]];
    }

    /** @return array{rows: list<array<string, string>>, totals: ?array<string, string>} the latest month first */
    public static function byItem(Business $business, string $from, string $until): array
    {
        $lines = DB::table('press_use_lines as l')->join('press_uses as u', 'u.id', '=', 'l.use_id')->where('u.business_id', $business->getKey())->where('u.state', PressUse::DONE)->whereBetween('u.day', [$from, $until])
            ->groupByRaw("to_char(u.day, 'YYYY-MM'), l.item_id")->selectRaw("to_char(u.day, 'YYYY-MM') as month, l.item_id, sum(l.qty_base) as qty, sum(l.spoilt_base) as spoilt, sum(l.cost_paisa) as cost")->get();
        $items = Item::query()->withoutGlobalScope('business')->whereKey($lines->pluck('item_id')->unique()->all())->with(['baseUnit', 'packUnit'])->get()->keyBy(fn (Item $i) => (string) $i->getKey());
        $rows = $lines->sortBy(fn (object $r) => [-(int) str_replace('-', '', $r->month), (string) $items[$r->item_id]->name])->map(function (object $r) use ($items) {
            [$item, $qty, $spoilt] = [$items[$r->item_id], Num::parse((string) $r->qty, Num::QTY), Num::parse((string) $r->spoilt, Num::QTY)];

            return ['month' => Fmt::month($r->month), 'item' => (string) $item->name, 'used' => PackQty::text($item, $qty), 'spoilt' => $spoilt === 0 ? '—' : PackQty::text($item, $spoilt), 'percent' => self::percent($spoilt, $qty), 'value' => Fmt::money((int) $r->cost)];
        })->values()->all();

        return ['rows' => $rows, 'totals' => $rows === [] ? null : ['month' => (string) __('reports.total'), 'item' => '', 'used' => '', 'spoilt' => '', 'percent' => '', 'value' => Fmt::money((int) $lines->sum('cost'))]];
    }

    /** @return list<array<string, mixed>> */
    public static function costColumns(): array
    {
        return [['key' => 'job', 'label' => (string) __('press_stock.columns.job')], ...array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('press_stock.columns.'.$k), 'money' => true, 'align' => 'right'], ['price', 'paper', 'outside', 'other', 'cost', 'left', 'reckoned_cost'])];
    }

    /**
     * Jobs that were taken in these days and were not cancelled; a cancelled one only when it cost something.
     *
     * @return array{rows: list<array<string, string>>, totals: ?array<string, string>, jobs: list<string>}
     */
    public static function costs(Business $business, string $from, string $until): array
    {
        $jobs = Jobs::query($business)->whereRaw("(press_jobs.created_at at time zone 'UTC' at time zone 'Asia/Dhaka')::date between ? and ?", [$from, $until])->with('estimate')->orderByDesc('serial')->get();
        $costs = JobCost::of($business, $jobs);
        $jobs = $jobs->filter(fn (PressJob $j) => $j->state !== PressJob::CANCELLED || $costs[(string) $j->getKey()]['cost'] !== 0)->values();
        $rows = [];
        $sum = array_fill_keys(self::COST_SUMS, 0);

        foreach ($jobs as $job) {
            $c = $costs[(string) $job->getKey()];

            // Nothing is earned with a job that was called off.
            if ($job->state === PressJob::CANCELLED) {
                $c = ['price' => 0, 'left' => -$c['cost']] + $c;
            }

            foreach (self::COST_SUMS as $k) {
                // A job without a price has nothing left to say.
                $sum[$k] += (int) $c[$k];
            }

            $rows[] = ['job' => $job->number().', '.$job->name.($job->state === PressJob::CANCELLED ? ' ('.$job->stateLabel().')' : ''), 'reckoned_cost' => Fmt::money($c['plan']['cost'] ?? null)] + array_map(Fmt::money(...), array_intersect_key($c, $sum));
        }

        return ['rows' => $rows, 'jobs' => $jobs->map(fn (PressJob $j) => (string) $j->getKey())->all(), 'totals' => $rows === [] ? null : ['job' => (string) __('reports.total'), 'reckoned_cost' => ''] + array_map(Fmt::money(...), $sum)];
    }

    private static function percent(int $part, int $of): string
    {
        return $of <= 0 || $part === 0 ? '—' : Display::digits(rtrim(rtrim(number_format($part * 100 / $of, 1, '.', ''), '0'), '.')).'%';
    }
}
