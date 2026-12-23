<?php

namespace App\Modules\Budgets\Support;

use App\Models\Business;
use App\Modules\Budgets\Models\Budget;
use Illuminate\Pagination\LengthAwarePaginator;

/** M23.07 The months with a budget of the business as a whole, newest first, each with what was spent: two queries for a page, not one for each month. Added by hand (batch 23). */
final class MonthList
{
    public static function page(Business $business, int $page): LengthAwarePaginator
    {
        $id = (string) $business->getKey();
        $per = (int) BudgetSettings::get('months_per_page');
        $lines = fn () => Budget::withoutGlobalScope('business')->where('business_id', $id)->whereNull('asset_id')->toBase();
        $total = $lines()->distinct()->count('month');
        $page = max(1, min($page, max(1, (int) ceil($total / $per))));
        $months = $lines()->distinct()->orderByDesc('month')->forPage($page, $per)->pluck('month')->map(fn ($m) => substr((string) $m, 0, 7))->all();
        $rows = [];

        if ($months !== []) {
            $headings = Headings::of($id);
            $set = BudgetSettings::of($business);
            $sums = $lines()->whereIn('month', array_map([Months::class, 'first'], $months))->get(['month', 'account_id', 'amount_paisa'])->groupBy(fn ($b) => substr((string) $b->month, 0, 7));
            $spent = Spending::monthly($id, Months::first(end($months)), Months::last($months[0]), $headings->ids());

            foreach ($months as $month) {
                $own = Spending::paisa($spent[$month] ?? []);
                $rolled = $headings->rolled($own);
                $limits = $sums[$month]->whereNotNull('account_id')->pluck('amount_paisa', 'account_id')->map(fn ($p) => (int) $p)->filter(fn ($p, $a) => $headings->has((string) $a))->all();
                $whole = $sums[$month]->firstWhere('account_id', null)?->amount_paisa;
                $tops = $headings->tops(array_map('strval', array_keys($limits)));
                $limit = $whole === null ? array_sum(array_map(fn (string $a) => $limits[$a], $tops)) : (int) $whole;
                $used = $whole === null ? array_sum(array_map(fn (string $a) => $rolled[$a] ?? 0, $tops)) : array_sum($own);

                $rows[] = [
                    'month' => $month, 'limit' => $limit, 'used' => $used, 'left' => $limit - $used, 'percent' => Sheet::percent($used, $limit), 'state' => Sheet::state($used, $limit, $set),
                    'headings' => count($limits), 'whole' => $whole !== null,
                    'over' => count(array_filter($limits, fn (int $p, string $a) => ($rolled[$a] ?? 0) > $p, ARRAY_FILTER_USE_BOTH)),
                ];
            }
        }

        return new LengthAwarePaginator($rows, $total, $per, $page, ['path' => route('panel.budgets.months')]);
    }
}
