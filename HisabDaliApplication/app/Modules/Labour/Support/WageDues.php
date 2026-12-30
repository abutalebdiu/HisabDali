<?php

namespace App\Modules\Labour\Support;

use App\Models\Voucher;
use App\Modules\Labour\Models\Worker;
use App\Modules\Payroll\Support\SalaryVeil;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M07.03 Reading who is owed wages and who holds an advance (PG-A27,
 * FR-M07.03-08), always from the lines of the ledger (2020 and 1110). Money
 * given counts for the oldest wage first, and what is taken off or comes back
 * for the oldest advance first, so what is still open is that of the last
 * ones (BR-M07.03-06). Added by hand (batch 50).
 */
final class WageDues
{
    public const STATES = ['owed', 'advance', 'left'];

    /**
     * One row for each worker with something open, or with entries in the
     * time; the biggest net due first.
     *
     * @return Collection<int, array{worker: Worker, owed: int, advance: int, net: int, oldest: ?string, oldest_days: ?int, since: ?string, since_days: ?int, billed: int, paid: int, given: int, back: int}>
     */
    public static function rows(string $businessId, string $from, string $to): Collection
    {
        $workers = Worker::query()->withoutGlobalScope('business')->where('business_id', $businessId)->with('party')->get()->keyBy(fn (Worker $w) => (string) $w->party_id);
        $ids = $workers->keys()->all();
        $balance = WageBook::shown($businessId, $ids);
        $out = WageMoney::out($businessId, $ids);
        $owed = array_filter($balance, fn (int $v) => $v > 0);
        $oldest = self::oldest($businessId, 'wages_payable', 'credit', $owed);
        $since = self::oldest($businessId, 'advance', 'debit', $out);
        $wages = self::sums($businessId, 'wages_payable', $ids, $from, $to);
        // An employee's advances are with his salary (M79), also those of this time.
        $kept = array_flip(\App\Modules\ConLabour\Support\WorkerAdvances::employees($businessId, $ids));
        $advances = array_diff_key(self::sums($businessId, 'advance', $ids, $from, $to), $kept);
        $today = Carbon::now('Asia/Dhaka')->startOfDay();
        $days = fn (?string $day) => $day === null ? null : (int) max(0, Carbon::parse($day, 'Asia/Dhaka')->diffInDays($today, false));

        return $workers->map(function (Worker $worker, string $id) use ($balance, $out, $oldest, $since, $wages, $advances, $days) {
            $due = $balance[$id] ?? 0;
            // More given than was earned counts as an advance too (BR-M07.03-07).
            $held = ($out[$id] ?? 0) + max(0, -$due);

            return ['worker' => $worker, 'owed' => max(0, $due), 'advance' => $held, 'net' => max(0, $due) - $held, 'oldest' => $oldest[$id] ?? null, 'oldest_days' => $days($oldest[$id] ?? null), 'since' => $since[$id] ?? null, 'since_days' => $days($since[$id] ?? null),
                'billed' => $wages[$id]['credit'] ?? 0, 'paid' => $wages[$id]['debit'] ?? 0, 'given' => $advances[$id]['debit'] ?? 0, 'back' => $advances[$id]['credit'] ?? 0];
        })->filter(fn (array $r) => $r['owed'] || $r['advance'] || $r['billed'] || $r['paid'] || $r['given'] || $r['back'])
            ->sortBy([fn (array $a, array $b) => $b['net'] <=> $a['net'], fn (array $a, array $b) => strcmp($a['worker']->name(), $b['worker']->name())])->values();
    }

    /** @param Collection<int, array<string, mixed>> $rows @return Collection<int, array<string, mixed>> */
    public static function only(Collection $rows, ?string $state, string $search): Collection
    {
        $search = mb_strtolower(trim($search));

        return $rows->filter(fn (array $r) => match ($state) {
            'owed' => $r['owed'] > 0, 'advance' => $r['advance'] > 0, 'left' => $r['worker']->isArchived(), default => true,
        } && ($search === '' || str_contains(mb_strtolower($r['worker']->name()), $search)))->values();
    }

    /**
     * What stands on 1110 of a worker: given, taken off wages, come back;
     * the newest first, with what was out after it.
     *
     * @return list<array{date: string, what: string, up: int, down: int, out: int, undo: bool, voucher: ?string, type: ?string}>
     */
    public static function advances(Worker $worker, int $limit): array
    {
        if (WageMoney::isEmployee($worker)) {
            return [];
        }

        $lines = DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('l.business_id', $worker->business_id)->where('l.account_id', WageBook::accountId((string) $worker->business_id, LabourSettings::account('advance')))->where('l.party_id', $worker->party_id)
            ->orderBy('l.entry_date')->orderBy('e.posted_at')->orderBy('l.line_no')->get(['l.entry_date', 'l.debit', 'l.credit', 'e.entry_kind', 'v.id as voucher', 'v.voucher_type as type', 'v.status']);
        $out = 0;
        $rows = [];

        foreach ($lines as $line) {
            $out += (int) $line->debit - (int) $line->credit;
            $undo = $line->entry_kind === 'reversal';
            // What was taken back shows its own side, so "given" stays "given".
            $given = ((int) $line->debit > 0) !== $undo;
            $rows[] = ['date' => (string) $line->entry_date, 'what' => $given ? 'given' : ($line->type === 'advance_return' ? 'back' : 'off'), 'up' => (int) $line->debit, 'down' => (int) $line->credit, 'out' => $out, 'undo' => $undo,
                'voucher' => in_array($line->type, WageMoney::TYPES, true) ? $line->voucher : null, 'type' => $line->type, 'stands' => $line->status === Voucher::POSTED];
        }

        return array_slice(array_reverse($rows), 0, $limit);
    }

    /**
     * The day of the oldest line that is not used up yet: party id => day.
     *
     * @param  'credit'|'debit'  $side  the side that makes the balance bigger
     * @param  array<string, int>  $open  party id => paisa still open, more than nothing
     * @return array<string, string>
     */
    private static function oldest(string $businessId, string $account, string $side, array $open): array
    {
        if ($open === []) {
            return [];
        }

        $lines = DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')
            ->where('l.business_id', $businessId)->where('l.account_id', WageBook::accountId($businessId, LabourSettings::account($account)))->whereIn('l.party_id', array_keys($open))
            ->where('l.'.$side, '>', 0)->where('e.entry_kind', '<>', 'reversal')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ledger_entries as r')->whereColumn('r.reverses_entry_id', 'e.id'))
            ->when(($hidden = SalaryVeil::rules()) !== [], fn ($q) => $q->whereNotIn('e.posting_rule', $hidden))
            ->selectRaw("l.party_id, l.entry_date, coalesce(sum(l.{$side}) over (partition by l.party_id order by l.entry_date desc, e.posted_at desc, l.id desc rows between unbounded preceding and 1 preceding), 0) as later");
        $case = implode(' ', array_fill(0, count($open), 'when ?::uuid then ?::bigint'));
        $bind = collect($open)->flatMap(fn (int $v, string $id) => [$id, $v])->all();

        return DB::query()->fromSub($lines, 'x')->whereRaw("x.later < (case x.party_id {$case} end)", $bind)->groupBy('x.party_id')->selectRaw('x.party_id, min(x.entry_date) as day')->pluck('day', 'party_id')->map(strval(...))->all();
    }

    /**
     * What was written on each side in a time; a line that was taken back goes off its own side.
     *
     * @param  list<string>  $partyIds
     * @return array<string, array{debit: int, credit: int}>
     */
    private static function sums(string $businessId, string $account, array $partyIds, string $from, string $to): array
    {
        $side = fn (string $one, string $other) => "coalesce(sum(case when e.entry_kind = 'reversal' then -l.{$other} else l.{$one} end), 0) as {$one}";

        return DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->where('l.business_id', $businessId)->where('l.account_id', WageBook::accountId($businessId, LabourSettings::account($account)))
            ->whereIn('l.party_id', $partyIds)->whereBetween('l.entry_date', [$from, $to])->when(($hidden = SalaryVeil::rules()) !== [], fn ($q) => $q->whereNotIn('e.posting_rule', $hidden))
            ->groupBy('l.party_id')->selectRaw('l.party_id, '.$side('debit', 'credit').', '.$side('credit', 'debit'))->get()
            ->mapWithKeys(fn (object $r) => [(string) $r->party_id => ['debit' => (int) $r->debit, 'credit' => (int) $r->credit]])->all();
    }
}
