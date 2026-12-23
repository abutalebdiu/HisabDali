<?php

namespace App\Modules\Depreciation\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\Depreciation\Models\AssetBook;
use Illuminate\Database\Eloquent\Builder;

/**
 * M33.05 All assets of the books with their cost, what they lost and what
 * they are worth in the books on a day. Every sum comes from the ledger in
 * one query, and what stands on the same accounts without the name of an
 * asset has a row of its own: so the page adds up to the trial balance.
 * Reads only. Added by hand (batch 25).
 *
 *     cost    on the fixed asset accounts up to the last day (not 1490, not deposits)
 *     before  lost before the first day (1490)
 *     year    depreciation of the days between (5970)
 *     moved   brought in from before, or gone out with a sold asset
 *     lost    lost up to the last day (1490) = before + year + moved
 *     value   cost − lost
 */
final class Register
{
    private const SUMS = ['cost', 'before', 'year', 'moved', 'lost', 'value'];

    /** @return array{rows: list<array{asset: ?Asset, book: ?AssetBook, cost: int, before: int, year: int, moved: int, lost: int, value: int}>, loose: ?array<string, int>, totals: array<string, int>} loose = without the name of an asset */
    public static function of(Business $business, string $from, string $to, ?string $type = null): array
    {
        $id = (string) $business->getKey();
        $not = "'".implode("', '", array_map(fn ($c) => preg_replace('/\D/', '', (string) $c), (array) DepreciationSettings::get('not_cost_accounts')))."'";
        [$lost, $wear] = [DepreciationSettings::ACCUMULATED, DepreciationSettings::EXPENSE];

        $sums = BookLedger::lines($id)->where('ll.entry_date', '<=', $to)->where(fn ($q) => $q->where('a.subtype', 'fixed_asset')->orWhere(fn ($e) => $e->where('a.code', $wear)->where('ll.is_closing', false)))
            ->groupBy('ll.asset_id')->selectRaw("ll.asset_id,
                COALESCE(SUM(CASE WHEN a.subtype = 'fixed_asset' AND a.code NOT IN ({$not}) THEN ll.debit - ll.credit END), 0) AS cost,
                COALESCE(SUM(CASE WHEN a.code = '{$lost}' THEN ll.credit - ll.debit END), 0) AS lost,
                COALESCE(SUM(CASE WHEN a.code = '{$lost}' AND ll.entry_date < ? THEN ll.credit - ll.debit END), 0) AS before,
                COALESCE(SUM(CASE WHEN a.code = '{$wear}' AND ll.entry_date >= ? THEN ll.debit - ll.credit END), 0) AS year", [$from, $from])->get();

        $ids = $sums->pluck('asset_id')->filter()->all();
        $assets = Asset::withoutGlobalScope('business')->where('business_id', $id)->whereIn('id', $ids)->get()->keyBy(fn (Asset $a) => (string) $a->getKey());
        $books = AssetBook::query()->withoutGlobalScope('business')->where('business_id', $id)->where('state', '!=', AssetBook::CANCELLED)->whereIn('asset_id', $ids)->with(['terms', 'disposal'])->get()->keyBy(fn (AssetBook $b) => (string) $b->asset_id);
        $rows = [];
        $loose = null;

        foreach ($sums as $s) {
            $row = ['cost' => (int) $s->cost, 'before' => (int) $s->before, 'year' => (int) $s->year, 'moved' => (int) $s->lost - (int) $s->before - (int) $s->year, 'lost' => (int) $s->lost, 'value' => (int) $s->cost - (int) $s->lost];

            if (array_filter($row) === []) {
                continue;
            }

            $asset = $s->asset_id === null ? null : $assets->get((string) $s->asset_id);

            if ($asset === null) {
                $loose = $loose === null ? $row : array_combine(self::SUMS, array_map(fn (string $k) => $loose[$k] + $row[$k], self::SUMS));
            } elseif ($type === null || $asset->asset_type === $type) {
                $rows[] = ['asset' => $asset, 'book' => $books->get((string) $asset->getKey())] + $row;
            }
        }

        usort($rows, fn (array $a, array $b) => strnatcmp((string) $a['asset']->code, (string) $b['asset']->code));
        $loose = $type === null ? $loose : null;
        $totals = [];

        foreach (self::SUMS as $key) {
            $totals[$key] = array_sum(array_column($rows, $key)) + ($loose[$key] ?? 0);
        }

        return ['rows' => $rows, 'loose' => $loose, 'totals' => $totals];
    }

    /** Own assets that are not in these books yet, for the list "still to do". @return \Illuminate\Database\Eloquent\Builder<Asset> */
    public static function missing(Business $business): Builder
    {
        return Asset::withoutGlobalScope('business')->where('assets.business_id', $business->getKey())->where('status', Asset::ACTIVE)->where('ownership', 'own')->whereNotIn('asset_type', (array) DepreciationSettings::get('not_types'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('asset_books')->whereColumn('asset_books.asset_id', 'assets.id')->where('asset_books.state', '!=', AssetBook::CANCELLED))->orderBy('code');
    }
}
