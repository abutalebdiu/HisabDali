<?php

namespace App\Modules\WorkWages\Support;

use App\Models\Business;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\WorkWages\Models\WorkEntry;
use App\Modules\WorkWages\Models\WorkWageLine;
use App\Modules\WorkWages\Models\WorkWageRun;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M70.03, M71.03, M72.03 "হিসাব করুন": the only writer of work_wage_runs and
 * _lines. For one person or all of a trade, up to a day: work that is
 * written with its worth, and the days of the attendance book for who is paid
 * by the day; more or less by hand with a word; one voucher for each person
 * (Dr 5140, one line for each order or season / Cr 2020, or 2010 for a
 * contractor). What was reckoned is never reckoned again (lock, form key,
 * unique index); undone, it is free. Work without a rate or a sum waits.
 * Locks: the wages of the trade, the business (as every voucher does), the
 * orders, the entries. Added by hand (batch 42).
 */
final class Reckon
{
    /**
     * What a reckoning up to this day would be. waits: a sum below zero that is more than the work now, for the next one (batch 51).
     *
     * @return array{people: array<string, array{party: Party, contract: bool, lines: list<array<string, mixed>>, sum: int, n: int, unrated: int, hr: bool, owed: int, waits: int}>, unrated: array<string, array{entry: WorkEntry, n: int}>} unrated by good, step and kind
     */
    public static function plan(Business $business, string $trade, string $to, ?string $partyId = null): array
    {
        $table = Rates::table($business, $trade);
        $since = People::settings($business, $trade)['since'];
        $entries = Entries::query($business, $trade)->whereNull('run_id')->where('kind', '!=', WorkEntry::DAY)->where('day', '<=', $to)->when($since !== null, fn ($q) => $q->where('day', '>=', $since))->when($partyId !== null, fn ($q) => $q->where('party_id', $partyId))
            ->with(['item.baseUnit', 'party:id,name'])->orderBy('day')->orderBy('created_at')->orderBy('id')->limit((int) WageSettings::get('entries_max'))->get();
        $daily = collect(array_keys($table))->filter(fn (string $k) => str_starts_with($k, 'day|'))->map(fn (string $k) => explode('|', $k)[1])
            ->merge(Entries::query($business, $trade)->whereNull('run_id')->where('kind', WorkEntry::DAY)->pluck('party_id'))->map(fn ($id) => (string) $id)->when($partyId !== null, fn ($c) => $c->intersect([$partyId]))->unique()->values()->all();
        $days = Days::due($business, $trade, $daily, $to, $table);
        $ids = $entries->pluck('party_id')->map(fn ($id) => (string) $id)->merge(array_keys($days))->push($partyId)->filter()->unique()->values()->all();
        $hr = People::paidInHr($business, $trade, $ids);
        $owed = WageBook::owed((string) $business->getKey(), $trade, $ids);
        $contracts = People::contracts($business, $trade, $ids);
        $out = ['people' => [], 'unrated' => []];

        foreach (Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', $ids)->orderBy('name')->get() as $party) {
            $id = (string) $party->getKey();
            $out['people'][$id] = ['party' => $party, 'contract' => isset($contracts[$id]), 'lines' => [], 'sum' => 0, 'n' => 0, 'unrated' => 0, 'hr' => in_array($id, $hr, true), 'owed' => $owed[$id] ?? 0, 'waits' => 0];
        }

        foreach ($entries as $e) {
            self::add($out, (string) $e->party_id, $e, $e->amount_paisa, null);
        }

        foreach ($days as $id => $some) {
            foreach ($some as $due) {
                // Not saved: Days::keep() writes it when it is reckoned.
                $e = $due['entry'] ?? (new WorkEntry)->forceFill(['party_id' => $id, 'kind' => WorkEntry::DAY, 'day' => $due['day']]);
                $e->forceFill(['qty' => Num::format($due['part'], 3), 'rate_paisa' => $due['rate']?->rate_paisa]);
                self::add($out, (string) $id, $e, $due['paisa'], $due);
            }
        }

        foreach ($out['people'] as &$p) {
            self::setOff($p);
            usort($p['lines'], fn (array $a, array $b) => $a['day'] <=> $b['day']);
        }

        return $out;
    }

    /**
     * @param  array<string, array{seen: int, add?: int, add_words?: ?string, less?: int, less_words?: ?string}>  $rows  party id => what the page showed, in paisa
     * @return Collection<int, WorkWageRun>
     *
     * @throws WageException hr_off, nobody, person, in_hr, moved, words, nothing, below, many_orders|\App\Modules\Vouchers\Support\VoucherException|\App\Modules\Ledger\Support\PostingException
     */
    public static function save(Business $business, string $trade, string $to, array $rows, string $key, string $userId): Collection
    {
        try {
            return WageBook::locked($business, $trade, function () use ($business, $trade, $to, $rows, $key, $userId) {
                $id = (string) $business->getKey();
                $have = WorkWageRun::query()->withoutGlobalScope('business')->where('business_id', $id)->where('trade', $trade)->where('form_key', $key)->with('party')->get();

                if ($have->isNotEmpty()) {
                    return $have; // the same form sent twice
                }

                $rows === [] && throw new WageException('nobody', [], 'rows');
                self::hold($business, $trade, array_map(strval(...), array_keys($rows)));
                $one = count($rows) === 1 ? (string) array_key_first($rows) : null;
                $plan = self::plan($business, $trade, $to, $one)['people'];
                $done = collect();
                // The staff, sardars and who did something here; another customer or supplier sent by hand earns no wage.
                $known = People::everybody($business, $trade);

                foreach ($rows as $partyId => $row) {
                    $partyId = (string) $partyId;
                    $known->has($partyId) || throw new WageException('person', [], 'rows');
                    $mine = $plan[$partyId] ?? ['party' => $known[$partyId], 'contract' => People::isContract($business, $trade, $partyId), 'lines' => [], 'sum' => 0, 'hr' => People::paidInHr($business, $trade, [$partyId]) !== []];
                    $name = $mine['party']->name;
                    $mine['contract'] || People::needHr($business, 'rows');
                    $mine['hr'] && throw new WageException('in_hr', ['name' => $name], 'rows.'.$partyId);
                    $mine['sum'] === $row['seen'] || throw new WageException('moved', ['name' => $name], 'rows.'.$partyId);
                    $done->push(self::keep($business, $trade, $mine, $to, $row, $key, $userId));
                }

                return $done;
            });
        } catch (UniqueConstraintViolationException) {
            // A day another trade of the same business reckoned in this very moment.
            throw new WageException('moved_all', [], 'rows');
        }
    }

    /** The reckoning was a mistake: its voucher goes, its work is free again; money that was given stays as an advance. @throws WageException undone|\App\Modules\Vouchers\Support\VoucherException */
    public static function undo(WorkWageRun $run, string $reason, string $userId): void
    {
        WageBook::locked((string) $run->business_id, $run->trade, function () use ($run, $reason, $userId) {
            $row = WorkWageRun::query()->withoutGlobalScope('business')->lockForUpdate()->with(['voucher', 'party'])->findOrFail($run->getKey());
            $row->stands() || throw new WageException('undone', [], 'reason');
            // With a voucher WageKeeper does the rest, as it does from any other page.
            $row->voucher === null ? self::free($row) : Vouchers::reverse($row->voucher, $reason, $userId);
            Audit::record(Trades::get($row->trade)['area'].'.wage.run_undone', $row, summary: __('work_wages.audit.run_undone', ['who' => $row->auditLabel()], 'bn'), meta: ['reason' => $reason], business: (string) $row->business_id);
        });
    }

    /** Its work can be reckoned again; a day without an order is in the attendance book anyway. Called by undo() and WageKeeper. */
    public static function free(WorkWageRun $run): void
    {
        $run->forceFill(['undone_at' => now()])->save();
        WorkWageLine::query()->withoutGlobalScope('business')->where('run_id', $run->getKey())->update(['stands' => false, 'updated_at' => now()]);
        $mine = fn () => WorkEntry::query()->withoutGlobalScope('business')->where('run_id', $run->getKey());
        $mine()->where('kind', WorkEntry::DAY)->whereNull('operation_id')->update(['run_id' => null, 'dropped_at' => now(), 'updated_at' => now()]);
        $mine()->update(['run_id' => null, 'updated_at' => now()]);
    }

    /** The owner deletes the account: words about the people of the closed businesses go; days and sums stay with the books. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('work_wage_lines')->whereIn('business_id', clone $closed)->where('kind', WorkWageLine::HAND)->update(['words' => '-']);
        DB::table('work_wage_lines')->whereIn('business_id', clone $closed)->where('kind', '!=', WorkWageLine::HAND)->update(['words' => null]);
        DB::table('work_entries')->whereIn('business_id', clone $closed)->update(['words' => null]);
        DB::table('work_wage_payments')->whereIn('business_id', clone $closed)->update(['note' => null]);
        DB::table('work_wage_rates')->whereIn('business_id', clone $closed)->update(['note' => null]);
    }

    // --------------------------------------------------------------- inside

    /** @param array<string, mixed> $out @param array<string, mixed>|null $due */
    private static function add(array &$out, string $id, WorkEntry $e, ?int $paisa, ?array $due): void
    {
        if (! isset($out['people'][$id])) {
            return;
        }

        $p = &$out['people'][$id];
        $p['lines'][] = ['entry' => $e, 'day' => $e->day->toDateString(), 'paisa' => $paisa, 'due' => $due];
        $p['n']++;
        $p['sum'] += (int) $paisa;

        if ($paisa === null) {
            $p['unrated']++;

            if (! $p['hr']) {
                $key = $e->kind.'|'.($e->kind === WorkEntry::PIECE ? $e->item_id.'|'.Steps::key($e->step) : ($e->kind === WorkEntry::DAY ? $id : $e->getKey()));
                $out['unrated'][$key] = ['entry' => $e, 'n' => ($out['unrated'][$key]['n'] ?? 0) + 1];
            }
        }
    }

    /** Sums below zero (commission that went back) take off no more than the work comes to; nobody is ever reckoned below nothing. @param array<string, mixed> $p */
    private static function setOff(array &$p): void
    {
        $have = array_sum(array_map(fn (array $l) => max(0, (int) $l['paisa']), $p['lines']));

        foreach ($p['lines'] as $i => $l) {
            if ($l['paisa'] !== null && $l['paisa'] < 0) {
                $take = min($have, -$l['paisa']);
                $have -= $take;
                $p['waits'] += -$l['paisa'] - $take;
                $p['sum'] += -$l['paisa'] - $take;
                $p['lines'][$i]['paisa'] = -$take;

                if ($take === 0) {
                    unset($p['lines'][$i]);
                    $p['n']--;
                }
            }
        }

        $p['lines'] = array_values($p['lines']);
    }

    /** @param list<string> $partyIds */
    private static function hold(Business $business, string $trade, array $partyIds): void
    {
        Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
        $open = fn () => Entries::query($business, $trade)->whereNull('run_id')->whereIn('party_id', $partyIds);
        DB::table('operations')->whereIn('id', $open()->whereNotNull('operation_id')->distinct()->pluck('operation_id'))->orderBy('id')->lock('for key share')->get(['id']);
        $open()->orderBy('id')->lockForUpdate()->get(['id']);
    }

    /** @param array{party: Party, contract: bool, lines: list<array<string, mixed>>} $mine @param array{add?: int, add_words?: ?string, less?: int, less_words?: ?string} $row */
    private static function keep(Business $business, string $trade, array $mine, string $to, array $row, string $key, string $userId): WorkWageRun
    {
        [$party, $contract, $t] = [$mine['party'], $mine['contract'], Trades::get($trade)];
        $id = (string) $party->getKey();
        $lines = array_values(array_filter($mine['lines'], fn (array $l) => $l['paisa'] !== null));
        $hand = [];

        foreach (['add' => 1, 'less' => -1] as $way => $sign) {
            if (($row[$way] ?? 0) > 0) {
                filled($row[$way.'_words'] ?? null) || throw new WageException('words', ['name' => $party->name], 'rows.'.$id.'.'.$way.'_words');
                $hand[] = ['words' => mb_substr((string) $row[$way.'_words'], 0, 80), 'paisa' => $sign * $row[$way]];
            }
        }

        $lines === [] && $hand === [] && throw new WageException('nothing', ['name' => $party->name], 'rows.'.$id);
        [$work, $more] = [array_sum(array_column($lines, 'paisa')), array_sum(array_column($hand, 'paisa'))];
        $total = $work + $more;
        $total < 0 && throw new WageException('below', ['name' => $party->name], 'rows.'.$id);

        if (! $contract) {
            Days::tidy($business, $trade, [$id], [$id => array_values(array_filter(array_column($mine['lines'], 'due')))], $to);
        }

        foreach ($lines as &$l) {
            $l['due'] === null || $l['entry'] = Days::keep($business, $trade, $id, $l['due'], $userId);
        }
        unset($l);

        foreach ($lines as $l) {
            if ($l['paisa'] < 0 && $l['paisa'] !== $l['entry']->amount_paisa) {
                // Only a part of it fits: the rest waits as an entry of its own.
                $rest = $l['entry']->replicate()->forceFill(['amount_paisa' => $l['entry']->amount_paisa - $l['paisa']]);
                $l['entry']->forceFill(['amount_paisa' => $l['paisa']])->save();
                $rest->save();
            }
        }

        $account = fn (string $code) => (string) SystemAccounts::ensure($business, $code)->getKey();
        $parts = self::parts($lines, $more);
        count($parts) > (int) WageSettings::get($trade === Trades::GARAGE ? 'orders_max_garage' : 'orders_max') && throw new WageException('many_orders', ['name' => $party->name], 'rows.'.$id);
        $voucher = $total === 0 ? null : Vouchers::create($business, $t['wage'], ['voucher_date' => $to, 'party_id' => $id, 'meta' => ['work_wage_to' => $to] + ($contract ? ['contract' => true] : [])], [
            ...array_map(fn (array $p) => ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $account(WageBook::COST), 'side' => 'debit', 'amount_paisa' => $p['paisa'], 'operation_id' => $p['operation_id']], $parts),
            ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $account($contract ? WageBook::OWED_CONTRACT : WageBook::OWED), 'side' => 'credit', 'amount_paisa' => $total],
        ], $userId);

        $run = new WorkWageRun;
        $run->forceFill([
            'business_id' => $business->getKey(), 'trade' => $trade, 'party_id' => $id, 'contract' => $contract, 'from_on' => $lines === [] ? $to : min(array_column($lines, 'day')), 'to_on' => $to, 'entries' => count($lines),
            'work_paisa' => $work, 'hand_paisa' => $more, 'total_paisa' => $total, 'voucher_id' => $voucher?->getKey(), 'form_key' => $key, 'created_by' => $userId,
        ])->save();
        $base = ['business_id' => (string) $business->getKey(), 'run_id' => (string) $run->getKey(), 'stands' => true, 'created_at' => now(), 'updated_at' => now()];
        $empty = array_fill_keys(['entry_id', 'operation_id', 'item_id', 'step', 'qty', 'per_qty', 'rate_paisa', 'done_on', 'words'], null);
        $all = [
            ...array_map(fn (array $l) => ['id' => (string) Str::uuid(), 'kind' => $l['entry']->kind, 'entry_id' => (string) $l['entry']->getKey(), 'operation_id' => $l['entry']->operation_id, 'item_id' => $l['entry']->item_id, 'step' => $l['entry']->step, 'qty' => $l['entry']->qty, 'per_qty' => $l['entry']->per_qty,
                'rate_paisa' => $l['entry']->rate_paisa, 'done_on' => $l['day'], 'words' => $l['entry']->words, 'amount_paisa' => $l['paisa']] + $empty + $base, $lines),
            ...array_map(fn (array $h) => ['id' => (string) Str::uuid(), 'kind' => WorkWageLine::HAND, 'words' => $h['words'], 'amount_paisa' => $h['paisa']] + $empty + $base, $hand),
        ];

        foreach (array_chunk($all, 200) as $some) {
            $some = array_map(function (array $r) {
                ksort($r); // rows of one insert have their columns in one order

                return $r;
            }, $some);
            DB::table('work_wage_lines')->insert($some);
        }

        $n = 0;

        foreach (array_chunk(array_map(fn (array $l) => (string) $l['entry']->getKey(), $lines), 500) as $some) {
            $n += WorkEntry::query()->withoutGlobalScope('business')->standing()->whereKey($some)->whereNull('run_id')->update(['run_id' => $run->getKey(), 'updated_at' => now()]);
        }

        $n === count($lines) || throw new WageException('moved', ['name' => $party->name], 'rows.'.$id);
        $run->setRelation('party', $party)->setRelation('voucher', $voucher);
        Audit::record($t['area'].'.wage.run_saved', $run, summary: __('work_wages.audit.run_saved', ['who' => $run->auditLabel(), 'n' => Display::digits((string) $run->entries)], 'bn'), business: $business);

        return $run;
    }

    /**
     * The cost by order. More by hand stands without one, unless all the work was for one order; less goes off what stands without an order first,
     * then off each order by its size, to the paisa.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<array{operation_id: ?string, paisa: int}> all above zero
     */
    private static function parts(array $lines, int $more): array
    {
        $sums = [];

        foreach ($lines as $l) {
            $sums[(string) $l['entry']->operation_id] = ($sums[(string) $l['entry']->operation_id] ?? 0) + $l['paisa'];
        }

        $sums = array_filter($sums);
        $home = count($sums) === 1 ? (string) array_key_first($sums) : '';
        $sums[$home] = ($sums[$home] ?? 0) + $more;

        // What is below zero for an order (commission that went back, batch 51) goes off the others too.
        $off = -array_sum(array_filter($sums, fn (int $n) => $n < 0));

        if ($off > 0) {
            $sums = array_filter($sums, fn (int $n) => $n > 0);
            [$all, $upTo] = [array_sum($sums), 0];

            foreach ($sums as $op => $n) {
                $sums[$op] = $n - (intdiv($off * ($upTo + $n), $all) - intdiv($off * $upTo, $all));
                $upTo += $n;
            }
        }

        $out = [];

        foreach (array_filter($sums) as $op => $n) {
            $out[] = ['operation_id' => $op === '' ? null : (string) $op, 'paisa' => $n];
        }

        return $out;
    }
}
