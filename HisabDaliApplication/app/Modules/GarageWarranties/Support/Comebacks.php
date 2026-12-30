<?php

namespace App\Modules\GarageWarranties\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\CarePlans\Support\CareWords;
use App\Modules\GarageBills\Models\GarageBill;
use App\Modules\GarageBills\Models\GarageBillLine;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Models\GarageJobLine;
use App\Modules\GarageJobs\Support\Jobs;
use App\Modules\GarageWarranties\Models\GarageFreeLine;
use App\Modules\GarageWarranties\Models\GarageWarranty;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M84.05 Work that came back. The only writer of garage_free_lines: after
 * looking, a person ticks which lines of the job are done under warranty,
 * and under which one; the software only shows what still runs. The bill then
 * starts these lines at 0 (GarageBills asks freeIds()). report(): what came
 * back, by work and by mechanic, with what its parts cost the garage. Added
 * by hand (batch 47).
 */
final class Comebacks
{
    /** Lines of this job that are done under warranty. When a person said on the job card that it is under warranty but ticked no line yet: its labour. @return list<string> ids of job lines */
    public static function freeIds(GarageJob $job): array
    {
        $rows = self::rows($job);

        return ($rows->isEmpty() && $job->free ? self::lines($job)->where('kind', GarageJobLine::LABOUR)->map(fn (GarageJobLine $l) => (string) $l->getKey()) : $rows->pluck('job_line_id')->map(strval(...)))->values()->all();
    }

    /** freeIds() of many jobs, with two queries. @param iterable<GarageJob> $jobs @return list<string> (batch 51) */
    public static function freeOfMany(iterable $jobs): array
    {
        $jobs = collect($jobs)->keyBy(fn (GarageJob $j) => (string) $j->getKey());
        $said = GarageFreeLine::query()->withoutGlobalScope('business')->whereIn('job_id', $jobs->keys()->all())->whereHas('line', fn ($q) => $q->withoutGlobalScope('business')->where('state', GarageJobLine::STANDS))->get(['job_id', 'job_line_id']);
        $whole = $jobs->filter(fn (GarageJob $j) => (bool) $j->free)->keys()->diff($said->pluck('job_id')->map(strval(...)));
        $labour = $whole->isEmpty() ? collect() : GarageJobLine::query()->withoutGlobalScope('business')->whereIn('job_id', $whole->all())->where('state', GarageJobLine::STANDS)->where('kind', GarageJobLine::LABOUR)->pluck('id');

        return $said->pluck('job_line_id')->merge($labour)->map(strval(...))->values()->all();
    }

    /** @return Collection<int, GarageFreeLine> of lines that still stand */
    public static function rows(GarageJob $job): Collection
    {
        return GarageFreeLine::query()->withoutGlobalScope('business')->where('job_id', $job->getKey())->whereHas('line', fn ($q) => $q->withoutGlobalScope('business')->where('state', GarageJobLine::STANDS))->with('warranty.job')->get()->toBase();
    }

    /** May it be ticked now: the job is open and not billed. */
    public static function canChange(GarageJob $job): bool
    {
        return $job->isOpen() && ! $job->refused() && ! GarageBill::query()->withoutGlobalScope('business')->where('job_id', $job->getKey())->where('state', GarageBill::OPEN)->exists();
    }

    /** Lines that can be free. @return Collection<int, GarageJobLine> */
    public static function lines(GarageJob $job): Collection
    {
        return GarageJobLine::query()->withoutGlobalScope('business')->where('job_id', $job->getKey())->where('state', GarageJobLine::STANDS)->where('kind', '!=', GarageJobLine::OWN)->orderBy('position')->orderBy('id')->get()->toBase();
    }

    /**
     * These lines are done under warranty, and no others of this job.
     *
     * @param  list<mixed>  $lineIds
     *
     * @throws WarrantyException billed, line, warranty
     */
    public static function set(GarageJob $job, array $lineIds, ?string $warrantyId, string $userId): int
    {
        return DB::transaction(function () use ($job, $lineIds, $warrantyId, $userId) {
            $row = GarageJob::query()->withoutGlobalScope('business')->whereKey($job->getKey())->lockForUpdate()->firstOrFail();
            self::canChange($row) || throw new WarrantyException('billed');
            $ids = array_values(array_unique(array_filter($lineIds, fn ($id) => is_string($id) && Str::isUuid($id))));
            $lines = self::lines($row)->keyBy(fn (GarageJobLine $l) => (string) $l->getKey());
            array_diff($ids, $lines->keys()->all()) === [] || throw new WarrantyException('line', 'lines');
            $warranty = $warrantyId === null || $ids === [] ? null : (Str::isUuid($warrantyId) ? Cover::query($row->business_id)->where('vehicle_id', $row->vehicle_id)->where('job_id', '!=', $row->getKey())->where('state', GarageWarranty::STANDS)->find($warrantyId) : null) ?? throw new WarrantyException('warranty', 'warranty_id');
            $before = GarageFreeLine::query()->withoutGlobalScope('business')->where('job_id', $row->getKey())->get();
            $same = $before->pluck('job_line_id')->map(strval(...))->sort()->values()->all() === collect($ids)->sort()->values()->all() && $before->every(fn (GarageFreeLine $f) => (string) $f->warranty_id === (string) $warranty?->getKey());

            if ($same) {
                return count($ids);
            }

            GarageFreeLine::query()->withoutGlobalScope('business')->where('job_id', $row->getKey())->delete();

            foreach ($ids as $id) {
                (new GarageFreeLine)->forceFill(['business_id' => $row->business_id, 'job_id' => $row->getKey(), 'job_line_id' => $id, 'warranty_id' => $warranty?->getKey(), 'created_by' => $userId])->save();
            }

            // The word on the job card goes with it.
            $row->parent_id !== null && $row->free !== ($ids !== []) && Jobs::warranty($job, $ids !== [], $userId);
            Audit::record('service.garage.warranty.free', $row, summary: (string) __('garage_warranties.audit.free', ['n' => Display::number(count($ids)), 'code' => $row->code()], 'bn'), business: (string) $row->business_id);

            return count($ids);
        });
    }

    /** The bill has the last word: a line it charges for was not under warranty after all, and one of a job said to be under warranty that it gives free is written down. In the transaction of the bill. */
    public static function atBill(GarageBill $bill, string $userId): void
    {
        $lines = GarageBillLine::query()->withoutGlobalScope('business')->where('bill_id', $bill->getKey())->whereNotNull('job_line_id')->get();
        $rows = GarageFreeLine::query()->withoutGlobalScope('business')->where('job_id', $bill->job_id)->get();

        if ($rows->isEmpty() && $bill->job->free) {
            foreach ($lines->where('free', true)->where('kind', GarageBillLine::LABOUR) as $line) {
                (new GarageFreeLine)->forceFill(['business_id' => $bill->business_id, 'job_id' => $bill->job_id, 'job_line_id' => $line->job_line_id, 'created_by' => $userId])->save();
            }

            return;
        }

        $paid = $lines->where('free', false)->pluck('job_line_id')->map(strval(...))->all();
        $rows->filter(fn (GarageFreeLine $f) => in_array((string) $f->job_line_id, $paid, true))->each->delete();
    }

    /**
     * What came back in these days (day the vehicle was taken in).
     *
     * @return array{rows: list<array{job: GarageJob, works: list<string>, earlier: ?GarageJob, mechanics: list<string>, cost: int}>, works: list<array{name: string, n: int, cost: int}>, mechanics: list<array{name: string, n: int}>, jobs: int, cost: int} cost in paisa: parts only
     */
    public static function report(Business $business, string $from, string $to): array
    {
        $at = fn (string $day) => CarbonImmutable::parse($day, 'Asia/Dhaka')->startOfDay()->utc();
        $free = GarageFreeLine::query()->withoutGlobalScope('business')->where('garage_free_lines.business_id', $business->getKey())
            ->whereHas('line', fn ($q) => $q->withoutGlobalScope('business')->where('state', GarageJobLine::STANDS))
            ->whereHas('job', fn ($q) => $q->withoutGlobalScope('business')->where('state', '!=', GarageJob::CANCELLED)->where('taken_at', '>=', $at($from))->where('taken_at', '<', $at($to)->addDay()))
            ->with(['job.vehicle', 'job.earlier', 'line', 'warranty.job'])->orderBy('id')->get();
        $costs = self::costs($free->map(fn (GarageFreeLine $f) => $f->line)->all());
        $who = self::mechanics($free);
        $rows = $works = $people = [];

        foreach ($free->groupBy('job_id') as $mine) {
            $job = $mine->first()->job;
            $names = $mine->flatMap(fn (GarageFreeLine $f) => $who[(string) $f->getKey()] ?? [])->unique()->values()->all();
            $cost = (int) $mine->sum(fn (GarageFreeLine $f) => $costs[(string) $f->job_line_id] ?? 0);
            $rows[] = ['job' => $job, 'works' => $mine->map(fn (GarageFreeLine $f) => (string) $f->line->name)->values()->all(), 'earlier' => $mine->first()->warranty?->job ?? $job->earlier, 'mechanics' => $names, 'cost' => $cost];

            foreach ($mine as $f) {
                $key = CareWords::key((string) $f->line->name);
                $works[$key] ??= ['name' => (string) $f->line->name, 'n' => 0, 'cost' => 0];
                $works[$key]['n']++;
                $works[$key]['cost'] += $costs[(string) $f->job_line_id] ?? 0;
            }
            foreach ($names as $name) {
                $people[$name] ??= ['name' => $name, 'n' => 0];
                $people[$name]['n']++;
            }
        }

        usort($rows, fn ($a, $b) => $b['job']->taken_at <=> $a['job']->taken_at ?: $b['job']->serial <=> $a['job']->serial);
        $most = fn (array $a, array $b) => $b['n'] <=> $a['n'] ?: strcmp($a['name'], $b['name']);
        usort($works, $most);
        $people = array_values($people);
        usort($people, $most);

        return ['rows' => $rows, 'works' => $works, 'mechanics' => $people, 'jobs' => count($rows), 'cost' => array_sum(array_column($rows, 'cost'))];
    }

    /**
     * What the parts of these lines cost the garage: bought elsewhere (what was paid), or out of the stock (the cost the stock gave them when the bill was made; before the bill nothing).
     *
     * @param  list<GarageJobLine>  $lines
     * @return array<string, int> job line id => paisa
     */
    public static function costs(array $lines): array
    {
        $ids = collect($lines)->map(fn (GarageJobLine $l) => (string) $l->getKey())->unique()->values()->all();

        if ($ids === []) {
            return [];
        }

        $out = DB::table('garage_outside_parts')->whereIn('job_line_id', $ids)->where('state', 'stands')->groupBy('job_line_id')->selectRaw('job_line_id, sum(cost_paisa) as paisa')->pluck('paisa', 'job_line_id')->map(fn ($v) => (int) $v)->all();
        // All part lines of the bills these lines are on: several of one kind share what left the stock.
        $papers = DB::table('garage_bill_lines as l')->join('garage_bills as b', 'b.id', '=', 'l.bill_id')->join('garage_job_lines as j', 'j.id', '=', 'l.job_line_id')->where('b.state', GarageBill::OPEN)->whereNotNull('b.voucher_id')->where('l.kind', 'part')
            ->whereIn('b.id', DB::table('garage_bill_lines')->whereIn('job_line_id', $ids)->select('bill_id'))->get(['b.voucher_id', 'l.job_line_id', 'j.item_id', 'l.qty']);
        $left = $papers->isEmpty() ? collect() : DB::table('stock_movements')->where('source_type', (new Voucher)->getMorphClass())->whereIn('source_id', $papers->pluck('voucher_id')->unique()->map(strval(...))->values()->all())->groupBy('source_id', 'item_id')->selectRaw("source_id || ':' || item_id as key, -sum(total_cost_paisa) as paisa")->pluck('paisa', 'key');

        foreach ($papers->groupBy(fn ($p) => $p->voucher_id.':'.$p->item_id) as $key => $same) {
            $all = $same->sum(fn ($p) => (float) $p->qty);

            foreach ($same as $p) {
                if ($all > 0 && in_array((string) $p->job_line_id, $ids, true)) {
                    $out[(string) $p->job_line_id] = ($out[(string) $p->job_line_id] ?? 0) + (int) round((int) ($left[$key] ?? 0) * (float) $p->qty / $all);
                }
            }
        }

        return $out;
    }

    /** Who did the work the first time: of the line under warranty, or of the whole job. @param Collection<int, GarageFreeLine> $free @return array<string, list<string>> free line id => names */
    private static function mechanics(Collection $free): array
    {
        $lines = $free->map(fn (GarageFreeLine $f) => $f->warranty?->job_line_id)->filter()->map(strval(...))->unique()->values()->all();
        $jobs = $free->map(fn (GarageFreeLine $f) => $f->warranty?->job_id ?? $f->job->parent_id)->filter()->map(strval(...))->unique()->values()->all();

        if ($jobs === []) {
            return [];
        }

        $did = DB::table('garage_line_mechanics as d')->join('garage_mechanics as m', 'm.id', '=', 'd.mechanic_id')->join('garage_job_lines as l', 'l.id', '=', 'd.job_line_id')->where('l.state', GarageJobLine::STANDS)->whereIn('d.job_id', $jobs)->orderBy('m.name')->get(['d.job_id', 'd.job_line_id', 'm.name']);
        $usual = DB::table('garage_job_mechanics as d')->join('garage_mechanics as m', 'm.id', '=', 'd.mechanic_id')->whereIn('d.job_id', $jobs)->pluck('m.name', 'd.job_id');

        return $free->mapWithKeys(function (GarageFreeLine $f) use ($did, $usual, $lines) {
            $job = (string) ($f->warranty?->job_id ?? $f->job->parent_id);
            $line = (string) $f->warranty?->job_line_id;
            $names = $did->filter(fn ($d) => $line !== '' && in_array($line, $lines, true) ? (string) $d->job_line_id === $line : (string) $d->job_id === $job)->pluck('name')->unique()->values()->all();

            return [(string) $f->getKey() => $names !== [] ? $names : array_values(array_filter([(string) ($usual[$job] ?? '')]))];
        })->all();
    }
}
