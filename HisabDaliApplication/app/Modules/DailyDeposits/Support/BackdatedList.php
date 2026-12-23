<?php

namespace App\Modules\DailyDeposits\Support;

use App\Models\Asset;
use App\Models\Voucher;
use App\Modules\DailyDeposits\Models\DailyDay;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M38.05 The page of entries written later than their day: deposits, days
 * changed by hand, what was let off or given up, and entries taken back on a
 * later day than they are for. By the day they were written. Reads only.
 * Added by hand (batch 22).
 */
final class BackdatedList
{
    public const KINDS = ['deposit', 'waiver', 'write_off', 'stood', 'changed', 'again', 'reversed'];

    /** All of the period, newest first; for one person when named. id = row in its table, voucher_id = where a click goes. */
    public static function query(string $businessId, string $from, string $to, ?string $userId): Builder
    {
        $dhaka = fn (string $at) => "({$at} AT TIME ZONE 'UTC' AT TIME ZONE 'Asia/Dhaka')";
        $columns = fn (string $kind, string $at, string $by, string $amount, string $reason) => "{$kind} AS kind, t.day, {$at} AS written_at, t.late_days AS days, {$reason} AS reason, {$by} AS by_id, {$amount} AS paisa, t.party_id, t.asset_id";

        $deposits = DB::table('daily_deposits as t')->join('vouchers as v', 'v.id', '=', 't.voucher_id')->where('t.business_id', $businessId)->where('t.late_days', '>', 0)
            ->selectRaw($columns("'deposit'", 't.created_at', 't.created_by', 't.amount_paisa', 't.late_reason').', t.voucher_id, v.status');
        $lets = DB::table('daily_let_offs as t')->join('vouchers as v', 'v.id', '=', 't.voucher_id')->where('t.business_id', $businessId)->where('t.late_days', '>', 0)
            ->selectRaw($columns('t.kind', 't.created_at', 't.created_by', 't.amount_paisa', 't.late_reason').', t.voucher_id, v.status');
        $days = DB::table('daily_deposit_days as t')->leftJoin('vouchers as v', 'v.id', '=', 't.due_voucher_id')->where('t.business_id', $businessId)->where('t.late_days', '>', 0)->whereNotNull('t.hand_at')->where('t.state', '!=', DailyDay::DROPPED)
            ->selectRaw($columns("CASE WHEN t.state = 'stood' THEN 'stood' WHEN t.by_hand THEN 'changed' ELSE 'again' END", 't.hand_at', 't.changed_by', "CASE WHEN t.state = 'stood' THEN t.target_paisa ELSE v.total_paisa END", 't.late_reason').', t.due_voucher_id AS voucher_id, NULL AS status');
        $back = DB::table('vouchers as v')->where('v.business_id', $businessId)->whereIn('v.voucher_type', ['daily_deposit', 'daily_waiver', 'daily_write_off'])->where('v.status', Voucher::REVERSED)->whereRaw($dhaka('v.reversed_at').'::date > v.voucher_date')
            ->selectRaw("'reversed' AS kind, v.voucher_date AS day, v.reversed_at AS written_at, {$dhaka('v.reversed_at')}::date - v.voucher_date AS days, v.reversal_reason AS reason, v.reversed_by AS by_id, v.total_paisa AS paisa, v.party_id, v.asset_id, v.id AS voucher_id, NULL AS status");

        return DB::query()->fromSub($deposits->unionAll($lets)->unionAll($days)->unionAll($back), 'x')
            ->whereRaw($dhaka('x.written_at').'::date BETWEEN ? AND ?', [$from, $to])->when($userId !== null, fn (Builder $q) => $q->where('x.by_id', $userId));
    }

    /** @return array<string, array{count: int, paisa: int}> kind => how many and how much, kinds that are there */
    public static function sums(Builder $query): array
    {
        $got = (clone $query)->groupBy('x.kind')->selectRaw('x.kind, COUNT(*) AS n, COALESCE(SUM(x.paisa), 0) AS paisa')->get()->keyBy('kind');

        return collect(self::KINDS)->filter(fn (string $k) => $got->has($k))->mapWithKeys(fn (string $k) => [$k => ['count' => (int) $got[$k]->n, 'paisa' => (int) $got[$k]->paisa]])->all();
    }

    /** People who have written any in the period, for the filter. @return array<string, string> */
    public static function people(string $businessId, string $from, string $to): array
    {
        return DB::table('users')->whereIn('id', self::query($businessId, $from, $to, null)->whereNotNull('x.by_id')->distinct()->select('x.by_id'))->orderBy('name')->pluck('name', 'id')->all();
    }

    /** The names the lines need. @param Collection<int, object> $rows @return array{people: array<string, string>, parties: array<string, string>, vehicles: array<string, string>, drivers: array<string, string>} */
    public static function names(string $businessId, Collection $rows): array
    {
        $assets = Asset::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('id', $rows->pluck('asset_id')->filter()->unique())->get();
        $parties = $rows->pluck('party_id')->filter()->unique();

        return [
            'people' => DB::table('users')->whereIn('id', $rows->pluck('by_id')->filter()->unique())->pluck('name', 'id')->all(),
            'parties' => DB::table('parties')->where('business_id', $businessId)->whereIn('id', $parties)->pluck('name', 'id')->all(),
            'vehicles' => $assets->mapWithKeys(fn ($a) => [(string) $a->getKey() => Roster::label($a)])->all(),
            'drivers' => DB::table('drivers')->where('business_id', $businessId)->whereIn('party_id', $parties)->pluck('id', 'party_id')->all(),
        ];
    }
}
