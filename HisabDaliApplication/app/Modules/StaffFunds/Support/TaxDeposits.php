<?php

namespace App\Modules\StaffFunds\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Hr\Support\Employees;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\StaffFunds\Models\StaffTaxDeposit;
use App\Modules\StaffFunds\Models\StaffTaxRow;
use App\Modules\StaffMoney\Support\StaffBook;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M79.10 Kept tax handed over: the only writer of staff_tax_deposits, each
 * with its voucher staff_tax_deposit (Dr 2170 / Cr money), for one month of
 * salary, never more than was kept and is still here. The last day follows
 * FundSettings (to be confirmed): two weeks after the month; for June within
 * 7 days when it was kept by the 20th, else the next day. We file nothing
 * with anybody. Added by hand (batch 26).
 */
final class TaxDeposits
{
    /** Kept for a month and not handed over. */
    public static function left(Business $business, string $month): int
    {
        return (int) StaffTaxRow::query()->withoutGlobalScope('business')->standing()->where('business_id', $business->getKey())->where('month', $month)->sum('tax_paisa')
            - (int) StaffTaxDeposit::query()->withoutGlobalScope('business')->standing()->where('business_id', $business->getKey())->where('month', $month)->sum('amount_paisa');
    }

    /**
     * Every month with tax, newest first.
     *
     * @return list<array{month: string, kept: int, given: int, left: int, last_day: string, late: bool}>
     */
    public static function months(Business $business, ?string $incomeYear = null): array
    {
        $span = $incomeYear === null ? null : TaxYears::months($incomeYear);
        $given = StaffTaxDeposit::query()->withoutGlobalScope('business')->standing()->where('business_id', $business->getKey())->groupBy('month')->selectRaw('month, sum(amount_paisa) as n')->toBase()->pluck('n', 'month');
        $today = Employees::today();

        return StaffTaxRow::query()->withoutGlobalScope('business')->standing()->join('pay_runs', 'pay_runs.id', '=', 'staff_tax_rows.pay_run_id')->where('staff_tax_rows.business_id', $business->getKey())
            ->when($span, fn ($q) => $q->whereBetween('staff_tax_rows.month', $span))->groupBy('staff_tax_rows.month')->havingRaw('sum(tax_paisa) > 0')->orderByDesc('staff_tax_rows.month')
            ->selectRaw('staff_tax_rows.month, sum(tax_paisa) as n, max(pay_runs.entry_date) as day')->toBase()->get()
            ->map(function ($r) use ($given, $today) {
                $left = (int) $r->n - (int) ($given[$r->month] ?? 0);
                $last = self::lastDay((string) $r->month, (string) $r->day);

                return ['month' => (string) $r->month, 'kept' => (int) $r->n, 'given' => (int) ($given[$r->month] ?? 0), 'left' => $left, 'last_day' => $last, 'late' => $left > 0 && $last < $today];
            })->all();
    }

    /** @param ?string $keptOn the day it was kept (the day of the entry), for June */
    public static function lastDay(string $month, ?string $keptOn = null): string
    {
        $end = Carbon::parse($month.'-01')->endOfMonth();

        if (! str_ends_with($month, '-06')) {
            return $end->addDays((int) FundSettings::get('deposit_days'))->toDateString();
        }

        $on = $keptOn === null || $keptOn === '' ? $end : Carbon::parse($keptOn);

        return $on->copy()->addDays((int) FundSettings::get($on->day <= (int) FundSettings::get('june_until') && $on->format('Y-m') === $month ? 'june_days' : 'june_late_days'))->toDateString();
    }

    /**
     * @param  array{month: string, amount: int, account_id: string, day: string, challan_no: string, challan_on: string, note: ?string, key: string}  $data
     *
     * @throws StaffFundException|\App\Modules\Vouchers\Support\VoucherException|\App\Modules\Ledger\Support\PostingException account, more_than_left
     */
    public static function add(Business $business, array $data, string $userId): StaffTaxDeposit
    {
        if (! StaffBook::isMoneyAccount((string) $business->getKey(), $data['account_id'])) {
            throw new StaffFundException('account', [], 'account_id');
        }

        return DB::transaction(function () use ($business, $data, $userId) {
            BooksLock::take((string) $business->getKey()); // batch 47: not shared, for a voucher follows
            SalaryKept::holdMonth($business, $data['month']);
            $have = StaffTaxDeposit::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $data['key'])->first();

            if ($have !== null) {
                return $have;
            }

            $left = self::left($business, $data['month']);

            if ($data['amount'] > $left) {
                throw new StaffFundException('more_than_left', ['left' => Money::show(max(0, $left))], 'amount');
            }

            $voucher = Vouchers::create($business, 'staff_tax_deposit', ['voucher_date' => $data['day'], 'notes' => $data['note'], 'meta' => ['month' => $data['month'], 'challan_no' => $data['challan_no'], 'challan_on' => $data['challan_on']]], [
                ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => SystemAccounts::ensure($business, PfBook::code('tax'))->getKey(), 'amount_paisa' => $data['amount']],
                ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $data['account_id'], 'amount_paisa' => $data['amount']],
            ], $userId);
            $row = new StaffTaxDeposit;
            $row->forceFill(['business_id' => $business->getKey(), 'voucher_id' => $voucher->getKey(), 'month' => $data['month'], 'amount_paisa' => $data['amount'], 'challan_no' => $data['challan_no'], 'challan_on' => $data['challan_on'], 'form_key' => $data['key'], 'created_by' => $userId])->save();

            return $row;
        });
    }

    /** Its voucher was reversed (StaffFundKeeper). */
    public static function undone(Voucher $voucher): void
    {
        StaffTaxDeposit::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->whereNull('undone_at')->update(['undone_at' => now()]);
    }
}
