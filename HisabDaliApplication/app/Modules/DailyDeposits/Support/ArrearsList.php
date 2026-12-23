<?php

namespace App\Modules\DailyDeposits\Support;

use App\Models\Business;
use App\Modules\DailyDeposits\Models\DailyDay;
use App\Modules\DailyDeposits\Models\DailyDeposit;
use App\Modules\DailyDeposits\Models\DailyLetOff;
use App\Modules\Drivers\Models\Driver;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M38.03 The day of every driver in one line: what was owed before it, the
 * due of the day, what he handed in, was let off or given up, and what goes
 * on to the next day. Read from the ledger each time, so nothing has to be
 * "carried" by a job and a correction of last week is in it at once:
 *
 *     next = before + due − in − let off − given up + else
 *
 * else is another entry of the same person on 1100 (an opening balance, a
 * sale). Money of a variable target is income, shown as handed in and no
 * part of the sum. Reads only. In paisa. Added by hand (batch 22).
 */
final class ArrearsList
{
    /** Nothing handed in of a due; a part; all; from money paid ahead; what he brings: nothing; let off; stood; no due. */
    public const STATES = ['nothing', 'part', 'full', 'ahead', 'variable_nothing', 'let_off', 'stood', 'no_due'];

    /**
     * @return array{rows: list<array{party: string, name: string, driver: ?string, left: bool, vehicles: list<string>, before: int, due: int, in: int, income: int, waived: int, written_off: int, else: int, next: int, state: string, parts: list<array<string, mixed>>}>, sums: array{before: int, due: int, in: int, waived: int, written_off: int, next: int, ahead: int, nothing: int, part: int, variable_nothing: int, drivers: int, had: int}}
     */
    public static function of(Business $business, string $day): array
    {
        $id = (string) $business->getKey();
        $days = DailyDay::query()->withoutGlobalScope('business')->where('business_id', $id)->where('day', $day)->where('state', '!=', DailyDay::DROPPED)->with(['asset', 'party', 'dueVoucher'])->get()->groupBy('party_id');
        $drivers = Driver::query()->withoutGlobalScope('business')->where('business_id', $id)->with('party')->get()->keyBy(fn (Driver $d) => (string) $d->party_id);
        // Everybody who is a driver, and who drove without being one any more in the list.
        $people = $drivers->keys()->merge($days->keys())->map(fn ($p) => (string) $p)->unique()->values()->all();
        $before = DriverMoney::before($id, $people, $day);
        $after = DriverMoney::before($id, $people, CarbonImmutable::parse($day)->addDay()->toDateString());
        $deposits = DailyDeposit::query()->withoutGlobalScope('business')->where('business_id', $id)->where('day', $day)->live()->groupBy('party_id', 'kind')->get([DB::raw('party_id'), 'kind', DB::raw('SUM(amount_paisa) AS paisa')])->groupBy('party_id');
        $lets = DailyLetOff::query()->withoutGlobalScope('business')->where('business_id', $id)->where('day', $day)->live()->groupBy('party_id', 'kind')->get([DB::raw('party_id'), 'kind', DB::raw('SUM(amount_paisa) AS paisa')])->groupBy('party_id');
        $sum = fn (Collection $of, string $party, string $kind) => (int) ($of->get($party)?->firstWhere('kind', $kind)?->paisa ?? 0);
        $rows = [];

        foreach ($people as $party) {
            $of = $days->get($party, collect());
            $r = ['before' => $before[$party], 'due' => (int) $of->sum(fn (DailyDay $d) => $d->due()), 'in' => $sum($deposits, $party, DailyDeposit::DUE), 'income' => $sum($deposits, $party, DailyDeposit::INCOME),
                'waived' => $sum($lets, $party, DailyLetOff::WAIVER), 'written_off' => $sum($lets, $party, DailyLetOff::WRITE_OFF), 'next' => $after[$party]];

            // Nothing going on and nothing owed.
            if ($of->isEmpty() && array_filter($r) === []) {
                continue;
            }

            $r['else'] = $r['next'] - $r['before'] - $r['due'] + $r['in'] + $r['waived'] + $r['written_off'];
            $driver = $drivers->get($party);
            $rows[] = ['party' => $party, 'name' => (string) ($driver?->displayName() ?? $of->first()?->party?->name), 'driver' => $driver === null ? null : (string) $driver->getKey(), 'left' => (bool) $driver?->isLeft(),
                'vehicles' => $of->map(fn (DailyDay $d) => Roster::label($d->asset))->unique()->values()->all(), 'state' => self::state($of, $r), 'parts' => []] + $r;
        }

        $parts = Arrears::of($id, array_column(array_filter($rows, fn ($r) => $r['next'] > 0), 'party'), $day);
        $rows = array_map(fn (array $r) => ['parts' => $parts[$r['party']] ?? []] + $r, $rows);
        usort($rows, fn ($a, $b) => [$b['next'] > 0, $b['next'], $a['name']] <=> [$a['next'] > 0, $a['next'], $b['name']]);

        return ['rows' => $rows, 'sums' => self::sums($rows)];
    }

    /** @param list<array<string, mixed>> $rows @return array<string, int> next = what all who owe owe, ahead = what others paid ahead; had = drivers who had something to bring */
    public static function sums(array $rows): array
    {
        $out = [];

        foreach (['before', 'due', 'waived', 'written_off'] as $key) {
            $out[$key] = array_sum(array_column($rows, $key));
        }

        $n = array_count_values(array_column($rows, 'state'));

        return $out + ['in' => array_sum(array_column($rows, 'in')) + array_sum(array_column($rows, 'income')), 'next' => array_sum(array_map(fn ($r) => max(0, $r['next']), $rows)), 'ahead' => array_sum(array_map(fn ($r) => max(0, -$r['next']), $rows)),
            'nothing' => $n['nothing'] ?? 0, 'part' => $n['part'] ?? 0, 'variable_nothing' => $n['variable_nothing'] ?? 0, 'drivers' => count($rows), 'had' => count($rows) - ($n['stood'] ?? 0) - ($n['no_due'] ?? 0)];
    }

    /**
     * Who the page shows: "owes", "nothing" (handed in nothing that day), and a name or the number of a vehicle.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function only(array $rows, ?string $filter, string $words): array
    {
        $plain = fn (string $s) => mb_strtolower((string) preg_replace('/[\s\-]+/u', '', (string) BanglaInput::digits($s)));
        $words = $plain($words);

        return array_values(array_filter($rows, fn ($r) => match ($filter) {
            'owes' => $r['next'] > 0,
            'nothing' => in_array($r['state'], ['nothing', 'variable_nothing'], true),
            default => true,
        } && ($words === '' || str_contains($plain($r['name'].' '.implode(' ', $r['vehicles'])), $words))));
    }

    /** @param Collection<int, DailyDay> $of @param array<string, int> $r */
    private static function state(Collection $of, array $r): string
    {
        $in = $r['in'] + $r['income'];

        if ($r['due'] > 0) {
            return match (true) {
                $r['in'] >= $r['due'] => 'full',
                // What he paid ahead covers the day.
                $r['next'] <= 0 => $r['waived'] + $r['written_off'] > 0 ? 'let_off' : 'ahead',
                $r['in'] === 0 && $r['due'] <= $r['waived'] + $r['written_off'] => 'let_off',
                $r['in'] === 0 => 'nothing',
                $r['due'] <= $r['in'] + $r['waived'] + $r['written_off'] => 'full',
                default => 'part',
            };
        }

        $ran = $of->reject(fn (DailyDay $d) => $d->stood());

        return match (true) {
            $ran->contains(fn (DailyDay $d) => $d->mode === DailyDay::VARIABLE) => $in > 0 ? 'full' : 'variable_nothing',
            $of->isNotEmpty() && $ran->isEmpty() => 'stood',
            default => 'no_due',
        };
    }
}
