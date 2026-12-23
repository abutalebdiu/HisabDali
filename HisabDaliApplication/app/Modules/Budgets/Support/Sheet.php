<?php

namespace App\Modules\Budgets\Support;

use App\Models\Business;
use App\Modules\Budgets\Models\Budget;
use Illuminate\Support\Facades\DB;

/**
 * M23.07 One month's budget next to what was spent: read by the page, the
 * print, the card of the dashboard and the expense form. Reads only; one
 * query for the lines, one for the headings, one for the ledger. Added by
 * hand (batch 23).
 *
 * A line: id (null = everything), label, code, limit, used, left, percent,
 * likely (null when no guess can be made), state (ok, first, second).
 */
final class Sheet
{
    /**
     * @param  list<array<string, mixed>>  $lines  headings with a budget, the fullest first
     * @param  ?array<string, mixed>  $whole  the line for everything, when there is one
     * @param  list<array{id: string, label: string, code: string, used: int}>  $others  headings that cost something and have no budget
     */
    private function __construct(
        public readonly string $month,
        public readonly array $lines,
        public readonly ?array $whole,
        public readonly array $others,
        // Everything spent in the month; the budgets of the headings together (one under another counts once), and what was spent on those.
        public readonly int $spent,
        public readonly int $limits,
        public readonly int $covered,
        public readonly ?int $likely,
        public readonly array $settings,
    ) {}

    public static function of(Business $business, string $month, ?string $assetId = null, ?Headings $headings = null): self
    {
        $id = (string) $business->getKey();
        $headings ??= Headings::of($id);
        $set = BudgetSettings::of($business);
        [$whole, $limits] = self::limits($id, $month, $assetId);
        $limits = array_filter($limits, fn (string $a) => $headings->has($a), ARRAY_FILTER_USE_KEY);

        $spent = Spending::monthly($id, Months::first($month), Months::last($month), $headings->ids(), $assetId)[$month] ?? [];
        $own = Spending::paisa($spent);
        $rolled = $headings->rolled($own);
        $guess = self::guess($month, $spent);
        $rolledGuess = $guess === null ? null : $headings->rolled($guess);

        $line = fn (?string $a, int $limit, int $used, ?int $likely) => [
            'id' => $a, 'label' => $headings->name($a), 'code' => $a === null ? '' : $headings->rows[$a]['code'],
            'limit' => $limit, 'used' => $used, 'left' => $limit - $used, 'percent' => self::percent($used, $limit), 'likely' => $likely, 'state' => self::state($used, $limit, $set),
        ];

        $lines = [];
        foreach ($limits as $a => $limit) {
            $lines[] = $line($a, $limit, $rolled[$a] ?? 0, $rolledGuess === null ? null : ($rolledGuess[$a] ?? 0));
        }
        usort($lines, fn (array $x, array $y) => [$y['percent'], $x['code']] <=> [$x['percent'], $y['code']]);

        $others = [];
        foreach ($own as $a => $paisa) {
            if ($paisa !== 0 && $headings->covering($a, $limits) === null) {
                $others[] = ['id' => $a, 'label' => $headings->name($a), 'code' => $headings->rows[$a]['code'], 'used' => $paisa];
            }
        }
        usort($others, fn (array $x, array $y) => [$y['used'], $x['code']] <=> [$x['used'], $y['code']]);

        $tops = $headings->tops(array_map('strval', array_keys($limits)));
        $total = array_sum($own);
        $likely = $guess === null ? null : array_sum($guess);

        return new self($month, $lines, $whole === null ? null : $line(null, $whole, $total, $likely), $others, $total,
            array_sum(array_map(fn (string $a) => $limits[$a], $tops)), array_sum(array_map(fn (string $a) => $rolled[$a] ?? 0, $tops)), $likely, $set);
    }

    /** Is there any budget for this month? */
    public function isEmpty(): bool
    {
        return $this->lines === [] && $this->whole === null;
    }

    /** The big figures: the line for everything, or the headings together. @return array{limit: int, used: int, left: int, percent: int, state: string} */
    public function top(): array
    {
        return $this->whole ?? [
            'limit' => $this->limits, 'used' => $this->covered, 'left' => $this->limits - $this->covered,
            'percent' => self::percent($this->covered, $this->limits), 'state' => self::state($this->covered, $this->limits, $this->settings),
        ];
    }

    /** The heading (or one above it) with a budget, for the expense form: heading => line. @return array<string, array<string, mixed>> */
    public function byHeading(Headings $headings): array
    {
        $lines = array_column($this->lines, null, 'id');
        $out = [];

        foreach ($lines === [] ? [] : $headings->ids() as $a) {
            if (($cover = $headings->covering($a, $lines)) !== null) {
                $out[$a] = $lines[$cover];
            }
        }

        return $out;
    }

    /** The lines of a month: the one for everything, and heading => paisa. @return array{0: ?int, 1: array<string, int>} */
    public static function limits(string $businessId, string $month, ?string $assetId = null): array
    {
        $whole = null;
        $limits = [];

        foreach (Budget::withoutGlobalScope('business')->where('business_id', $businessId)->where('month', Months::first($month))->where('asset_id', $assetId)->toBase()->get(['account_id', 'amount_paisa']) as $b) {
            if ($b->account_id === null) {
                $whole = (int) $b->amount_paisa;
            } else {
                $limits[(string) $b->account_id] = (int) $b->amount_paisa;
            }
        }

        return [$whole, $limits];
    }

    public static function exists(string $businessId, string $month): bool
    {
        return DB::table('budgets')->where('business_id', $businessId)->where('month', Months::first($month))->exists();
    }

    /** Whole percent, never rounded up: 99.9 is not 100. */
    public static function percent(int $used, int $limit): int
    {
        return $limit <= 0 || $used <= 0 ? 0 : (int) min(99999, intdiv($used, $limit) * 100 + intdiv(($used % $limit) * 100, $limit));
    }

    /** ok, or the highest level that is reached. @param array{first: int, second: int} $set */
    public static function state(int $used, int $limit, array $set): string
    {
        $percent = self::percent($used, $limit);

        return match (true) {
            $percent >= $set['second'] => 'second',
            $percent >= $set['first'] => 'first',
            default => 'ok',
        };
    }

    /**
     * What each heading comes to by the end of the open month if it goes on
     * like this; a guess. A heading with cost on one or two days only (rent,
     * the electricity bill) is not stretched. Null for another month, and
     * in the first days of this one.
     *
     * @param  array<string, array{paisa: int, days: int}>  $spent
     * @return ?array<string, int>
     */
    private static function guess(string $month, array $spent): ?array
    {
        $day = Months::today()->day;

        if ($month !== Months::now() || $day < (int) BudgetSettings::get('pace_from_day')) {
            return null;
        }

        return array_map(fn (array $a) => $a['paisa'] > 0 && $a['days'] >= (int) BudgetSettings::get('pace_days')
            ? intdiv($a['paisa'] * Months::days($month), $day) : $a['paisa'], $spent);
    }
}
