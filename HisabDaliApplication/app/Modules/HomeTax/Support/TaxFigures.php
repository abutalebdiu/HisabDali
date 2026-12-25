<?php

namespace App\Modules\HomeTax\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Home\Support\Home;
use App\Modules\HomeReports\Support\HomeFigures;
use App\Modules\HomeReports\Support\Wealth;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Support\Access\Access;

/**
 * M52.06 The three lists of an income year: what the book says and what the
 * person wrote beside it, sorted by the lines of the form (TaxForm). A sum
 * the person wrote for a line stands in place of the book's; an empty box
 * leaves the book's. Reads only; nothing here is a tax. Paisa. Added by
 * hand (batch 32).
 */
final class TaxFigures
{
    /**
     * @param  array<string, mixed>  $content  TaxSheets::content()
     * @return array<string, mixed>
     */
    public static function of(Business $business, int $year, array $content): array
    {
        $id = (string) $business->getKey();
        [$from, $to] = TaxForm::days($year);
        $until = TaxForm::lastDay($year);
        $flows = HomeFigures::flows($id, $from, $to);

        $income = self::lines('income', $flows['income'], [...TaxForm::INCOME, ...TaxForm::INCOME_ASIDE], $content);
        $costs = self::lines('costs', $flows['expense'], [...TaxForm::COSTS, TaxForm::OUT], $content);
        $wealth = Wealth::of($business, $until);
        $has = self::things('have', TaxForm::ASSETS, $wealth['have'], $content);
        $owes = self::things('owe', TaxForm::DEBTS, $wealth['owe'], $content);

        $sum = fn (array $lines, array $keys) => array_sum(array_map(fn (string $k) => $lines[$k]['counted'], $keys));
        $total = $sum($income, TaxForm::INCOME);
        $lived = $sum($costs, TaxForm::COSTS);
        [$assets, $debts] = [array_sum(array_column($has, 'counted')), array_sum(array_column($owes, 'counted'))];
        $last = $content['last_wealth'] ?? null;
        // Money not settled yet came in all the same, so it counts here until the person sorts it.
        $sources = $total + $income['exempt']['counted'] + $income['gift']['counted'] + $income['ask']['counted'];
        $papers = $last === null ? null : $last + $sources - $lived - $costs[TaxForm::OUT]['counted'];

        return [
            'year' => $year, 'from' => $from, 'to' => $to, 'until' => $until, 'running' => $until < $to,
            'income' => $income, 'income_total' => $total, 'costs' => $costs, 'costs_total' => $lived, 'assets' => $has, 'assets_total' => $assets, 'debts' => $owes, 'debts_total' => $debts,
            'check' => ['last' => $last, 'sources' => $sources, 'lived' => $lived, 'out' => $costs[TaxForm::OUT]['counted'], 'papers' => $papers, 'there' => $assets - $debts, 'difference' => $papers === null ? null : $assets - $debts - $papers],
            // Opening balances written in this year: they were there before and should be in the wealth of last year.
            'began' => HomeFigures::why($id, $from, $to)['start'],
            'ask' => $income['ask']['counted'], 'unseen' => count(array_filter($content['things'] ?? [], fn (array $t) => ! $t['ok'])),
        ];
    }

    /** Tax kept back at source or paid, entry by entry. @return list<array<string, mixed>> */
    public static function kept(Business $business, int $year): array
    {
        return Entries::of((string) $business->getKey(), TaxForm::days($year)[0], TaxForm::days($year)[1], [(string) TaxForm::get('tax_head')]);
    }

    /**
     * What was left in the own businesses of the same person in the year: a
     * hint for the line of business income, shown when the person asks, and
     * written nowhere.
     *
     * @return ?list<array{name: string, income: int, expense: int, profit: int}> null when the book is not the reader's own
     */
    public static function ownBusinesses(Business $home, User $user, int $year): ?array
    {
        if ((string) $home->owner_id !== (string) $user->getKey()) {
            return null;
        }
        [$from, $to] = TaxForm::days($year);

        return Business::query()->where('owner_id', $user->getKey())->where('status', 'active')->whereNotIn('type', Home::privateTypes())->orderBy('name')->get()
            ->map(fn (Business $b) => ['name' => (string) $b->name] + ProfitService::totals((string) $b->getKey(), $from, $to))->all();
    }

    /**
     * @param  list<array{id: string, code: string, name: string, paisa: int}>  $heads
     * @param  list<string>  $keys
     * @return array<string, array{heads: list<array{id: string, code: string, name: string, paisa: int}>, book: int, typed: ?int, words: ?string, counted: int}>
     */
    private static function lines(string $side, array $heads, array $keys, array $content): array
    {
        $out = [];

        foreach ($keys as $key) {
            $typed = $content[$side][$key] ?? [];
            $out[$key] = ['heads' => [], 'book' => 0, 'typed' => $typed['paisa'] ?? null, 'words' => $typed['words'] ?? null, 'counted' => 0];
        }

        foreach ($heads as $h) {
            $chosen = (string) ($content['heads'][$h['id']] ?? '');
            $key = isset($out[$chosen]) ? $chosen : TaxForm::head($side, $h['code']);
            $out[$key]['heads'][] = $h;
            $out[$key]['book'] += $h['paisa'];
        }

        return array_map(fn (array $l) => ['counted' => $l['typed'] ?? $l['book']] + $l, $out);
    }

    /**
     * @param  list<string>  $keys
     * @param  array<string, list<array<string, mixed>>>  $groups  one side of Wealth::of()
     * @return array<string, array{items: list<array{key: string, name: string, paisa: int}>, things: list<array<string, mixed>>, counted: int}>
     */
    private static function things(string $side, array $keys, array $groups, array $content): array
    {
        $out = array_fill_keys([...$keys, TaxForm::LEAVE], ['items' => [], 'things' => [], 'counted' => 0]);
        $people = Access::allows('home.personal.lending.view');

        foreach ($groups as $group => $rows) {
            foreach ($rows as $r) {
                $item = ['key' => $side.'_'.$r['account'].($r['id'] === null ? '' : '_'.$r['id']), 'name' => $people || $group === 'money' || $group === 'savings' ? $r['name'] : (string) __('home_reports.groups.'.$group), 'paisa' => $r['paisa']];
                $chosen = (string) ($content['places'][$item['key']] ?? '');
                $key = isset($out[$chosen]) ? $chosen : TaxForm::place($side, $group, $r['kind']);
                $out[$key]['items'][] = $item;
                $out[$key]['counted'] += $r['paisa'];
            }
        }

        foreach ($content['things'] ?? [] as $t) {
            if (in_array($t['line'], $keys, true)) {
                $out[$t['line']]['things'][] = $t;
                $out[$t['line']]['counted'] += $t['paisa'];
            }
        }
        $out[TaxForm::LEAVE]['counted'] = 0;

        return $out;
    }
}
