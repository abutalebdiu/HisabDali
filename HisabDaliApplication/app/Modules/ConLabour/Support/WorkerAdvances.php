<?php

namespace App\Modules\ConLabour\Support;

use App\Models\Business;
use App\Modules\ConLabour\Models\ConLabourAdvance;
use App\Modules\ConLabour\Models\ConWageRun;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\Hr\Models\Employee;
use App\Modules\Labour\Models\Worker;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\Posting;
use App\Modules\StaffMoney\Support\Advances;
use App\Modules\StaffMoney\Support\StaffBook;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M45.03 The only writer of con_labour_advances: money given to a day worker
 * or gang leader before the work.
 *
 *     given             Dr 1110 Advances (party)       / Cr cash, bank or wallet
 *     taken off wages   Dr 2020 Wages payable (party)  / Cr 1110 (party)
 *     back in money     Dr cash, bank or wallet        / Cr 1110 (party)
 *
 * What is left is the balance of 1110 of the person, so an opening balance
 * can be taken off too. An employee (M79) has his advances with his salary:
 * nothing is given or shown for him here. The worker's row is held first, as
 * WagePosting::pay() does. Added by hand (batch 29).
 */
final class WorkerAdvances
{
    /**
     * Left of the advances of these people, only what is more than nothing; employees are left out.
     *
     * @param  list<string>|null  $partyIds
     * @return array<string, int> party id => paisa
     */
    public static function left(string $businessId, ?array $partyIds, ?string $asOf = null): array
    {
        $out = array_filter(StaffBook::out($businessId, $partyIds, $asOf), fn (int $v) => $v > 0);

        return array_diff_key($out, array_flip(self::employees($businessId, array_keys($out))));
    }

    /**
     * Left of what was given for each site: what came back counts for the
     * oldest advance first, so what is left is that of the last ones.
     *
     * @param  list<string>  $projectIds
     * @return array<string, int> project id => paisa
     */
    public static function bySite(string $businessId, array $projectIds): array
    {
        $out = array_fill_keys($projectIds, 0);
        $rows = fn () => ConLabourAdvance::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('kind', ConLabourAdvance::GIVEN)->whereNull('undone_at');
        $left = self::left($businessId, $rows()->whereIn('project_id', $projectIds)->distinct()->pluck('party_id')->map(strval(...))->all());

        foreach ($left === [] ? [] : $rows()->whereIn('party_id', array_keys($left))->orderByDesc('day')->orderByDesc('created_at')->orderByDesc('id')->get(['party_id', 'project_id', 'amount_paisa']) as $row) {
            $part = min($left[(string) $row->party_id], $row->amount_paisa);
            $left[(string) $row->party_id] -= $part;
            isset($out[(string) $row->project_id]) && $out[(string) $row->project_id] += $part;
        }

        return $out;
    }

    /** Left of the advances given for one site. @return array{advance: int} */
    public static function figures(ConProject $project): array
    {
        return ['advance' => self::bySite((string) $project->business_id, [(string) $project->getKey()])[(string) $project->getKey()]];
    }

    /**
     * @param  array{amount: int, account_id: string, day: string, key: string, project?: ?ConProject, note?: ?string}  $data
     *
     * @throws LabourException|\App\Modules\Ledger\Support\PostingException worker_left, is_employee, account
     */
    public static function give(Worker $worker, array $data, string $userId): ConLabourAdvance
    {
        return self::money($worker, ConLabourAdvance::GIVEN, $data, $userId);
    }

    /**
     * The worker gives money back.
     *
     * @param  array{amount: int, account_id: string, day: string, key: string, note?: ?string}  $data
     *
     * @throws LabourException|\App\Modules\Ledger\Support\PostingException more_than_advance, is_employee, account
     */
    public static function payBack(Worker $worker, array $data, string $userId): ConLabourAdvance
    {
        return self::money($worker, ConLabourAdvance::BACK, $data, $userId);
    }

    /** Taken off at a time of paying; inside WageRuns::pay(), which holds the worker and has looked at what is owed. @throws LabourException|\App\Modules\Ledger\Support\PostingException more_than_advance */
    public static function take(ConWageRun $run, Worker $worker, int $paisa, string $userId): ConLabourAdvance
    {
        $day = $run->paid_on->toDateString();
        self::mustHave($worker, $paisa, $day, 'pay.'.$worker->party_id);
        $row = new ConLabourAdvance;
        $row->forceFill(['business_id' => $run->business_id, 'party_id' => $worker->party_id, 'project_id' => $run->project_id, 'kind' => ConLabourAdvance::TAKEN, 'day' => $day, 'amount_paisa' => $paisa, 'run_id' => $run->getKey(), 'created_by' => $userId])->save();
        Posting::post(business: (string) $run->business_id, date: $day,
            lines: [['account' => self::code('owed'), 'debit' => $paisa, 'party_id' => (string) $worker->party_id], ['account' => self::code('advance'), 'credit' => $paisa, 'party_id' => (string) $worker->party_id]],
            source: $row, memo: self::memo('taken', $worker), rule: 'con_labour_advance_taken.v1', userId: $userId);

        return $row;
    }

    /** One of the three was a mistake. @throws LabourException|\App\Modules\Ledger\Support\PostingException advance_undone, advance_used */
    public static function undo(ConLabourAdvance $advance, string $reason, string $userId): void
    {
        DB::transaction(function () use ($advance, $reason, $userId) {
            $worker = self::hold((string) $advance->business_id, (string) $advance->party_id);
            $row = ConLabourAdvance::query()->withoutGlobalScope('business')->whereKey($advance->getKey())->lockForUpdate()->firstOrFail();
            $row->isUndone() && throw new LabourException('advance_undone', [], 'reason');

            if ($row->kind === ConLabourAdvance::GIVEN && $row->amount_paisa > self::free((string) $row->business_id, (string) $row->party_id)) {
                throw new LabourException('advance_used', ['name' => $worker->name()], 'reason');
            }

            Posting::reverse(Posting::find((string) $row->business_id, $row) ?? throw new LabourException('advance_undone', [], 'reason'), $reason, userId: $userId);
            $row->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undone_reason' => $reason])->save();
            self::audit($row, $worker, 'undone', ['kind' => $row->kind, 'reason' => $reason]);
        });
    }

    /** These people are employees with a salary (M79). @param list<string> $partyIds @return list<string> */
    public static function employees(string $businessId, array $partyIds): array
    {
        if ($partyIds === []) {
            return [];
        }

        // Somebody who left can work by the day; until his old advance is settled it stays with the salaries.
        $people = Employee::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('party_id', $partyIds)->get();
        // Batch 50: the same for everybody while HR is switched off, for its page of advances is shut then.
        $on = $people->isNotEmpty() && in_array('M79', (array) Business::query()->find($businessId)?->enabledModules(), true);

        return $people->filter(fn (Employee $e) => ($on && ! $e->isLeft()) || Advances::leftOf($e) > 0)->map(fn (Employee $e) => (string) $e->party_id)->unique()->values()->all();
    }

    /** @param array{amount: int, account_id: string, day: string, key: string, project?: ?ConProject, note?: ?string} $data */
    private static function money(Worker $worker, string $kind, array $data, string $userId): ConLabourAdvance
    {
        return DB::transaction(function () use ($worker, $kind, $data, $userId) {
            $id = (string) $worker->business_id;
            Once::hold($id, $data['key']);

            if (($old = ConLabourAdvance::query()->withoutGlobalScope('business')->where('business_id', $id)->where('form_key', $data['key'])->first()) !== null) {
                return $old;
            }

            $worker = self::hold($id, (string) $worker->party_id);
            $party = (string) $worker->party_id;
            $given = $kind === ConLabourAdvance::GIVEN;
            self::employees($id, [$party]) === [] || throw new LabourException('is_employee', ['name' => $worker->name()], 'amount');
            StaffBook::isMoneyAccount($id, $data['account_id']) || throw new LabourException('account', [], 'account_id');
            $data['amount'] > 0 || throw new LabourException('sum_missing', [], 'amount');
            $given && $worker->isArchived() && throw new LabourException('worker_left', ['name' => $worker->name()], 'amount');
            $given || self::mustHave($worker, $data['amount'], $data['day'], 'amount');
            $row = new ConLabourAdvance;
            $row->forceFill(['business_id' => $id, 'party_id' => $party, 'project_id' => ($data['project'] ?? null)?->getKey(), 'kind' => $kind, 'day' => $data['day'], 'amount_paisa' => $data['amount'], 'account_id' => $data['account_id'], 'note' => $data['note'] ?? null, 'form_key' => $data['key'], 'created_by' => $userId])->save();
            $lines = [['account' => self::code('advance'), 'debit' => $data['amount'], 'party_id' => $party], ['account' => $data['account_id'], 'credit' => $data['amount']]];
            $given || $lines = [['account' => $data['account_id'], 'debit' => $data['amount']], ['account' => self::code('advance'), 'credit' => $data['amount'], 'party_id' => $party]];
            Posting::post(business: $id, date: $data['day'], lines: $lines, source: $row, memo: self::memo($kind, $worker), rule: $given ? 'con_labour_advance.v1' : 'con_labour_advance_back.v1', userId: $userId);
            self::audit($row, $worker, $kind);

            return $row;
        });
    }

    /** What may be taken off now, and was there on that day. @throws LabourException more_than_advance */
    private static function mustHave(Worker $worker, int $paisa, string $day, string $field): void
    {
        $id = (string) $worker->business_id;
        $party = (string) $worker->party_id;
        $left = min(self::left($id, [$party])[$party] ?? 0, self::left($id, [$party], $day)[$party] ?? 0);
        $paisa <= $left || throw new LabourException('more_than_advance', ['name' => $worker->name(), 'left' => Money::show($left), 'date' => Display::date(\Illuminate\Support\Carbon::parse($day))], $field);
    }

    /** Left on 1110 that no plan of an employee's salary has taken over; asked by the farm too (M07.03, batch 50). */
    public static function free(string $businessId, string $partyId): int
    {
        $employees = Employee::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('party_id', $partyId)->get();

        return (StaffBook::out($businessId, [$partyId])[$partyId] ?? 0) - (int) $employees->sum(fn (Employee $e) => Advances::leftOf($e));
    }

    private static function hold(string $businessId, string $partyId): Worker
    {
        BooksLock::take($businessId); // batch 47: before the worker

        return Worker::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('party_id', $partyId)->with('party')->lockForUpdate()->first() ?? throw new LabourException('not_worker');
    }

    private static function code(string $which): string
    {
        return (string) \App\Modules\StaffMoney\Support\StaffMoneySettings::get('accounts.'.$which);
    }

    private static function memo(string $kind, Worker $worker): string
    {
        return mb_substr((string) __('con_labour.memo.'.$kind, ['name' => $worker->name()], 'bn'), 0, 250);
    }

    /** Whose and what, never how much. @param array<string, mixed> $more */
    private static function audit(ConLabourAdvance $row, Worker $worker, string $key, array $more = []): void
    {
        Audit::record('service.contractor.labour.advance_'.$key, $row, summary: __('con_labour.audit.advance_'.$key, ['name' => $worker->name(), 'date' => Display::date($row->day)], 'bn'), meta: $more, business: (string) $row->business_id);
    }
}
