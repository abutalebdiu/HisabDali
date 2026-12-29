<?php

namespace App\Modules\ChamberIncome\Support;

use App\Models\Business;
use App\Modules\ChamberFees\Models\ChamberFeeRate;
use App\Modules\ChamberFees\Support\ChamberFeeType;
use App\Modules\SchoolCosts\Support\CostFigures;
use App\Support\Access\Access;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M76.03 What a chamber took in and spent, by day: visits by kind, their
 * fees, other income, costs, pay of assistants, and what is left. Every sum
 * of money comes out of the ledger; the rows of the fees only say how many
 * and what for. Pay counts on the day it is given, not in the month it was
 * written for: this is the box of the day, not a profit. Pay is private: who
 * may not see it sees neither pay nor what is left. It only reads, with a few
 * queries however many days. With several chambers (M76.04, batch 45) $place
 * is one of them, NONE for what belongs to none, or null for everything: a
 * line belongs to the chamber of its operation, a fee without one (from
 * before the chambers were kept apart) to that of its serial, so the parts
 * add up to the whole. Added by hand (batch 44).
 */
final class IncomeBook
{
    public const PAY = 'health.chamber.pay.view';

    /** Instead of a chamber: what belongs to none. */
    public const NONE = 'none';

    /** What the business owes its staff, and what it gave them ahead. */
    private const STAFF = ['2020', '1110'];

    /** The chamber of a line of the books: that of its operation, else that of the serial whose fee it is. */
    private const AT = 'coalesce((select cp.id from chamber_places cp where cp.operation_id = l.operation_id), (select ps.place_id from ledger_entries pe join chamber_fees pf on pf.voucher_id = pe.voucher_id join chamber_serials ps on ps.id = pf.serial_id where pe.id = l.entry_id limit 1))';

    private const EMPTY = ['patients' => 0, 'new' => 0, 'old' => 0, 'report' => 0, 'untaken' => 0, 'free' => 0, 'less' => 0, 'fees' => 0, 'income' => 0, 'costs' => 0, 'pay' => 0, 'left' => 0];

    public static function seesPay(): bool
    {
        return Access::allows(self::PAY);
    }

    /** One row for each day something happened, the oldest first. @return list<array<string, int|string>> day and the numbers of EMPTY, sums in paisa */
    public static function days(Business $business, string $from, string $until, ?string $place = null): array
    {
        $days = [];
        $put = function (mixed $day, string $key, mixed $n) use (&$days) {
            $day = substr((string) $day, 0, 10);
            $days[$day] ??= self::EMPTY;
            $days[$day][$key] += (int) $n;
        };

        foreach (self::visits($business, $from, $until, $place) as $r) {
            $put($r->day, 'patients', $r->n);
            $put($r->day, (string) $r->kind, $r->n);
            $put($r->day, 'untaken', $r->untaken);
        }

        foreach (self::taken($business, $from, $until, $place) as $r) {
            $put($r->day, 'free', $r->free);
            $put($r->day, 'less', $r->less);
        }

        $pay = self::codes(CostFigures::PAY);
        $fee = "a.code = '".ChamberFeeType::INCOME."'";
        $books = self::lines($business, $from, $until, $place)->whereIn('a.account_type', ['income', 'expense'])->where('l.is_closing', false)->groupBy('l.entry_date')
            ->selectRaw("l.entry_date as day, sum(case when {$fee} then l.credit - l.debit else 0 end) as fees, sum(case when a.account_type = 'income' and not {$fee} then l.credit - l.debit else 0 end) as income, sum(case when a.account_type = 'expense' and a.code not in ({$pay}) then l.debit - l.credit else 0 end) as costs")->get();

        foreach ($books as $r) {
            foreach (['fees', 'income', 'costs'] as $k) {
                $put($r->day, $k, $r->{$k});
            }
        }

        foreach (self::given($business, $from, $until, $place)->groupBy('l.entry_date')->selectRaw('l.entry_date as day, sum(l.debit - l.credit) as n')->get() as $r) {
            $put($r->day, 'pay', $r->n);
        }

        ksort($days);

        return array_values(array_map(fn (string $day, array $r) => ['day' => $day, 'left' => self::left($r)] + $r, array_keys($days), $days));
    }

    /** @param list<array<string, int|string>> $rows @return array<string, int> */
    public static function total(array $rows): array
    {
        return array_map(intval(...), array_combine(array_keys(self::EMPTY), array_map(fn (string $k) => array_sum(array_column($rows, $k)), array_keys(self::EMPTY))));
    }

    /** By kind of visit: how many were seen, how many paid, how much. @return array<string, array{patients: int, untaken: int, paid: int, free: int, gross: int, less: int, fees: int}> */
    public static function kinds(Business $business, string $from, string $until, ?string $place = null): array
    {
        $out = array_fill_keys(ChamberFeeRate::KINDS, ['patients' => 0, 'untaken' => 0, 'paid' => 0, 'free' => 0, 'gross' => 0, 'less' => 0, 'fees' => 0]);

        foreach (self::visits($business, $from, $until, $place) as $r) {
            $out[$r->kind]['patients'] += (int) $r->n;
            $out[$r->kind]['untaken'] += (int) $r->untaken;
        }

        foreach (self::taken($business, $from, $until, $place) as $r) {
            foreach (['paid', 'free', 'gross', 'less', 'fees'] as $k) {
                $out[$r->kind][$k] += (int) $r->{$k};
            }
        }

        return $out;
    }

    /** Where the money of the fees went. @return array<string, int> name of the account => paisa */
    public static function places(Business $business, string $from, string $until, ?string $place = null): array
    {
        return self::named(self::lines($business, $from, $until, $place)->where('a.code', '!=', ChamberFeeType::INCOME)->whereExists(fn ($q) => $q->selectRaw('1')->from('ledger_lines as f')->join('accounts as fa', 'fa.id', '=', 'f.account_id')->whereColumn('f.entry_id', 'l.entry_id')->where('fa.code', ChamberFeeType::INCOME))
            ->where('l.is_closing', false)->where('a.account_type', '!=', 'equity'), 'l.debit - l.credit');
    }

    /** Income that is no fee, by heading. @return array<string, int> */
    public static function otherIncome(Business $business, string $from, string $until, ?string $place = null): array
    {
        return self::named(self::lines($business, $from, $until, $place)->where('a.account_type', 'income')->where('a.code', '!=', ChamberFeeType::INCOME)->where('l.is_closing', false), 'l.credit - l.debit');
    }

    /** Costs by heading, without pay. @return array<string, int> */
    public static function costs(Business $business, string $from, string $until, ?string $place = null): array
    {
        return self::named(self::lines($business, $from, $until, $place)->where('a.account_type', 'expense')->whereNotIn('a.code', CostFigures::PAY)->where('l.is_closing', false), 'l.debit - l.credit');
    }

    /** Fees of today and of this month out of the ledger, for the first page. @return array{today: int, month: int} */
    public static function now(Business $business): array
    {
        $today = CarbonImmutable::now('Asia/Dhaka');
        $row = self::lines($business, $today->startOfMonth()->toDateString(), $today->toDateString())->where('a.code', ChamberFeeType::INCOME)->where('l.is_closing', false)
            ->selectRaw('coalesce(sum(l.credit - l.debit), 0) as month, coalesce(sum(case when l.entry_date = ? then l.credit - l.debit else 0 end), 0) as today', [$today->toDateString()])->first();

        return ['today' => (int) $row->today, 'month' => (int) $row->month];
    }

    // ---------------------------------------------------------------- steps

    /** Who was seen, by day and kind: the kind that was paid for, else the one of the serial. */
    private static function visits(Business $business, string $from, string $until, ?string $place): Collection
    {
        return DB::table('chamber_serials as s')->leftJoin('chamber_fees as f', fn ($j) => $j->on('f.serial_id', '=', 's.id')->whereNull('f.undone_at'))->where('s.business_id', $business->getKey())->where('s.state', 'done')->whereBetween('s.day', [$from, $until])->when($place !== null, fn (Builder $q) => $place === self::NONE ? $q->whereNull('s.place_id') : $q->where('s.place_id', $place))
            ->groupByRaw('s.day, coalesce(f.kind, s.kind)')->selectRaw('s.day, coalesce(f.kind, s.kind) as kind, count(*) as n, sum(case when f.id is null then 1 else 0 end) as untaken')->get();
    }

    /** Fees that stand, by the day of the money and kind. */
    private static function taken(Business $business, string $from, string $until, ?string $place): Collection
    {
        return DB::table('chamber_fees as f')->where('f.business_id', $business->getKey())->whereNull('f.undone_at')->whereBetween('f.day', [$from, $until])
            ->when($place !== null, fn (Builder $q) => $q->whereExists(fn (Builder $x) => $x->selectRaw('1')->from('chamber_serials as fs')->whereColumn('fs.id', 'f.serial_id')->when($place === self::NONE, fn (Builder $w) => $w->whereNull('fs.place_id'), fn (Builder $w) => $w->where('fs.place_id', $place))))->groupBy('f.day', 'f.kind')
            ->selectRaw('f.day, f.kind, sum(case when f.paid_paisa > 0 then 1 else 0 end) as paid, sum(case when f.paid_paisa = 0 then 1 else 0 end) as free, sum(f.gross_paisa) as gross, sum(f.less_paisa) as less, sum(f.paid_paisa) as fees')->get();
    }

    /** Pay that was given: what touched the money of the staff together with cash, bank or wallet. A month that is only written gives nothing yet. */
    private static function given(Business $business, string $from, string $until, ?string $place): Builder
    {
        return self::lines($business, $from, $until, $place)->whereIn('a.code', [...self::STAFF, ...CostFigures::PAY])->where('l.is_closing', false)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('ledger_lines as m')->join('accounts as ma', 'ma.id', '=', 'm.account_id')->whereColumn('m.entry_id', 'l.entry_id')->where('ma.is_payment_account', true));
    }

    private static function lines(Business $business, string $from, string $until, ?string $place = null): Builder
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business->getKey())->whereBetween('l.entry_date', [$from, $until])
            ->when($place !== null, fn (Builder $q) => $place === self::NONE ? $q->whereRaw(self::AT.' is null') : $q->whereRaw(self::AT.' = ?::uuid', [$place]));
    }

    /** @return array<string, int> */
    private static function named(Builder $lines, string $sum): array
    {
        $name = app()->getLocale() === 'en' ? 'a.name_en' : 'a.name_bn';

        return $lines->groupByRaw('a.id, a.code, '.$name)->orderBy('a.code')->selectRaw("coalesce({$name}, a.name_bn) as name, sum({$sum}) as n")->when($name !== 'a.name_bn', fn ($q) => $q->groupBy('a.name_bn'))->get()->reduce(function (array $out, object $r) {
            (int) $r->n !== 0 && $out[(string) $r->name] = ($out[(string) $r->name] ?? 0) + (int) $r->n;

            return $out;
        }, []);
    }

    /** @param array<string, int> $r */
    private static function left(array $r): int
    {
        return $r['fees'] + $r['income'] - $r['costs'] - $r['pay'];
    }

    /** @param list<string> $codes of our own, never from a form */
    private static function codes(array $codes): string
    {
        return "'".implode("', '", $codes)."'";
    }
}
