<?php

namespace App\Modules\CoopLoans\Support;

use App\Models\Voucher;
use App\Modules\CoopLoans\Models\CoopLoan;
use App\Modules\CoopLoans\Models\CoopLoanLet;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\Loans\Support\LoanSchedule;
use App\Modules\Loans\Support\LoanSettings;
use App\Modules\Operations\Support\ScheduleRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M49.03 How loans of members stand, read from the ledger every time: what is
 * left of the loan (1120) and of the service charge, and which instalment is
 * paid, due or late. Money covers the oldest instalment first. Three queries
 * for any number of loans. Added by hand (batch 30).
 */
final class LoanFigures
{
    /** Service charge of members' loans (SystemAccounts). */
    public const CHARGE = '4976';

    /**
     * @param  iterable<CoopLoan>  $loans  paid out; with the relation loan
     * @param  string|null  $until  as it stood on that day; default today
     * @return array<string, array{undone: bool, loan_left: int, charge_left: int, left: int, back: int, charge_got: int, charge_off: int, loan_off: int, total: int, paid: int, rows: list<array{no: int, day: string, amount: int, paid: int, left: int, state: string}>, due: int, late: int, late_days: int, next: ?array{no: int, day: string, amount: int, paid: int, left: int, state: string}}> by id
     */
    public static function of(iterable $loans, ?string $until = null): array
    {
        $loans = Collection::make($loans)->filter(fn (CoopLoan $l) => $l->loan !== null);

        if ($loans->isEmpty()) {
            return [];
        }

        $day = $until ?? CoopSettings::today();
        $given = LoanSettings::accountCode('lending');
        $books = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->whereIn('l.business_id', $loans->pluck('business_id')->unique())->whereIn('l.operation_id', $loans->pluck('loan.operation_id'))
            ->whereIn('a.code', [$given, self::CHARGE])->when($until !== null, fn ($q) => $q->where('l.entry_date', '<=', $until))
            ->groupBy('l.operation_id', 'a.code')->selectRaw('l.operation_id, a.code, SUM(l.debit) - SUM(l.credit) AS n')->get()->groupBy('operation_id')->map(fn ($rows) => $rows->pluck('n', 'code')->map(fn ($n) => (int) $n));
        $lets = CoopLoanLet::query()->withoutGlobalScope('business')->standing()->whereIn('coop_loan_id', $loans->map(fn (CoopLoan $l) => $l->getKey()))->when($until !== null, fn ($q) => $q->where('day', '<=', $until))
            ->groupBy('coop_loan_id', 'kind')->selectRaw('coop_loan_id, kind, SUM(paisa) AS n')->toBase()->get()->groupBy('coop_loan_id')->map(fn ($rows) => $rows->pluck('n', 'kind')->map(fn ($n) => (int) $n));
        $stands = DB::table('vouchers')->whereIn('id', $loans->pluck('loan.first_voucher_id'))->where('status', Voucher::POSTED)->pluck('id')->flip();
        $out = [];

        foreach ($loans as $loan) {
            $mine = $books[$loan->loan->operation_id] ?? collect();
            $off = $lets[(string) $loan->getKey()] ?? collect();
            $undone = ! isset($stands[$loan->loan->first_voucher_id]);
            $left = $undone ? 0 : max(0, (int) ($mine[$given] ?? 0));
            $got = -1 * (int) ($mine[self::CHARGE] ?? 0);
            $chargeOff = (int) ($off[CoopLoanLet::CHARGE] ?? 0);
            $chargeLeft = $undone || $left === 0 ? 0 : max(0, $loan->charge_paisa - $got - $chargeOff);
            $total = $undone ? 0 : $loan->totalPaisa() - $chargeOff;
            $paid = $undone ? 0 : $total - $left - $chargeLeft;
            $rows = $undone ? [] : self::rows($loan, $total, $paid, $day);
            $due = array_filter($rows, fn (array $r) => $r['left'] > 0 && $r['day'] <= $day);
            $late = array_filter($due, fn (array $r) => $r['day'] < $day);
            $out[(string) $loan->getKey()] = [
                'undone' => $undone, 'loan_left' => $left, 'charge_left' => $chargeLeft, 'left' => $left + $chargeLeft, 'back' => $undone ? 0 : $loan->amount_paisa - $left - (int) ($off[CoopLoanLet::LOAN] ?? 0), 'charge_got' => $got, 'charge_off' => $chargeOff, 'loan_off' => (int) ($off[CoopLoanLet::LOAN] ?? 0),
                'total' => $total, 'paid' => $paid, 'rows' => $rows, 'due' => array_sum(array_column($due, 'left')), 'late' => array_sum(array_column($late, 'left')),
                'late_days' => $late === [] ? 0 : (int) CarbonImmutable::parse(reset($late)['day'])->diffInDays($day), 'next' => collect($rows)->first(fn (array $r) => $r['left'] > 0),
            ];
        }

        return $out;
    }

    /** @return array<string, mixed> of one loan */
    public static function one(CoopLoan $loan, ?string $until = null): array
    {
        return self::of([$loan], $until)[(string) $loan->getKey()];
    }

    /** Days of the plan with what each asks for; less when a part of the charge was let off, so the last ones can fall away. @return list<array{no: int, day: string, amount: int, paid: int, left: int, state: string}> */
    private static function rows(CoopLoan $loan, int $total, int $paid, string $day): array
    {
        $plan = $loan->loan;

        if (! $plan->hasPlan()) {
            return [];
        }

        $first = $plan->first_due_on->toDateString();
        $rows = [];

        foreach (ScheduleRules::dates(LoanSchedule::rule((string) $plan->plan_freq, (int) $plan->instalment_count), $first, null, $first, '9999-12-31', null, (int) $plan->instalment_count) as $i => $on) {
            $amount = min((int) $plan->instalment_paisa, $total);
            $total -= $amount;

            if ($amount <= 0) {
                break;
            }

            $in = min($amount, max(0, $paid));
            $paid -= $in;
            $rows[] = ['no' => $i + 1, 'day' => $on, 'amount' => $amount, 'paid' => $in, 'left' => $amount - $in, 'state' => match (true) {
                $in >= $amount => 'paid', $on < $day => 'late', $on === $day => 'today', $in > 0 => 'part', default => 'later'
            }];
        }

        return $rows;
    }
}
