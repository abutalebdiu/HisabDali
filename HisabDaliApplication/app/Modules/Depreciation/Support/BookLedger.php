<?php

namespace App\Modules\Depreciation\Support;

use App\Models\Voucher;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** M33.05 What the ledger says of assets: their cost, what they have lost, and sums on fixed asset accounts that no asset is named for. Reads only. Added by hand (batch 25). */
final class BookLedger
{
    /**
     * @param  list<string>  $assetIds
     * @return array<string, array{cost: int, by: array<string, int>, lost: int}> every id has a row; by = account id => cost on it; lost = on 1490
     */
    public static function of(string $businessId, array $assetIds): array
    {
        $out = array_fill_keys($assetIds, ['cost' => 0, 'by' => [], 'lost' => 0]);

        if ($assetIds === []) {
            return [];
        }

        $rows = self::lines($businessId)->whereIn('ll.asset_id', $assetIds)->where('a.subtype', 'fixed_asset')->groupBy('ll.asset_id', 'a.id', 'a.code')->orderBy('a.code')
            ->selectRaw('ll.asset_id, a.id, a.code, SUM(ll.debit) - SUM(ll.credit) AS net')->get();

        foreach ($rows as $row) {
            $id = (string) $row->asset_id;
            $net = (int) $row->net;

            if ($row->code === DepreciationSettings::ACCUMULATED) {
                $out[$id]['lost'] = -$net;
            } elseif ($net !== 0 && ! in_array((string) $row->code, (array) DepreciationSettings::get('not_cost_accounts'), true)) {
                $out[$id]['by'][(string) $row->id] = $net;
                $out[$id]['cost'] += $net;
            }
        }

        return $out;
    }

    /**
     * The first day from which so much stands on an account without the name
     * of an asset, on that day and on every day after it; null when it never does.
     */
    public static function untaggedFrom(string $businessId, string $accountId, int $paisa, string $notBefore): ?string
    {
        $days = self::lines($businessId)->where('a.id', $accountId)->whereNull('ll.asset_id')->groupBy('ll.entry_date')->orderBy('ll.entry_date')
            ->selectRaw('ll.entry_date AS day, SUM(ll.debit) - SUM(ll.credit) AS net')->get();
        $sum = 0;
        $after = [];

        foreach ($days as $row) {
            $after[max(substr((string) $row->day, 0, 10), $notBefore)] = $sum += (int) $row->net;
        }

        $first = null;

        foreach (array_reverse($after, true) as $day => $stands) {
            if ($stands < $paisa) {
                break;
            }

            $first = (string) $day;
        }

        return $first;
    }

    /** What stands on an account now without the name of an asset. */
    public static function untagged(string $businessId, string $accountId): int
    {
        return (int) self::lines($businessId)->where('a.id', $accountId)->whereNull('ll.asset_id')->selectRaw('COALESCE(SUM(ll.debit) - SUM(ll.credit), 0) AS net')->value('net');
    }

    /**
     * An expense or purchase with this asset on it that is about as big as
     * its price: then the price went out as a cost already.
     *
     * @return object{id: string, number: string, day: string, paisa: int}|null
     */
    public static function priceAsExpense(string $businessId, string $assetId, int $cost): ?object
    {
        $near = (int) DepreciationSettings::get('price_near');
        $row = self::lines($businessId)->join('ledger_entries as e', 'e.id', '=', 'll.entry_id')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('ll.asset_id', $assetId)->where('a.account_type', 'expense')->where('v.status', Voucher::POSTED)->whereIn('v.voucher_type', ['expense', 'purchase'])
            ->groupBy('v.id', 'v.number', 'v.voucher_date')->orderBy('v.voucher_date')
            ->havingRaw('(SUM(ll.debit) - SUM(ll.credit)) * 100 BETWEEN ?::bigint * ? AND ?::bigint * ?', [$cost, 100 - $near, $cost, 100 + $near])
            ->selectRaw('v.id, v.number, v.voucher_date AS day, SUM(ll.debit) - SUM(ll.credit) AS paisa')->first();

        return $row === null ? null : (object) ['id' => (string) $row->id, 'number' => (string) $row->number, 'day' => substr((string) $row->day, 0, 10), 'paisa' => (int) $row->paisa];
    }

    /** The last day anything was written on the cost of an asset or on what it has lost. */
    public static function lastDay(string $businessId, string $assetId): ?string
    {
        $day = self::lines($businessId)->where('ll.asset_id', $assetId)->where('a.subtype', 'fixed_asset')->max('ll.entry_date');

        return $day === null ? null : substr((string) $day, 0, 10);
    }

    public static function lines(string $businessId): Builder
    {
        return DB::table('ledger_lines as ll')->join('accounts as a', 'a.id', '=', 'll.account_id')->where('ll.business_id', $businessId);
    }
}
