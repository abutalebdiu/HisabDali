<?php

namespace App\Modules\DiagIncome\Support;

use App\Models\Business;
use App\Modules\DiagBills\Support\Bills;
use App\Modules\DiagBills\Support\DiagReceiptType;
use App\Modules\SchoolCosts\Support\CostFigures;
use App\Support\Access\Access;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M77.02 What a diagnostic centre took in and spent, by day. Bills, tests,
 * discount and what is owed come from the bills; every sum of money that is
 * taken or spent comes out of the ledger, so "left" is income without costs
 * exactly as the books have it. Pay and the money of referring doctors are
 * private: who lacks one of the two keys sees neither that sum nor what is
 * left. No name and no number of a bill is in here. It only reads, with a
 * few queries however many days. Added by hand (batch 45).
 */
final class IncomeBook
{
    /** 5948 money of referring doctors, 5949 reagents and kits used (SystemAccounts). */
    private const REFERRERS = '5948';

    private const REAGENTS = '5949';

    private const EMPTY = ['bills' => 0, 'tests' => 0, 'gross' => 0, 'less' => 0, 'owed' => 0, 'same' => 0, 'older' => 0, 'back' => 0, 'taken' => 0, 'income' => 0, 'reagents' => 0, 'referrers' => 0, 'pay' => 0, 'costs' => 0, 'left' => 0];

    public static function seesPay(): bool
    {
        return Access::allows('hr.salary.view');
    }

    public static function seesReferrers(): bool
    {
        return Access::allows('health.diagnostic.referrer.view');
    }

    /** May he see what is left? Only with all that is taken off it. */
    public static function seesLeft(): bool
    {
        return self::seesPay() && self::seesReferrers();
    }

    /** One row for each day something happened, the oldest first. @return list<array<string, int|string>> day and the numbers of EMPTY, sums in paisa */
    public static function days(Business $business, string $from, string $until): array
    {
        $days = [];
        $put = function (mixed $day, string $key, mixed $n) use (&$days) {
            $day = substr((string) $day, 0, 10);
            $days[$day] ??= self::EMPTY;
            $days[$day][$key] += (int) $n;
        };

        $bills = Bills::query($business)->open()->whereBetween('day', [$from, $until])->toBase()->groupBy('day')
            ->selectRaw('day, count(*) as bills, sum(gross_paisa) as gross, sum(less_paisa) as less, sum(greatest('.Bills::OWED.', 0)) as owed, sum((select count(*) from diag_bill_lines l where l.bill_id = diag_bills.id and l.state = \'on\')) as tests')->get();
        // Money that stands: of a bill of the same day, of an older one, given back.
        $money = DB::table('diag_bill_money as m')->join('diag_bills as b', 'b.id', '=', 'm.bill_id')->where('m.business_id', $business->getKey())->whereNull('m.undone_at')->whereBetween('m.day', [$from, $until])->groupBy('m.day')
            ->selectRaw("m.day, sum(case when m.kind = 'in' and m.day = b.day then m.amount_paisa else 0 end) as same, sum(case when m.kind = 'in' and m.day <> b.day then m.amount_paisa else 0 end) as older, sum(case when m.kind = 'back' then m.amount_paisa else 0 end) as back")->get();
        $tests = "a.code = '".DiagReceiptType::INCOME."'";
        $pay = "a.code in ('".implode("', '", CostFigures::PAY)."')";
        $books = self::lines($business, $from, $until)->whereIn('a.account_type', ['income', 'expense'])->groupBy('l.entry_date')
            ->selectRaw("l.entry_date as day, sum(case when {$tests} then l.credit - l.debit else 0 end) as taken, sum(case when a.account_type = 'income' and not {$tests} then l.credit - l.debit else 0 end) as income,
                sum(case when a.code = '".self::REAGENTS."' then l.debit - l.credit else 0 end) as reagents, sum(case when a.code = '".self::REFERRERS."' then l.debit - l.credit else 0 end) as referrers,
                sum(case when a.account_type = 'expense' and {$pay} then l.debit - l.credit else 0 end) as pay,
                sum(case when a.account_type = 'expense' and not {$pay} and a.code not in ('".self::REAGENTS."', '".self::REFERRERS."') then l.debit - l.credit else 0 end) as costs")->get();

        foreach ([[$bills, ['bills', 'tests', 'gross', 'less', 'owed']], [$money, ['same', 'older', 'back']], [$books, ['taken', 'income', 'reagents', 'referrers', 'pay', 'costs']]] as [$rows, $keys]) {
            foreach ($rows as $r) {
                foreach ($keys as $k) {
                    $put($r->day, $k, $r->{$k});
                }
            }
        }

        ksort($days);

        return array_values(array_map(fn (string $day, array $r) => ['day' => $day, 'left' => $r['taken'] + $r['income'] - $r['reagents'] - $r['referrers'] - $r['pay'] - $r['costs']] + $r, array_keys($days), $days));
    }

    /** @param list<array<string, int|string>> $rows @return array<string, int> */
    public static function total(array $rows): array
    {
        return array_combine(array_keys(self::EMPTY), array_map(fn (string $k) => (int) array_sum(array_column($rows, $k)), array_keys(self::EMPTY)));
    }

    /** By test, those that brought the most first: of the bills of these days. @return list<array{name: string, n: int, paisa: int}> */
    public static function byTest(Business $business, string $from, string $until): array
    {
        return DB::table('diag_bill_lines as l')->join('diag_bills as b', 'b.id', '=', 'l.bill_id')->join('diag_tests as t', 't.id', '=', 'l.test_id')->where('b.business_id', $business->getKey())->where('b.state', 'open')->where('l.state', 'on')->whereBetween('b.day', [$from, $until])
            ->groupBy('t.id', 't.name')->selectRaw('t.name, count(*) as n, sum(l.price_paisa - l.less_paisa) as paisa')->orderByDesc('paisa')->orderBy('t.name')->get()->map(fn (object $r) => ['name' => (string) $r->name, 'n' => (int) $r->n, 'paisa' => (int) $r->paisa])->all();
    }

    /** Where the money of the bills went, less what went back from there. @return array<string, int> name of the account => paisa */
    public static function places(Business $business, string $from, string $until): array
    {
        return self::named(self::lines($business, $from, $until)->where('a.code', '!=', DiagReceiptType::INCOME)->where('a.account_type', '!=', 'equity')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('ledger_lines as f')->join('accounts as fa', 'fa.id', '=', 'f.account_id')->whereColumn('f.entry_id', 'l.entry_id')->where('fa.code', DiagReceiptType::INCOME)), 'l.debit - l.credit');
    }

    /** Income that is no bill, by heading. @return array<string, int> */
    public static function otherIncome(Business $business, string $from, string $until): array
    {
        return self::named(self::lines($business, $from, $until)->where('a.account_type', 'income')->where('a.code', '!=', DiagReceiptType::INCOME), 'l.credit - l.debit');
    }

    /** Costs by heading, without pay, reagents and the money of doctors. @return array<string, int> */
    public static function costs(Business $business, string $from, string $until): array
    {
        return self::named(self::lines($business, $from, $until)->where('a.account_type', 'expense')->whereNotIn('a.code', [...CostFigures::PAY, self::REAGENTS, self::REFERRERS]), 'l.debit - l.credit');
    }

    /** Taken for bills on a day without what was given back, out of the ledger. */
    public static function takenOn(Business $business, string $day): int
    {
        return (int) self::lines($business, $day, $day)->where('a.code', DiagReceiptType::INCOME)->selectRaw('coalesce(sum(l.credit - l.debit), 0) as n')->value('n');
    }

    private static function lines(Business $business, string $from, string $until): Builder
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business->getKey())->where('l.is_closing', false)->whereBetween('l.entry_date', [$from, $until]);
    }

    /** @return array<string, int> */
    private static function named(Builder $lines, string $sum): array
    {
        $name = app()->getLocale() === 'en' ? 'coalesce(a.name_en, a.name_bn)' : 'a.name_bn';

        return $lines->groupByRaw('a.id, a.code, a.name_en, a.name_bn')->orderBy('a.code')->selectRaw("{$name} as name, sum({$sum}) as n")->get()->reduce(function (array $out, object $r) {
            (int) $r->n !== 0 && $out[(string) $r->name] = ($out[(string) $r->name] ?? 0) + (int) $r->n;

            return $out;
        }, []);
    }
}
