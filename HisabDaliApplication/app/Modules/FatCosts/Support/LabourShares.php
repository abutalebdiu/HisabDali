<?php

namespace App\Modules\FatCosts\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Stock\Support\Num;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * M59.02 One wage or bill of some days, shared over the animals by the days
 * each was on the farm in that time. It is one ordinary expense with a line
 * for each animal, so it is seen, changed and taken back where every expense is.
 *
 *  - Whole paisa; the largest share takes the rest.
 *  - An animal that has left takes no new cost: its share is a line without an
 *    animal, so those that are there do not pay for it. One that was written
 *    by mistake and taken out again was never there and has no share.
 *
 * The way of PoultryProfit\Support\CostShares. Added by hand (batch 36).
 */
final class LabourShares
{
    /** @return list<array{unit: ?LivestockUnit, name: string, days: int, paisa: int}> those that left together last, with unit null */
    public static function of(Business $b, string $from, string $to, int $total): array
    {
        $units = FatFarm::units($b);
        $ids = $units->map(fn (LivestockUnit $u) => (string) $u->getKey())->all();
        [$left, $mistaken] = [FatFarm::left($ids), FatFarm::mistaken($ids)];
        $rows = [];
        $gone = ['unit' => null, 'name' => [], 'days' => 0];

        foreach ($units as $unit) {
            if (isset($mistaken[(string) $unit->getKey()])) {
                continue;
            }

            $there = FatFarm::there($unit);
            $end = $there ? $to : min($to, $left[(string) $unit->getKey()]->on ?? $unit->asset->status_on?->toDateString() ?? $to);
            $start = max($from, FatFarm::since($unit));

            if ($start > $end) {
                continue;
            }

            $n = (int) CarbonImmutable::parse($start)->diffInDays(CarbonImmutable::parse($end)) + 1;

            if ($there) {
                $rows[] = ['unit' => $unit, 'name' => $unit->label(), 'days' => $n];
            } else {
                $gone = ['unit' => null, 'name' => [...$gone['name'], $unit->label()], 'days' => $gone['days'] + $n];
            }
        }

        if ($gone['days'] > 0) {
            $rows[] = ['name' => (string) __('fat_costs.labour.gone', ['list' => implode(', ', array_slice($gone['name'], 0, 5)).(count($gone['name']) > 5 ? ' …' : '')])] + $gone;
        }
        if ($rows === []) {
            return [];
        }

        $days = array_column($rows, 'days');
        $all = array_sum($days);
        $big = array_search(max($days), $days, true);
        $rest = $total;

        foreach ($rows as $i => $row) {
            $rows[$i]['paisa'] = $i === $big ? 0 : Num::mulDiv($total, $row['days'], $all);
            $rest -= $rows[$i]['paisa'];
        }

        $rows[$big]['paisa'] = $rest;

        return $rows;
    }

    /**
     * $data: form_key, account_id, amount_paisa, from, to, done_on, payment_account_id, note.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException when no animal was there, or too many
     */
    public static function write(Business $b, array $data, ?string $userId): Voucher
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            $rows = array_filter(self::of($b, (string) $data['from'], (string) $data['to'], (int) $data['amount_paisa']), fn (array $r) => $r['paisa'] > 0);

            if ($rows === [] || count($rows) > ($most = (int) FatCostSettings::get('share_most'))) {
                throw ValidationException::withMessages(['from' => $rows === [] ? __('fat_costs.errors.none') : __('fat_costs.errors.many', ['n' => Display::number($most)])]);
            }

            $day = fn (string $d) => Display::date(CarbonImmutable::parse($d));

            return CategoryVouchers::record($b, 'expense', [
                'client_uuid' => $data['form_key'], 'voucher_date' => $data['done_on'], 'notes' => mb_substr(trim((string) __('fat_costs.labour.said', ['from' => $day($data['from']), 'to' => $day($data['to'])], 'bn').' '.($data['note'] ?? '')), 0, 300),
                'lines' => array_values(array_map(fn (array $r) => ['account_id' => $data['account_id'], 'amount_paisa' => $r['paisa'], 'asset_id' => $r['unit']?->asset_id, 'description' => mb_substr($r['name'], 0, 200)], $rows)),
                'payments' => [['account_id' => $data['payment_account_id'], 'amount_paisa' => (int) $data['amount_paisa']]],
            ], $userId);
        });
    }
}
