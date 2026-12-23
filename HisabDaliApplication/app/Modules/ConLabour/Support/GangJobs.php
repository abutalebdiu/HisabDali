<?php

namespace App\Modules\ConLabour\Support;

use App\Modules\ConLabour\Models\ConAttendanceDetail;
use App\Modules\ConLabour\Models\ConGangJob;
use App\Modules\ConLabour\Models\ConGangWork;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\Labour\Models\Attendance;
use App\Modules\Labour\Models\Worker;
use App\Modules\Labour\Support\WagePosting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M45.03 Work given to a gang for a fixed price: the only writer of
 * con_gang_jobs and con_gang_works. Nothing is owed when the price is agreed;
 * each time work is measured, its sum is an attendance row with the pay
 * basis "contract" (Dr 5140 with the project / Cr 2020 the leader, by
 * WagePosting). More than agreed needs a yes and a reason. Added by hand
 * (batch 28).
 */
final class GangJobs
{
    /**
     * @param  array{party_id: string, what: string, unit?: ?string, quantity?: ?string, rate?: ?int, total?: ?int, day: string, note?: ?string, key: string}  $data  sums in paisa
     *
     * @throws LabourException
     */
    public static function create(ConProject $project, array $data, string $userId): ConGangJob
    {
        return DB::transaction(function () use ($project, $data, $userId) {
            Once::hold((string) $project->business_id, $data['key']);

            if (($old = ConGangJob::query()->withoutGlobalScope('business')->where('business_id', $project->business_id)->where('form_key', $data['key'])->first()) !== null) {
                return $old;
            }

            $project = Sheets::open($project);
            Worker::query()->withoutGlobalScope('business')->where('business_id', $project->business_id)->where('party_id', $data['party_id'])->active()->exists() || throw new LabourException('not_worker', [], 'party_id');
            $quantity = blank($data['quantity'] ?? null) ? null : (string) $data['quantity'];
            $rate = (int) ($data['rate'] ?? 0) > 0 ? (int) $data['rate'] : null;
            $total = $quantity !== null && $rate !== null ? self::sum($quantity, $rate) : (int) ($data['total'] ?? 0);
            $total > 0 || throw new LabourException($rate !== null ? 'quantity_missing' : 'price_missing', [], $rate !== null ? 'quantity' : 'total');

            $job = new ConGangJob;
            $job->forceFill(['business_id' => $project->business_id, 'project_id' => $project->getKey(), 'party_id' => $data['party_id'], 'what' => $data['what'], 'unit' => $data['unit'] ?? null, 'quantity' => $quantity, 'rate_paisa' => $rate, 'total_paisa' => $total, 'agreed_on' => $data['day'], 'note' => $data['note'] ?? null, 'form_key' => $data['key'], 'created_by' => $userId])->save();
            Audit::record('service.contractor.labour.job_created', $job, summary: __('con_labour.audit.job', ['name' => (string) $job->party?->name, 'what' => $job->what], 'bn'), business: (string) $job->business_id);

            return $job;
        });
    }

    /**
     * Work measured: a quantity when the job has a rate, else a sum.
     *
     * @param  array{day: string, quantity?: ?string, amount?: ?int, reason?: ?string, yes?: bool, key: string}  $data
     *
     * @throws LabourException|\App\Modules\Ledger\Support\PostingException
     */
    public static function work(ConGangJob $job, array $data, string $userId): ConGangWork
    {
        return DB::transaction(function () use ($job, $data, $userId) {
            Once::hold((string) $job->business_id, $data['key']);

            if (($old = ConGangWork::query()->withoutGlobalScope('business')->where('business_id', $job->business_id)->where('form_key', $data['key'])->first()) !== null) {
                return $old;
            }

            $project = Sheets::open($job->project);
            $job = self::held($job);
            $job->isOpen() || throw new LabourException('job_closed', [], 'work');
            $done = self::done([$job])[(string) $job->getKey()];
            $quantity = blank($data['quantity'] ?? null) ? null : (string) $data['quantity'];

            if ($job->rate_paisa !== null) {
                $quantity !== null || throw new LabourException('quantity_missing', [], 'quantity');
                // From the whole quantity so far, so that the parts add up to the agreed sum.
                $amount = self::sum((string) ($done['quantity'] + (float) $quantity), $job->rate_paisa) - self::sum((string) $done['quantity'], $job->rate_paisa);
            } else {
                $amount = (int) ($data['amount'] ?? 0);
            }

            $amount > 0 || throw new LabourException('sum_missing', [], $job->rate_paisa !== null ? 'quantity' : 'amount');
            $over = $done['paisa'] + $amount > $job->total_paisa;

            if ($over && (! ($data['yes'] ?? false) || blank($data['reason'] ?? null))) {
                throw new LabourException('over_agreed', ['sum' => \App\Modules\Ledger\Support\Money::show($done['paisa'] + $amount - $job->total_paisa)], 'over');
            }

            $row = new Attendance(['work' => mb_substr($job->what, 0, 80)]);
            $row->forceFill(['business_id' => $job->business_id, 'party_id' => $job->party_id, 'worked_on' => $data['day'], 'operation_id' => $project->operation_id, 'pay_basis' => 'contract', 'day_portion' => null, 'headcount' => 1, 'qty' => null, 'rate_paisa' => null, 'amount_paisa' => $amount, 'paid_now' => false, 'created_by' => $userId]);
            WagePosting::create($row);
            (new ConAttendanceDetail)->forceFill(['business_id' => $job->business_id, 'attendance_id' => $row->getKey(), 'is_gang' => true])->save();
            $work = new ConGangWork;
            $work->forceFill(['business_id' => $job->business_id, 'job_id' => $job->getKey(), 'attendance_id' => $row->getKey(), 'quantity' => $quantity, 'over_reason' => $over ? $data['reason'] : null, 'form_key' => $data['key']])->save();
            Audit::record('service.contractor.labour.job_work', $job, summary: __($over ? 'con_labour.audit.work_over' : 'con_labour.audit.work', ['name' => (string) $job->party?->name, 'what' => $job->what, 'date' => Display::date($row->worked_on)], 'bn'), meta: array_filter(['reason' => $over ? $data['reason'] : null]), business: (string) $job->business_id);

            return $work;
        });
    }

    /** Done, open again, or cancelled (only while no work of it stands). @throws LabourException job_has_work, job_step */
    public static function move(ConGangJob $job, string $to, ?string $reason = null): ConGangJob
    {
        return DB::transaction(function () use ($job, $to, $reason) {
            $job = self::held($job);
            $from = $job->state;
            in_array([$from, $to], [[ConGangJob::OPEN, ConGangJob::DONE], [ConGangJob::DONE, ConGangJob::OPEN], [ConGangJob::OPEN, ConGangJob::CANCELLED]], true) || throw new LabourException('job_step');
            $to === ConGangJob::CANCELLED && self::done([$job])[(string) $job->getKey()]['paisa'] > 0 && throw new LabourException('job_has_work');
            $job->forceFill(['state' => $to, 'state_reason' => $reason])->save();
            Audit::record('service.contractor.labour.job_state', $job, summary: __('con_labour.audit.job_state', ['what' => $job->what, 'state' => __('con_labour.job_states.'.$to, [], 'bn')], 'bn'), meta: array_filter(['reason' => $reason]), business: (string) $job->business_id);

            return $job;
        });
    }

    /**
     * What stands of each job: measured, still owed of it, paid, left of the price.
     *
     * @param  iterable<ConGangJob>  $jobs
     * @return array<string, array{quantity: float, paisa: int, owed: int, paid: int, left: int, over: int}>
     */
    public static function figures(iterable $jobs): array
    {
        $jobs = collect($jobs)->values();

        if ($jobs->isEmpty()) {
            return [];
        }

        $done = self::done($jobs);
        $open = Wages::open((string) $jobs->first()->business_id, $jobs->map(fn (ConGangJob $j) => (string) $j->party_id)->unique()->values()->all());
        $rows = ConGangWork::query()->withoutGlobalScope('business')->whereIn('job_id', $jobs->map(fn ($j) => (string) $j->getKey())->all())->pluck('job_id', 'attendance_id');
        $owed = [];

        foreach ($rows as $attendanceId => $jobId) {
            $owed[(string) $jobId] = ($owed[(string) $jobId] ?? 0) + ($open[(string) $attendanceId] ?? 0);
        }

        return $jobs->mapWithKeys(function (ConGangJob $j) use ($done, $owed) {
            $id = (string) $j->getKey();
            $d = $done[$id];

            return [$id => $d + ['owed' => $owed[$id] ?? 0, 'paid' => $d['paisa'] - ($owed[$id] ?? 0), 'left' => max(0, $j->total_paisa - $d['paisa']), 'over' => max(0, $d['paisa'] - $j->total_paisa)]];
        })->all();
    }

    /** @param iterable<ConGangJob> $jobs @return array<string, array{quantity: float, paisa: int}> */
    private static function done(iterable $jobs): array
    {
        $ids = collect($jobs)->map(fn (ConGangJob $j) => (string) $j->getKey())->all();
        $rows = DB::table('con_gang_works as w')->join('labour_attendances as a', 'a.id', '=', 'w.attendance_id')->whereIn('w.job_id', $ids)->where('a.status', Attendance::DONE)
            ->groupBy('w.job_id')->selectRaw('w.job_id, coalesce(sum(w.quantity), 0) as q, coalesce(sum(a.amount_paisa), 0) as n')->get()->keyBy('job_id');

        return collect($ids)->mapWithKeys(fn (string $id) => [$id => ['quantity' => (float) ($rows[$id]->q ?? 0), 'paisa' => (int) ($rows[$id]->n ?? 0)]])->all();
    }

    private static function held(ConGangJob $job): ConGangJob
    {
        return ConGangJob::query()->withoutGlobalScope('business')->whereKey($job->getKey())->with('party')->lockForUpdate()->firstOrFail();
    }

    private static function sum(string $quantity, int $rate): int
    {
        return Attendance::dayAmount($quantity, $rate);
    }
}
