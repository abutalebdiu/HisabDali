<?php

namespace App\Modules\MfsFloats\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\MfsEntries\Models\MfsEntry;
use App\Modules\MfsFloats\Models\MfsFloat;
use App\Support\Access\Access;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M65.01 What is in every float and in the drawer, read from the ledger, never
 * kept anywhere else. Reads only. Added by hand (batch 39).
 */
final class FloatBook
{
    /**
     * Every float in use and then the drawer, as of the end of a day.
     *
     * @return list<array{id: string, float: ?MfsFloat, account_id: string, name: string, kind: string, balance: int, low: ?int, is_low: bool}> kind: agent, recharge or drawer
     */
    public static function rows(Business $business, ?string $asOf = null): array
    {
        $drawer = Drawer::of($business);
        $floats = MfsFloat::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->inUse()->with('account')->get();
        $sums = self::balances((string) $business->getKey(), [...$floats->pluck('account_id')->all(), (string) $drawer->account_id], $asOf);
        $row = fn (string $id, ?MfsFloat $float, string $account, string $name, string $kind, ?int $low) => [
            'id' => $id, 'float' => $float, 'account_id' => $account, 'name' => $name, 'kind' => $kind, 'balance' => $sums[$account], 'low' => $low, 'is_low' => $low !== null && $sums[$account] < $low,
        ];

        return [
            ...$floats->map(fn (MfsFloat $f) => $row((string) $f->getKey(), $f, (string) $f->account_id, (string) $f->name, (string) $f->kind, $f->low_paisa))->all(),
            $row('drawer', null, (string) $drawer->account_id, (string) __('mfs_floats.drawer'), 'drawer', $drawer->low_paisa),
        ];
    }

    /** Money in each account at the end of a day (today when left out), paisa. @param list<string> $accountIds @return array<string, int> */
    public static function balances(string $businessId, array $accountIds, ?string $asOf = null): array
    {
        $sums = DB::table('ledger_lines')->where('business_id', $businessId)->whereIn('account_id', array_unique($accountIds))->where('entry_date', '<=', $asOf ?? LedgerReport::today())
            ->groupBy('account_id')->selectRaw('account_id, SUM(debit) - SUM(credit) AS balance')->pluck('balance', 'account_id');

        return collect($accountIds)->mapWithKeys(fn ($id) => [(string) $id => (int) ($sums[$id] ?? 0)])->all();
    }

    /**
     * One day of every float and the drawer: what was there at the start, what
     * the entries did, everything else that moved it (filled, given back,
     * costs, received commission), and what should be there at the end.
     *
     * @return list<array<string, mixed>> the keys of rows() with start, in, out, recharge, commission, other, n and balance = what should be there
     */
    public static function day(Business $business, string $day): array
    {
        $rows = self::rows($business, $day);
        $before = self::balances((string) $business->getKey(), array_column($rows, 'account_id'), Carbon::parse($day)->subDay()->toDateString());
        $entries = DB::table('mfs_entries')->where('business_id', $business->getKey())->where('day', $day)->whereNull('undone_at')->groupBy('float_id', 'kind')
            ->selectRaw('float_id, kind, SUM(n) AS n, SUM(amount_paisa) AS amount, SUM(COALESCE(taken_paisa, amount_paisa)) AS taken, SUM(commission_paisa) AS commission')->get();
        $drawer = ['in' => 0, 'out' => 0, 'recharge' => 0, 'commission' => 0, 'n' => 0];
        $of = [];

        foreach ($entries as $e) {
            $sign = $e->kind === MfsEntry::OUT ? 1 : -1;
            $extra = (int) $e->taken - (int) $e->amount;
            $of[$e->float_id] ??= ['in' => 0, 'out' => 0, 'recharge' => 0, 'commission' => 0, 'n' => 0];
            $of[$e->float_id][$e->kind] += $sign * (int) $e->amount;
            $of[$e->float_id]['commission'] += (int) $e->commission - $extra; // what was taken above the balance is in the drawer
            $of[$e->float_id]['n'] += (int) $e->n;
            $drawer[$e->kind] -= $sign * ((int) $e->amount + $extra);
            $drawer['n'] += (int) $e->n;
        }

        return array_map(function (array $row) use ($before, $of, $drawer) {
            $did = $row['kind'] === 'drawer' ? $drawer : ($of[$row['id']] ?? ['in' => 0, 'out' => 0, 'recharge' => 0, 'commission' => 0, 'n' => 0]);
            $start = $before[$row['account_id']];

            return $row + $did + ['start' => $start, 'other' => $row['balance'] - $start - $did['in'] - $did['out'] - $did['recharge'] - $did['commission']];
        }, $rows);
    }

    /**
     * The rows of day() as this person may see them: commission has a key of
     * its own, without it that sum stands with what else moved.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function shown(array $rows): array
    {
        return Access::allows('commerce.mfs_agent.commission.view') ? $rows : array_map(fn (array $r) => ['other' => $r['other'] + $r['commission'], 'commission' => 0] + $r, $rows);
    }

    /**
     * Which of the two would be below zero after this, to say so before it is
     * written (the common rule: he is told, and may write it all the same).
     *
     * @return ?array{account: string, balance: int}
     */
    public static function below(Business $business, MfsFloat $float, string $kind, int $paisa): ?array
    {
        $drawer = Drawer::of($business);
        $out = $kind === MfsEntry::OUT;
        $account = (string) ($out ? $drawer->account_id : $float->account_id);
        $after = self::balances((string) $business->getKey(), [$account])[$account] - $paisa;

        return $after >= 0 ? null : ['account' => $out ? (string) __('mfs_floats.drawer') : (string) $float->name, 'balance' => $after];
    }
}
