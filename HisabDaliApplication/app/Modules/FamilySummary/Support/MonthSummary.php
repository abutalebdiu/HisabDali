<?php

namespace App\Modules\FamilySummary\Support;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Budgets\Support\Sheet;
use App\Modules\Family\Support\Family;
use App\Modules\Family\Support\FamilyBook;
use App\Modules\Family\Support\FamilyCosts;
use App\Modules\Family\Support\FamilyMonth;
use App\Modules\Family\Support\FamilyRights;
use App\Modules\FamilyRemits\Support\RemitBook;
use App\Modules\FamilyYear\Support\YearPlans;
use App\Modules\FamilyYear\Support\YearSheet;
use App\Modules\HomeReports\Support\HomeFigures;
use App\Modules\HomeSavings\Models\HomeSaving;
use App\Modules\HomeSavings\Support\Savings;
use App\Modules\Ledger\Support\Money;
use App\Modules\RecurringBills\Models\RecurringBill;
use App\Modules\RecurringBills\Models\RecurringBillRun;
use App\Modules\RecurringBills\Support\BillDates;
use App\Modules\RecurringBills\Support\BillScheduler;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * M53.05 One month of a family on one page, read from the parts that know it
 * and kept nowhere. Every part asks first: income, savings, loans, bills,
 * budgets and money from abroad are only for who sees everything of the
 * family and holds the key of that part; the costs come through FamilyBook,
 * so the two lower levels read the common ones and the own, or the own alone.
 * A part the reader may not see is null and nothing says that it is left out.
 *
 * Added by hand (batch 33).
 */
final class MonthSummary
{
    /** @return array<string, mixed> month, label, before, after, running, sees, money, abroad, sums, names, total, heads, grew, shrank, compared, budget, year, moves, bills, next, word */
    public static function of(Business $business, FamilyRights $rights, string $month): array
    {
        [$from, $until] = FamilyMonth::days($month);
        $now = substr(Family::today(), 0, 7);
        $all = $rights->seesAll();
        $flows = $all ? HomeFigures::flows((string) $business->getKey(), $from, $until) : null;
        $sums = FamilyBook::byMember($business, $rights, $from, $until);
        $may = fn (string $key) => $all && Access::allows($key);

        return [
            'month' => $month, 'running' => $month === $now, 'sees' => $rights->sees,
            'money' => $flows === null ? null : ['in' => $flows['in'], 'out' => $flows['out'], 'left' => $flows['left'], 'income' => $flows['income']],
            'abroad' => $may('home.family.remit.view') ? self::abroad($business, $from, $until) : null,
            'sums' => $sums, 'names' => FamilyMonth::names($business, $rights), 'total' => array_sum($sums), 'heads' => FamilyBook::byHeading($business, $rights, $from, $until),
            'budget' => $may('core.report.budget.view') ? self::budget($business, $month) : null, 'year' => $may('home.family.year.view') ? self::year($business, $rights, $from) : null,
            'moves' => $all ? self::moves($business, $from, $until, $may('home.personal.saving.view'), $may('home.personal.lending.view')) : null,
            'bills' => $may('core.ledger.bill.view') ? self::bills($business, $until) : null,
            // What comes is said while it still lies ahead: of this month and of the last one.
            'next' => $all && $month >= CarbonImmutable::parse($now.'-01')->subMonth()->format('Y-m') ? self::next($business, $rights, $month, $may) : null,
            'word' => MonthWords::of($business, $month),
        ] + self::changes($business, $rights, $month) + FamilyMonth::around($month);
    }

    /** For print and Excel: the same page as rows, with only what the reader sees. */
    public static function file(Business $business, User $user, FamilyRights $rights, string $month, string $format): Response
    {
        $s = self::of($business, $rights, $month);
        $w = fn (string $k, array $v = []) => (string) __('family_summary.'.$k, $v);
        $rows = [];
        $add = function (string $part, string $what, int|string|null $sum) use (&$rows) {
            $rows[] = ['part' => $part, 'what' => $what, 'sum' => is_int($sum) ? Money::signed($sum) : (string) $sum];
        };

        if ($s['money'] !== null) {
            foreach (['in', 'out'] as $k) {
                $add($w('money'), $w($k), $s['money'][$k]);
            }
            $add($w('money'), $w($s['money']['left'] < 0 ? 'short' : 'left'), abs($s['money']['left']));
        }
        if (($s['abroad']['came'] ?? 0) > 0) {
            $add($w('abroad'), $w('came'), $s['abroad']['came']);
            foreach ($s['abroad']['heads'] as $h) {
                $add($w('abroad'), $h['name'], $h['paisa']);
            }
        }
        foreach ($s['sums'] as $id => $paisa) {
            $add($w('costs'), $id === FamilyCosts::COMMON ? (string) __('family.costs.common') : ($s['names'][$id] ?? ''), $paisa);
        }
        foreach ($s['heads'] as $h) {
            $add($w('heads'), $h['name'], $h['paisa']);
        }
        foreach ($s['moves'] ?? [] as $k => $paisa) {
            $paisa === 0 || $add($w('moves'), $w('move.'.$k), $paisa);
        }
        foreach ($s['bills'] ?? [] as $b) {
            $add($w('bills'), $b['name'].' ('.Display::date($b['day']).')', $b['sum'] ?? $w('sum_later'));
        }
        foreach ($s['next'] ?? [] as $n) {
            $add($w('next'), $n['name'], $n['sum'] ?? $w('sum_later'));
        }

        [$from, $until] = FamilyMonth::days($month);
        $doc = ['business' => $business, 'user' => $user, 'title' => $w('paper', ['month' => $s['label']]), 'period' => ReportPeriod::make('custom', $from, min($until, Family::today())), 'filters' => $s['word'] === null ? [] : [$w('word') => $s['word']], 'money' => true,
            'columns' => [['key' => 'part', 'label' => $w('columns.part')], ['key' => 'what', 'label' => $w('columns.what')], ['key' => 'sum', 'label' => $w('columns.sum'), 'align' => 'right']], 'rows' => $rows, 'totals' => []];
        Audit::record('home.family.summary.exported', $business, summary: __('family_summary.audit.exported', ['format' => strtoupper($format)], 'bn'), meta: ['month' => $month, 'format' => $format, 'sees' => $rights->sees], business: $business);

        return $format === 'xlsx' ? ReportExport::excel($doc, 'family_summary_'.$month.'.xlsx') : response()->view('reports::print', $doc);
    }

    // ------------------------------------------------------------- the parts

    /** @return array{came: int, incentive: int, used: int, left: int, heads: list<array{name: string, kind: string, paisa: int}>} */
    private static function abroad(Business $business, string $from, string $until): array
    {
        return array_intersect_key(RemitBook::report($business, $from, $until), ['came' => 1, 'incentive' => 1, 'used' => 1, 'left' => 1, 'heads' => 1]);
    }

    /**
     * The three headings that changed most against the month before, in both directions; the running month is held against the same days.
     *
     * @return array{grew: list<array{name: string, paisa: int}>, shrank: list<array{name: string, paisa: int}>, same_days: bool}
     */
    private static function changes(Business $business, FamilyRights $rights, string $month): array
    {
        [$from, $until] = FamilyMonth::days($month);
        [$oldFrom, $oldUntil] = FamilyMonth::days(CarbonImmutable::parse($from)->subMonth()->format('Y-m'));
        $running = $until > Family::today();

        if ($running) {
            $oldUntil = min($oldUntil, CarbonImmutable::parse($oldFrom)->addDays(CarbonImmutable::parse(Family::today())->day - 1)->toDateString());
        }

        $sums = fn (string $a, string $b) => array_reduce(FamilyBook::table($business, $rights, $a, $b), function (array $all, array $r) {
            $all[$r['account_id']] = ($all[$r['account_id']] ?? 0) + $r['paisa'];

            return $all;
        }, []);
        [$new, $old] = [$sums($from, $until), $sums($oldFrom, $oldUntil)];
        $out = ['grew' => [], 'shrank' => [], 'same_days' => $running];

        // Without a month before there is nothing to hold it against.
        if ($old === []) {
            return $out;
        }

        $diff = [];
        foreach ([...array_keys($new), ...array_diff(array_keys($old), array_keys($new))] as $id) {
            $diff[$id] = ($new[$id] ?? 0) - ($old[$id] ?? 0);
        }

        $names = DB::table('accounts')->where('business_id', $business->getKey())->whereIn('id', array_keys($diff))->get(['id', 'name_bn', 'name_en'])->mapWithKeys(fn ($a) => [(string) $a->id => app()->getLocale() === 'en' ? ($a->name_en ?: $a->name_bn) : $a->name_bn]);
        uasort($diff, fn (int $a, int $b) => abs($b) <=> abs($a));

        foreach ($diff as $id => $paisa) {
            $side = $paisa > 0 ? 'grew' : 'shrank';

            if ($paisa !== 0 && count($out[$side]) < 3) {
                $out[$side][] = ['name' => (string) ($names[$id] ?? ''), 'paisa' => abs($paisa)];
            }
        }

        return $out;
    }

    /** @return ?array{limit: int, used: int, left: int, percent: int} null without a budget of that month */
    private static function budget(Business $business, string $month): ?array
    {
        return Sheet::exists((string) $business->getKey(), $month) ? array_intersect_key(Sheet::of($business, $month)->top(), ['limit' => 1, 'used' => 1, 'left' => 1, 'percent' => 1]) : null;
    }

    /** @return ?array{id: string, label: string, limit: int, used: int, left: int, percent: int, look: int} look = lines that are nearly used up or over */
    private static function year(Business $business, FamilyRights $rights, string $day): ?array
    {
        $plan = YearPlans::on($business, $day);

        if ($plan === null) {
            return null;
        }

        $sheet = YearSheet::of($business, $plan, $rights);

        return ['id' => (string) $plan->getKey(), 'label' => $plan->label(), 'look' => count(array_filter($sheet['rows'], fn (array $r) => $r['state'] !== 'ok'))] + array_intersect_key($sheet, ['limit' => 1, 'used' => 1, 'left' => 1, 'percent' => 1]);
    }

    /**
     * Money of the month that was put into savings or taken out, lent or got back, borrowed or given back: only entries by which money
     * really moved and that still stand.
     *
     * @return array<string, int> saved, taken, lent, got_back, borrowed, given_back
     */
    private static function moves(Business $business, string $from, string $until, bool $savings, bool $loans): array
    {
        $names = ($savings ? [HomeFigures::SAVINGS => ['saved', 'taken']] : []) + ($loans ? [HomeFigures::LENT => ['lent', 'got_back'], HomeFigures::BORROWED => ['given_back', 'borrowed']] : []);
        $out = array_fill_keys(array_merge([], ...array_values($names)), 0);
        $rows = DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('l.business_id', $business->getKey())->whereIn('a.code', array_map(strval(...), array_keys($names)))->where('l.is_closing', false)->whereBetween('l.entry_date', [$from, $until])
            ->where(fn ($q) => $q->whereNull('v.id')->orWhere('v.status', Voucher::POSTED))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('ledger_lines as m')->join('accounts as ma', 'ma.id', '=', 'm.account_id')->whereColumn('m.entry_id', 'e.id')->where('ma.is_payment_account', true))
            ->groupBy('e.id', 'a.code')->selectRaw('a.code, sum(l.debit - l.credit) as paisa')->get();

        foreach ($rows as $r) {
            $out[$names[$r->code][(int) $r->paisa >= 0 ? 0 : 1]] += abs((int) $r->paisa);
        }

        return $out;
    }

    /** Bills that wait to be paid, up to the end of the month. @return list<array{name: string, day: CarbonImmutable, sum: ?int}> */
    private static function bills(Business $business, string $until): array
    {
        return RecurringBillRun::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->open()->where('last_date', '<=', $until)->orderBy('last_date')->limit(50)->get()
            ->map(fn (RecurringBillRun $r) => ['name' => (string) $r->name, 'day' => CarbonImmutable::parse($r->last_date->toDateString()), 'sum' => $r->amount_paisa ? max(0, (int) $r->amount_paisa - (int) $r->paid_paisa) : null])->all();
    }

    /** What the month after brings: bills, instalments of savings, lines of the year's budget. @param callable(string): bool $may @return list<array{kind: string, name: string, sum: ?int}> */
    private static function next(Business $business, FamilyRights $rights, string $month, callable $may): array
    {
        $after = CarbonImmutable::parse($month.'-01')->addMonth();
        [$from, $until] = [$after->toDateString(), $after->endOfMonth()->toDateString()];
        $out = [];

        if ($may('core.ledger.bill.view')) {
            foreach (RecurringBill::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('active', true)->orderBy('name')->limit(50)->get() as $bill) {
                $n = count(BillDates::between(BillScheduler::schedule($bill), CarbonImmutable::parse($from)->subDay()->toDateString(), $until));
                $sum = $bill->amount_paisa ?? $bill->estimated_paisa;
                $n === 0 || $out[] = ['kind' => 'bill', 'name' => (string) $bill->name, 'sum' => $sum ? $n * (int) $sum : null];
            }
        }
        if ($may('home.personal.saving.view')) {
            foreach (Savings::query($business)->whereNotNull('pay_freq')->whereHas('operation', fn ($o) => $o->where('status', HomeSaving::ACTIVE))->orderBy('home_savings.created_at')->limit(50)->get() as $saving) {
                $n = self::instalments($saving, $from, $until);
                $sum = (int) $saving->said('instalment_paisa');
                $n === 0 || $out[] = ['kind' => 'saving', 'name' => $saving->name(), 'sum' => $sum > 0 ? $n * $sum : null];
            }
        }
        if ($may('home.family.year.view') && ($plan = YearPlans::on($business, $from)) !== null) {
            foreach (YearSheet::of($business, $plan, $rights)['rows'] as $row) {
                if (in_array($after->format('Y-m'), $row['months'], true)) {
                    // Of a sum for several months, the part of this one of what is left.
                    $ahead = count(array_filter($row['months'], fn (string $m) => $m >= $after->format('Y-m')));
                    $row['left'] <= 0 || $out[] = ['kind' => 'year', 'name' => $row['name'].($row['words'] !== null ? ' ('.$row['words'].')' : ''), 'sum' => intdiv($row['left'], max(1, $ahead))];
                }
            }
        }

        return $out;
    }

    private static function instalments(HomeSaving $saving, string $from, string $until): int
    {
        $first = $saving->pay_from?->toDateString();
        $last = min($until, $saving->until_on?->toDateString() ?? $until);

        if ($first === null || $first > $last) {
            return 0;
        }

        $start = CarbonImmutable::parse($first);

        if ($saving->pay_freq === 'monthly') {
            $day = CarbonImmutable::parse($from)->setDay(min($start->day, CarbonImmutable::parse($from)->daysInMonth))->toDateString();

            return $day >= $first && $day <= $last ? 1 : 0;
        }

        $n = 0;
        for ($day = $start; $day->toDateString() <= $last; $day = $day->addWeek()) {
            $n += $day->toDateString() >= $from ? 1 : 0;
        }

        return $n;
    }
}
