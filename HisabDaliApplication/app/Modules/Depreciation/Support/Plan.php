<?php

namespace App\Modules\Depreciation\Support;

use App\Models\Business;
use App\Modules\Depreciation\Models\AssetBook;
use App\Modules\Depreciation\Models\DepreciationTerm;
use App\Modules\YearClose\Support\FiscalYear;

/**
 * M33.05 An asset year by year: what the ledger says for the past, and what
 * the rule says for the years to come. A year of which a part is posted has
 * both. Reads only. Added by hand (batch 25).
 */
final class Plan
{
    /**
     * @return array{rows: list<array{year: string, starts_on: string, ends_on: string, open: int, written: int, planned: int, moved: int, close: int}>, more: bool}
     *                                                                                                                                                               open and close = value in the books; moved = cost or loss brought in or taken out; more = the plan goes on after the last row
     */
    public static function of(Business $business, AssetBook $book): array
    {
        $id = (string) $business->getKey();
        $years = [];

        // Value in the books changes with every line of the asset on 14xx; what of it is depreciation stands on 5970.
        $lines = BookLedger::lines($id)->where('ll.asset_id', $book->asset_id)->where(fn ($q) => $q->where('a.subtype', 'fixed_asset')->whereNotIn('a.code', array_diff((array) DepreciationSettings::get('not_cost_accounts'), [DepreciationSettings::ACCUMULATED]))
            ->orWhere(fn ($e) => $e->where('a.code', DepreciationSettings::EXPENSE)->where('ll.is_closing', false)))
            ->groupBy('ll.entry_date')->orderBy('ll.entry_date')->selectRaw("ll.entry_date AS day, SUM(CASE WHEN a.subtype = 'fixed_asset' THEN ll.debit - ll.credit ELSE 0 END) AS value, SUM(CASE WHEN a.code = ? THEN ll.debit - ll.credit ELSE 0 END) AS wear", [DepreciationSettings::EXPENSE])->get();

        foreach ($lines as $line) {
            $start = FiscalYear::start(substr((string) $line->day, 0, 10), $business);
            $years[$start] ??= ['written' => 0, 'planned' => 0, 'moved' => 0];
            $years[$start]['written'] += (int) $line->wear;
            $years[$start]['moved'] += (int) $line->value + (int) $line->wear;
        }

        $more = false;

        if ($book->isActive() && ($term = $book->term())->wears()) {
            $more = self::ahead($business, $book, $term, $years);
        }

        ksort($years);
        $rows = [];
        $value = 0;

        foreach ($years as $start => $y) {
            if ($y === ['written' => 0, 'planned' => 0, 'moved' => 0]) {
                continue;
            }

            $open = $value;
            $value += $y['moved'] - $y['written'] - $y['planned'];
            $rows[] = ['year' => FiscalYear::name($start), 'starts_on' => $start, 'ends_on' => FiscalYear::end($start), 'open' => $open, 'close' => $value] + $y;
        }

        return ['rows' => $rows, 'more' => $more];
    }

    /** The years a rule would write, before anything is saved. @return array{rows: list<array{year: string, open: int, planned: int, close: int}>, more: bool} */
    public static function preview(Business $business, DepreciationTerm $term, int $most = 5): array
    {
        $rows = [];
        $lost = (int) $term->opening_paisa;
        $start = FiscalYear::start($term->effective_on->toDateString(), $business);

        while ($term->wears() && $lost < Wear::most($term) && count($rows) < $most) {
            $upTo = Wear::upTo($term, FiscalYear::end($start), $business);
            $rows[] = ['year' => FiscalYear::name($start), 'open' => $term->cost_paisa - $lost, 'planned' => $upTo - $lost, 'close' => $term->cost_paisa - $upTo];
            $lost = $upTo;
            $start = DepreciationSettings::dayAfter(FiscalYear::end($start));
        }

        return ['rows' => $rows, 'more' => $term->wears() && $lost < Wear::most($term)];
    }

    /** @param array<string, array{written: int, planned: int, moved: int}> $years */
    private static function ahead(Business $business, AssetBook $book, DepreciationTerm $term, array &$years): bool
    {
        $there = Books::ledger($book);

        if ($there['cost'] !== $term->cost_paisa) {
            return false;
        }

        $lost = $there['lost'];
        $start = FiscalYear::start(DepreciationSettings::dayAfter(Runs::doneThrough($book)), $business);

        for ($i = 0; $i < (int) DepreciationSettings::get('plan_years') && $lost < Wear::most($term); $i++) {
            $upTo = max($lost, Wear::upTo($term, FiscalYear::end($start), $business));
            $years[$start] ??= ['written' => 0, 'planned' => 0, 'moved' => 0];
            $years[$start]['planned'] += $upTo - $lost;
            $lost = $upTo;
            $start = DepreciationSettings::dayAfter(FiscalYear::end($start));
        }

        return $lost < Wear::most($term);
    }
}
