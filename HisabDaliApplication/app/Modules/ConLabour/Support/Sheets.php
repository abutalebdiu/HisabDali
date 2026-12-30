<?php

namespace App\Modules\ConLabour\Support;

use App\Models\Business;
use App\Modules\ConLabour\Models\ConAttendanceDetail;
use App\Modules\ConLabour\Models\ConLabourSheet;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\Hr\Support\AttendanceBook;
use App\Modules\Labour\Models\Attendance;
use App\Modules\Labour\Models\Worker;
use App\Modules\Labour\Support\WagePosting;
use App\Modules\Ledger\Support\BooksLock;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M45.03 Attendance of one site and day. Each present person, and each trade
 * of a gang, is one row of M07 (labour_attendances) with operation_id = the
 * project; the books are written by M07's WagePosting:
 *
 *     Dr 5140 Wages (worker, project) / Cr 2020 Wages payable (worker)
 *
 * wage = people × day (1 or ½) × rate + hours of overtime × rate per hour.
 * A sheet is saved whole or not at all, and once for a form_key. Locks: the
 * project, then the workers by id. Added by hand (batch 28).
 */
final class Sheets
{
    /**
     * @param  array<string, array{mark: string, rate?: ?int, overtime?: ?string, overtime_rate?: ?int}>  $people  party id => full or half, sums in paisa
     * @param  list<array{party_id: string, trade: string, headcount: int, mark: string, rate?: ?int}>  $gangs
     * @param  array{work?: ?string, key: string, yes?: bool, rates?: bool}  $form  rates: may another rate than the usual one be written?
     * @return array{sheet: ConLabourSheet, rows: Collection<int, Attendance>, again: bool}
     *
     * @throws LabourException|SheetWarnings|\App\Modules\Ledger\Support\PostingException
     */
    public static function save(ConProject $project, string $day, array $people, array $gangs, array $form, string $userId): array
    {
        return DB::transaction(function () use ($project, $day, $people, $gangs, $form, $userId) {
            $businessId = (string) $project->business_id;
            Once::hold($businessId, $form['key']);
            $old = ConLabourSheet::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('form_key', $form['key'])->first();

            if ($old !== null) {
                return ['sheet' => $old, 'rows' => Attendance::query()->withoutGlobalScope('business')->whereIn('id', ConAttendanceDetail::query()->withoutGlobalScope('business')->where('sheet_id', $old->getKey())->select('attendance_id'))->get(), 'again' => true];
            }

            $people === [] && $gangs === [] && throw new LabourException('nobody', [], 'people');
            $project = self::open($project);
            $workers = self::workers($businessId, [...array_keys($people), ...array_column($gangs, 'party_id')]);
            $words = self::warnings($project, $day, $workers, $people, $gangs);
            $words === [] || ($form['yes'] ?? false) || throw new SheetWarnings($words);

            $rates = Rates::of($businessId, $workers->keys()->all());
            $may = $form['rates'] ?? false;
            $sheet = new ConLabourSheet;
            $sheet->forceFill(['business_id' => $businessId, 'project_id' => $project->getKey(), 'worked_on' => $day, 'form_key' => $form['key'], 'created_by' => $userId])->save();
            $rows = collect();

            foreach ($people as $partyId => $p) {
                $worker = $workers[$partyId];
                $usual = $worker->daily_rate_paisa === null ? null : (int) $worker->daily_rate_paisa;
                $rate = $may && ! blank($p['rate'] ?? null) ? (int) $p['rate'] : $usual;
                (int) $rate > 0 || throw new LabourException('no_rate', ['name' => $worker->name()], 'people.'.$partyId.'.rate');
                $hours = blank($p['overtime'] ?? null) || (float) $p['overtime'] <= 0 ? null : (string) $p['overtime'];
                $perHour = null;

                if ($hours !== null) {
                    $known = $rates[$partyId][Rates::OVERTIME] ?? null;
                    $perHour = $may && ! blank($p['overtime_rate'] ?? null) ? (int) $p['overtime_rate'] : $known;
                    (int) $perHour > 0 || throw new LabourException('no_overtime_rate', ['name' => $worker->name()], 'people.'.$partyId.'.overtime_rate');
                    $known === null && Rates::set($worker, Rates::OVERTIME, $perHour, $userId);
                }

                // The first rate typed for somebody is remembered; another one is for this day only.
                $usual === null && $worker->forceFill(['daily_rate_paisa' => $rate])->save();
                $rows->push(self::write($project, $sheet, $worker, ['day' => $day, 'mark' => $p['mark'], 'headcount' => 1, 'rate' => $rate, 'overtime' => $hours, 'overtime_rate' => $perHour, 'trade' => $worker->skill, 'gang' => false], $form['work'] ?? null, $userId));
            }

            foreach ($gangs as $i => $g) {
                $worker = $workers[$g['party_id']];
                $usual = $rates[$g['party_id']][$g['trade']] ?? null;
                $rate = $may && ! blank($g['rate'] ?? null) ? (int) $g['rate'] : $usual;
                (int) $rate > 0 || throw new LabourException('no_gang_rate', ['name' => $worker->name(), 'trade' => ConLabourSettings::tradeLabel($g['trade'])], 'gangs.'.$i.'.rate');

                if ($usual === null) {
                    Rates::set($worker, $g['trade'], $rate, $userId);
                    $rates[$g['party_id']][$g['trade']] = $rate;
                }

                $rows->push(self::write($project, $sheet, $worker, ['day' => $day, 'mark' => $g['mark'], 'headcount' => (int) $g['headcount'], 'rate' => $rate, 'overtime' => null, 'overtime_rate' => null, 'trade' => $g['trade'], 'gang' => true], $form['work'] ?? null, $userId));
            }

            Audit::record('service.contractor.labour.attendance_saved', $project, summary: __('con_labour.audit.sheet', ['project' => $project->name, 'date' => Display::date(Carbon::parse($day)), 'count' => Display::number((int) $rows->sum('headcount'))], 'bn'),
                meta: ['sheet' => (string) $sheet->getKey(), 'rows' => $rows->count()], business: $businessId);

            return ['sheet' => $sheet, 'rows' => $rows, 'again' => false];
        });
    }

    /**
     * Another day, site, rate or number of people; the old bill is reversed and a new one written.
     *
     * @param  array{project: ConProject, day: string, mark: string, headcount: int, rate: int, overtime?: ?string, overtime_rate?: ?int, trade?: ?string, work?: ?string}  $data
     *
     * @throws LabourException|\App\Modules\Ledger\Support\PostingException
     */
    public static function change(Attendance $row, array $data): Attendance
    {
        return DB::transaction(function () use ($row, $data) {
            $project = self::open($data['project']);
            $row = self::held($row);
            $detail = ConAttendanceDetail::query()->withoutGlobalScope('business')->where('attendance_id', $row->getKey())->first() ?? new ConAttendanceDetail;
            $gang = (bool) $detail->is_gang;
            $hours = $gang || blank($data['overtime'] ?? null) || (float) $data['overtime'] <= 0 ? null : (string) $data['overtime'];
            $hours === null || (int) ($data['overtime_rate'] ?? 0) > 0 || throw new LabourException('no_overtime_rate', ['name' => (string) $row->party?->name], 'overtime_rate');
            $data['rate'] > 0 || throw new LabourException('no_rate', ['name' => (string) $row->party?->name], 'rate');
            $row->fill(['work' => $data['work'] ?? null])->forceFill(['worked_on' => $data['day'], 'operation_id' => $project->operation_id] + self::wage(['headcount' => $gang ? (int) $data['headcount'] : 1, 'overtime' => $hours] + $data));
            WagePosting::update($row, (string) __('con_labour.reasons.changed', [], 'bn'));
            $changes = Audit::diff($row);
            $detail->forceFill(['business_id' => $row->business_id, 'attendance_id' => $row->getKey(), 'is_gang' => $gang, 'trade' => $gang ? ($data['trade'] ?? $detail->trade) : ($detail->trade ?? null), 'overtime_hours' => $hours, 'overtime_rate_paisa' => $hours === null ? null : (int) $data['overtime_rate']])->save();
            Audit::record('service.contractor.labour.attendance_changed', $row, summary: __('con_labour.audit.changed', ['name' => (string) $row->party?->name, 'date' => Display::date($row->worked_on)], 'bn'),
                changes: array_diff_key($changes, array_flip(['rate_paisa', 'amount_paisa'])), business: (string) $row->business_id);

            return $row;
        });
    }

    /** A row written by mistake; also work measured of a job. @throws LabourException|\App\Modules\Ledger\Support\PostingException */
    public static function cancel(Attendance $row, string $reason): Attendance
    {
        return DB::transaction(function () use ($row, $reason) {
            $row = self::held($row, true);
            WagePosting::cancel($row, $reason);
            Audit::record('service.contractor.labour.attendance_cancelled', $row, summary: __('con_labour.audit.cancelled', ['name' => (string) $row->party?->name, 'date' => Display::date($row->worked_on)], 'bn'), meta: ['reason' => $reason], business: (string) $row->business_id);

            return $row;
        });
    }

    /**
     * Who is ticked beforehand on the sheet of a day: with $copy the last
     * sheet before it as it was, else those who were there in the last days.
     *
     * @return array{people: array<string, array{mark: string, overtime: ?string}>, gangs: list<array{party_id: string, trade: string, headcount: int, mark: string}>, day: ?string}
     */
    public static function before(ConProject $project, string $day, bool $copy): array
    {
        $rows = self::rows($project)->where('worked_on', '<', $day)->where('pay_basis', 'day');
        $last = (clone $rows)->max('worked_on');
        $last = $last === null ? null : substr((string) $last, 0, 10);
        $from = $copy ? $last : Carbon::parse($day)->subDays((int) ConLabourSettings::get('look_back_days'))->toDateString();
        $people = [];
        $gangs = [];

        if ($last !== null) {
            $found = (clone $rows)->where('worked_on', '>=', $from)->orderBy('worked_on')->orderBy('created_at')->get();
            $details = self::details($found);

            foreach ($found as $row) {
                $detail = $details[(string) $row->getKey()] ?? null;

                if ($detail?->is_gang) {
                    $copy && $gangs[] = ['party_id' => (string) $row->party_id, 'trade' => (string) $detail->trade, 'headcount' => (int) $row->headcount, 'mark' => (string) $row->day_portion];
                } elseif ((int) $row->headcount === 1) {
                    $people[(string) $row->party_id] = $copy ? ['mark' => (string) $row->day_portion, 'overtime' => $detail?->overtime_hours] : ['mark' => 'full', 'overtime' => null];
                }
            }
        }

        return ['people' => $people, 'gangs' => $gangs, 'day' => $last];
    }

    /** Live rows of a site. */
    public static function rows(ConProject $project): \Illuminate\Database\Eloquent\Builder
    {
        return Attendance::query()->withoutGlobalScope('business')->where('labour_attendances.business_id', $project->business_id)->where('operation_id', $project->operation_id)->done();
    }

    /** @param iterable<Attendance> $rows @return array<string, ConAttendanceDetail> by attendance id */
    public static function details(iterable $rows): array
    {
        return ConAttendanceDetail::query()->withoutGlobalScope('business')->whereIn('attendance_id', collect($rows)->map(fn (Attendance $r) => (string) $r->getKey())->all())->get()->keyBy(fn ($d) => (string) $d->attendance_id)->all();
    }

    /** The project anew and locked, when it still takes entries. @throws LabourException project_over */
    public static function open(ConProject $project): ConProject
    {
        $row = Projects::lock($project);

        return $row->isOpen() ? $row : throw new LabourException('project_over', ['project' => $row->name, 'state' => $row->stateLabel()], 'project_id');
    }

    /** Days × rate + overtime, in paisa. */
    public static function amount(int $headcount, string $mark, int $rate, ?string $hours = null, ?int $perHour = null): int
    {
        return Attendance::dayAmount(Attendance::workerDays($headcount, $mark), $rate) + ($hours === null ? 0 : intdiv((int) round((float) $hours * 100) * (int) $perHour + 50, 100));
    }

    /** @param array<string, mixed> $d */
    private static function write(ConProject $project, ConLabourSheet $sheet, Worker $worker, array $d, ?string $work, string $userId): Attendance
    {
        $row = new Attendance(['work' => $work]);
        $row->forceFill(['business_id' => $project->business_id, 'party_id' => $worker->party_id, 'worked_on' => $d['day'], 'operation_id' => $project->operation_id, 'created_by' => $userId, 'paid_now' => false] + self::wage($d));
        $row->setRelation('party', $worker->party);
        WagePosting::create($row);
        (new ConAttendanceDetail)->forceFill(['business_id' => $project->business_id, 'attendance_id' => $row->getKey(), 'sheet_id' => $sheet->getKey(), 'is_gang' => $d['gang'], 'trade' => $d['trade'], 'overtime_hours' => $d['overtime'], 'overtime_rate_paisa' => $d['overtime_rate']])->save();

        return $row;
    }

    /** @param array<string, mixed> $d @return array<string, mixed> */
    private static function wage(array $d): array
    {
        return ['pay_basis' => 'day', 'day_portion' => $d['mark'], 'headcount' => (int) $d['headcount'], 'qty' => Attendance::workerDays((int) $d['headcount'], $d['mark']), 'rate_paisa' => (int) $d['rate'],
            'amount_paisa' => self::amount((int) $d['headcount'], $d['mark'], (int) $d['rate'], $d['overtime'] ?? null, isset($d['overtime_rate']) ? (int) $d['overtime_rate'] : null)];
    }

    /** The row anew and locked. @throws LabourException row_cancelled, row_of_job */
    private static function held(Attendance $row, bool $jobs = false): Attendance
    {
        $row = Attendance::query()->withoutGlobalScope('business')->whereKey($row->getKey())->with('party')->lockForUpdate()->firstOrFail();
        $row->isCancelled() && throw new LabourException('row_cancelled');
        $jobs || $row->pay_basis === 'day' || throw new LabourException('row_of_job');

        return $row;
    }

    /** @param list<string> $partyIds @return Collection<string, Worker> by party id, locked @throws LabourException not_worker */
    private static function workers(string $businessId, array $partyIds): Collection
    {
        $partyIds = array_values(array_unique($partyIds));
        BooksLock::take($businessId); // batch 47: before the workers
        $workers = Worker::query()->withoutGlobalScope('business')->where('business_id', $businessId)->active()->whereIn('party_id', $partyIds)->with('party')->orderBy('id')->lockForUpdate()->get()->keyBy(fn (Worker $w) => (string) $w->party_id);

        return $workers->count() === count($partyIds) ? $workers : throw new LabourException('not_worker', [], 'people');
    }

    /**
     * Somebody written on that day already, here or elsewhere, or an employee
     * who was away (M79): said once, saved after a yes.
     *
     * @return list<string>
     */
    private static function warnings(ConProject $project, string $day, Collection $workers, array $people, array $gangs): array
    {
        $rows = Attendance::query()->withoutGlobalScope('business')->where('business_id', $project->business_id)->done()->where('pay_basis', 'day')->where('worked_on', $day)->whereIn('party_id', $workers->keys()->all())->get();
        $details = self::details($rows);
        $names = // Batch 51: who sees only the own sites is told "elsewhere".
        \App\Modules\ConProjects\Support\OwnSites::operations(\App\Models\Operation::query()->withoutGlobalScope('business'), (string) $project->business_id)
            ->whereIn('id', $rows->pluck('operation_id')->filter()->unique()->all())->pluck('title', 'id');
        $date = Display::date(Carbon::parse($day));
        $out = [];

        foreach ($rows as $row) {
            $id = (string) $row->party_id;
            $gang = (bool) ($details[(string) $row->getKey()]->is_gang ?? false);

            if ($gang ? ! in_array($id, array_column($gangs, 'party_id'), true) : ! isset($people[$id])) {
                continue;
            }

            $out[] = (string) __('con_labour.warnings.'.($gang ? 'gang_there' : 'there'), ['name' => $workers[$id]->name(), 'date' => $date, 'where' => $names[$row->operation_id] ?? __('con_labour.elsewhere'), 'days' => __('con_labour.marks.'.($row->day_portion ?: 'full'))]);
        }

        $business = Business::query()->findOrFail($project->business_id);

        return array_values(array_unique([...$out, ...AttendanceBook::labourWarnings($business, $day, array_keys($people))]));
    }
}
