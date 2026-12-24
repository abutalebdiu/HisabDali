<?php

namespace App\Modules\CoopSavings\Support;

use App\Models\Business;
use App\Modules\CoopSavings\Models\CoopSavingRow;
use App\Support\Display;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** M49.02 Savings taken, paid back and fines by month, group or member; what was taken back is not in it. Added by hand (batch 30). */
final class SavingReport
{
    public const BY = ['month', 'group', 'member'];

    /** @return list<array{key: string, label: string, in: int, old: int, out: int, fine: int, net: int, balance: int}> balance: what is there at the end of the time; not by month */
    public static function rows(Business $business, string $from, string $to, string $by): array
    {
        $id = (string) $business->getKey();
        $key = ['month' => "to_char(coop_saving_rows.day, 'YYYY-MM')", 'group' => "coalesce(m.group_id::text, '')", 'member' => 'coop_saving_rows.party_id::text'][$by];
        $rows = CoopSavingRow::query()->withoutGlobalScope('business')->where('coop_saving_rows.business_id', $id)->standing()->leftJoin('coop_members as m', 'm.party_id', '=', 'coop_saving_rows.party_id')
            ->whereBetween('coop_saving_rows.day', [$from, $to])->toBase()->groupByRaw($key)
            ->selectRaw("{$key} as key, sum(case when way = 'in' then saving_paisa else 0 end) as in_sum, sum(case when way = 'old' then saving_paisa else 0 end) as old_sum, sum(case when way = 'out' then saving_paisa else 0 end) as out_sum, sum(fine_paisa) as fine_sum")->get()->keyBy('key');
        $balances = [];

        if ($by !== 'month') {
            $groups = $by === 'group' ? DB::table('coop_members')->where('business_id', $id)->pluck('group_id', 'party_id') : null;

            foreach (Savings::balances($id, null, $to) as $party => $sum) {
                $at = $groups === null ? $party : (string) ($groups[$party] ?? '');
                $balances[$at] = ($balances[$at] ?? 0) + $sum;
            }
        }

        $keys = $rows->keys()->map(strval(...))->merge(array_map(strval(...), array_keys($balances)))->unique()->values();
        $numbers = $by === 'member' ? DB::table('community_people')->where('business_id', $id)->pluck('number', 'party_id') : collect();
        $names = match ($by) {
            'member' => DB::table('parties')->where('business_id', $id)->whereIn('id', $keys)->pluck('name', 'id'),
            'group' => DB::table('coop_groups')->where('business_id', $id)->pluck('name', 'id'),
            default => collect(),
        };

        return $keys->map(function (string $k) use ($rows, $balances, $names, $numbers, $by) {
            $r = $rows[$k] ?? null;
            $sums = ['in' => (int) ($r->in_sum ?? 0), 'old' => (int) ($r->old_sum ?? 0), 'out' => (int) ($r->out_sum ?? 0), 'fine' => (int) ($r->fine_sum ?? 0)];
            $number = $numbers[$k] ?? null;

            return ['key' => $k, 'sort' => $by === 'member' ? sprintf('%07d', $number ?? 9999999) : ($by === 'month' ? $k : (string) ($names[$k] ?? "\u{FFFF}")), 'label' => match ($by) {
                'month' => Carbon::parse($k.'-01')->locale(app()->getLocale())->translatedFormat('F Y'),
                'group' => (string) ($names[$k] ?? __('coop_savings.no_group')),
                default => ($number === null ? '' : Display::number($number).'. ').($names[$k] ?? ''),
            }] + $sums + ['net' => $sums['in'] + $sums['old'] - $sums['out'], 'balance' => $balances[$k] ?? 0];
        })->sortBy('sort')->values()->map(fn (array $r) => array_diff_key($r, ['sort' => 1]))->all();
    }
}
