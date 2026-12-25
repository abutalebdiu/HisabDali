<?php

namespace App\Modules\Budgets\Support;

use App\Models\Business;
use App\Modules\Budgets\Models\Budget;
use App\Modules\Home\Support\Home;
use App\Modules\Ledger\Support\Money;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M23.07 The only writer of the table budgets. Added by hand (batch 23).
 *
 * A month is saved as a whole: what the form sent is set, a box left empty
 * takes its line away, and a heading the form did not send stays as it is.
 * $fill then puts something into the boxes that are still empty: "copy" (the
 * month before), "average" (the suggestion) or one heading ("whole" or its
 * id) with its suggestion. A sum that is already there is never changed by
 * filling.
 */
final class Budgets
{
    public const WHOLE = 'whole';

    public const COPY = 'copy';

    public const AVERAGE = 'average';

    /**
     * @param  array<string, ?int>  $amounts  "whole" or heading => paisa; null or 0 = no budget
     * @return int lines that fill added
     */
    public static function save(Business $business, string $month, ?string $assetId, array $amounts, ?string $fill, ?string $userId): int
    {
        if (! Months::inReach($month)) {
            throw new BudgetException('month');
        }

        $id = (string) $business->getKey();
        $headings = Headings::of($id);

        foreach (array_keys($amounts) as $key) {
            if ($key !== self::WHOLE && ! $headings->has((string) $key)) {
                throw new BudgetException('heading', field: 'amounts');
            }
        }

        if ($assetId !== null && ! DB::table('assets')->where('business_id', $id)->where('id', $assetId)->exists()) {
            throw new BudgetException('asset', field: 'asset');
        }

        return DB::transaction(function () use ($business, $id, $month, $assetId, $amounts, $fill, $userId, $headings) {
            // Two people saving the same month: one after the other.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['budgets.'.$id.'.'.$month]);

            $old = self::lines($id, $month, $assetId);
            $new = array_filter(array_replace($old, array_map('intval', $amounts)));
            $filled = $fill === null ? [] : array_diff_key(self::filling($fill, $id, $month, $assetId, $headings, $new), $new);
            $new += $filled;

            foreach (array_diff_key($old, $new) as $key => $paisa) {
                self::row($id, $month, $assetId, (string) $key)->delete();
            }

            foreach ($new as $key => $paisa) {
                if (($old[$key] ?? null) === $paisa) {
                    continue;
                }

                $row = self::row($id, $month, $assetId, (string) $key)->first() ?? new Budget;
                $row->forceFill([
                    'business_id' => $id, 'month' => Months::first($month), 'asset_id' => $assetId, 'account_id' => $key === self::WHOLE ? null : $key,
                    'amount_paisa' => $paisa, 'created_by' => $row->exists ? $row->created_by : $userId, 'updated_by' => $userId,
                ])->save();
            }

            if (($changed = Audit::compare($old, $new)) !== []) {
                Alerts::again($business, $month, $assetId, $headings);
                self::audit($business, $month, $assetId, $headings, $changed);
            }

            return count($filled);
        });
    }

    /** The lines of a month as the form has them: "whole" or heading => paisa. @return array<string, int> */
    public static function lines(string $businessId, string $month, ?string $assetId = null): array
    {
        [$whole, $limits] = Sheet::limits($businessId, $month, $assetId);

        return ($whole === null ? [] : [self::WHOLE => $whole]) + $limits;
    }

    /** What could go into empty boxes. @return array<string, int> */
    private static function filling(string $fill, string $businessId, string $month, ?string $assetId, Headings $headings, array $have): array
    {
        if ($fill === self::COPY) {
            return array_filter(self::lines($businessId, Months::add($month, -1), $assetId), fn (string $key) => $key === self::WHOLE || $headings->has($key), ARRAY_FILTER_USE_KEY);
        }

        $found = Suggestions::for($businessId, $month, $headings, $assetId);
        $averages = [self::WHOLE => $found['whole']['average']] + array_map(fn (array $r) => $r['average'], $found['rows']);

        if ($fill !== self::AVERAGE) {
            return array_filter(array_intersect_key($averages, [$fill => true]));
        }

        // Everything at once: not a heading that already counts in one above it, which would be the same money twice.
        return array_filter($averages, fn (int $paisa, string $key) => $paisa > 0
            && ($key === self::WHOLE || $headings->covering($key, array_diff_key($have + $averages, [$key => true])) === null), ARRAY_FILTER_USE_BOTH);
    }

    private static function row(string $businessId, string $month, ?string $assetId, string $key): Builder
    {
        return Budget::withoutGlobalScope('business')->where('business_id', $businessId)->where('month', Months::first($month))
            ->where('asset_id', $assetId)->where('account_id', $key === self::WHOLE ? null : $key);
    }

    /** @param array<string, array{0: ?int, 1: ?int}> $changed */
    private static function audit(Business $business, string $month, ?string $assetId, Headings $headings, array $changed): void
    {
        $words = [];

        foreach ($changed as $key => [$from, $to]) {
            $words[$headings->name($key === self::WHOLE ? null : (string) $key, 'bn')] = array_map(fn (?int $p) => $p === null ? null : Money::toTaka($p), [$from, $to]);
        }

        // Batch 32: the budget of a home is private; the log says which headings were changed, not how much.
        if (Home::isPrivate($business)) {
            $words = array_map(fn () => ['•••', '•••'], $words);
        }

        Audit::record('core.report.budget.updated', summary: __('budgets.audit.updated', ['month' => $month, 'count' => (string) count($changed)], 'bn'),
            changes: $words, meta: array_filter(['month' => $month, 'asset_id' => $assetId]), business: $business);
    }
}
