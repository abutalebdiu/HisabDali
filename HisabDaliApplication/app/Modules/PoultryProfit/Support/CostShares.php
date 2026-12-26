<?php

namespace App\Modules\PoultryProfit\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\PoultryEggs\Support\HeadDays;
use App\Modules\PoultryEggs\Support\PoultryException;
use App\Modules\PoultryFlocks\Support\Flocks;
use App\Modules\Stock\Support\Num;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M57.05 One bill (the electricity of a month, a wage) shared over the flocks
 * by birds x days. It is one ordinary expense voucher with a line for each
 * flock, so it is seen, changed and reversed where every expense is.
 *
 *  - Whole paisa; the largest share takes the rest.
 *  - A flock that is finished takes no new cost: its share is a line without
 *    a flock, so the running ones do not pay for it.
 *
 * Added by hand (batch 35).
 */
final class CostShares
{
    /**
     * @return list<array{batch: ?LivestockBatch, name: string, bird_days: int, paisa: int}> the finished ones together last, with batch null
     */
    public static function of(Business $business, string $from, string $to, int $total): array
    {
        $flocks = Flocks::all($business)->filter(fn (LivestockBatch $b) => $b->operation->starts_on->toDateString() <= $to && ($b->isRunning() || ($b->operation->ends_on?->toDateString() ?? $to) >= $from));
        $days = array_map(array_sum(...), HeadDays::of($flocks->map(fn (LivestockBatch $b) => (string) $b->getKey())->all(), $from, $to));
        $rows = [];
        $gone = ['batch' => null, 'name' => [], 'bird_days' => 0];

        foreach ($flocks as $flock) {
            $n = $days[(string) $flock->getKey()] ?? 0;

            if ($n < 1) {
                continue;
            }
            if ($flock->isRunning()) {
                $rows[] = ['batch' => $flock, 'name' => Flocks::name($flock), 'bird_days' => $n];
            } else {
                $gone = ['batch' => null, 'name' => [...$gone['name'], Flocks::name($flock)], 'bird_days' => $gone['bird_days'] + $n];
            }
        }

        if ($gone['bird_days'] > 0) {
            $rows[] = ['name' => (string) __('poultry_profit.share.gone', ['list' => implode(', ', $gone['name'])])] + $gone;
        }

        $all = array_sum(array_column($rows, 'bird_days'));

        if ($all < 1) {
            return [];
        }

        $big = array_search(max(array_column($rows, 'bird_days')), array_column($rows, 'bird_days'), true);
        $left = $total;

        foreach ($rows as $i => $row) {
            $rows[$i]['paisa'] = $i === $big ? 0 : Num::mulDiv($total, $row['bird_days'], $all);
            $left -= $rows[$i]['paisa'];
        }

        $rows[$big]['paisa'] = $left;

        return $rows;
    }

    /**
     * $data: form_key, account_id, amount_paisa, from, to, done_on, payment_account_id, note.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws PoultryException none
     */
    public static function write(Business $business, array $data, ?string $userId): Voucher
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $rows = array_filter(self::of($business, (string) $data['from'], (string) $data['to'], (int) $data['amount_paisa']), fn (array $r) => $r['paisa'] > 0);

            if ($rows === []) {
                throw new PoultryException('poultry_profit.errors.none', [], 'from');
            }

            return CategoryVouchers::record($business, 'expense', [
                'client_uuid' => $data['form_key'], 'voucher_date' => $data['done_on'], 'notes' => mb_substr(trim((string) __('poultry_profit.share.note', ['from' => Display::date(CarbonImmutable::parse($data['from'])), 'to' => Display::date(CarbonImmutable::parse($data['to']))], 'bn').' '.($data['note'] ?? '')), 0, 300),
                'lines' => array_values(array_map(fn (array $r) => ['account_id' => $data['account_id'], 'amount_paisa' => $r['paisa'], 'operation_id' => $r['batch']?->operation_id, 'description' => mb_substr($r['name'], 0, 200)], $rows)),
                'payments' => [['account_id' => $data['payment_account_id'], 'amount_paisa' => (int) $data['amount_paisa']]],
            ], $userId);
        });
    }
}
