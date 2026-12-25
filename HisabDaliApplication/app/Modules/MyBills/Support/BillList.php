<?php

namespace App\Modules\MyBills\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Loans\Models\Loan;
use App\Modules\Loans\Support\LoanSchedule;
use App\Modules\Loans\Support\LoanSettings;
use App\Modules\RecurringBills\Models\RecurringBill;
use App\Modules\RecurringBills\Models\RecurringBillRun;
use App\Modules\RecurringBills\Support\BillDates;
use App\Modules\RecurringBills\Support\Bills;
use App\Modules\RecurringBills\Support\BillScheduler;
use App\Modules\RecurringBills\Support\BillSettings;
use Carbon\CarbonImmutable;

/**
 * M56.01 What is to pay until a day: bills that are made (runs of M13.13),
 * bills that come, and the instalments of loans written in M13.11, which are
 * paid on the page of the loan. It writes nothing but the state of a run
 * (Bills::sync). Added by hand (batch 34).
 */
final class BillList
{
    /**
     * Late ones first, then by day.
     *
     * @return list<object{what: string, bill: ?RecurringBill, run: ?RecurringBillRun, loan: ?Loan, title: string, kind: string, day: string, paisa: ?int, about: bool, late: bool, url: string}>
     */
    public static function until(Business $business, string $until, bool $loans): array
    {
        $today = BillSettings::today();
        $rows = [];
        self::undone($business, $today);

        foreach (RecurringBillRun::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->open()->where('last_date', '<=', $until)->with('bill')->orderBy('last_date')->limit(200)->get() as $run) {
            Bills::sync($run, null, $today);

            if ($run->isOpen()) {
                $guess = $run->meta['estimated_paisa'] ?? $run->bill?->estimated_paisa;
                $day = $run->last_date->toDateString();
                $rows[] = (object) ['what' => 'run', 'bill' => $run->bill, 'run' => $run, 'loan' => null, 'title' => (string) $run->name, 'kind' => (string) $run->bill?->bill_kind, 'day' => $day, 'paisa' => $run->openPaisa() ?? ($guess === null ? null : (int) $guess), 'about' => $run->amount_paisa === null, 'late' => $day < $today, 'url' => route('panel.my_bills.show', $run->recurring_bill_id)];
            }
        }

        $bills = RecurringBill::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->active()->orderBy('name')->get()->keyBy(fn (RecurringBill $b) => (string) $b->getKey());

        foreach (self::next($bills->all(), $until) as $id => $days) {
            $bill = $bills[$id];

            foreach ($days as $day) {
                $last = CarbonImmutable::parse($day)->addDays((int) $bill->due_after_days)->toDateString();
                $last <= $until && $rows[] = (object) ['what' => 'next', 'bill' => $bill, 'run' => null, 'loan' => null, 'title' => (string) $bill->name, 'kind' => (string) $bill->bill_kind, 'day' => $last, 'on' => $day, 'first' => $day === $days[0], 'paisa' => $bill->runAmount() ?? ($bill->estimated_paisa === null ? null : (int) $bill->estimated_paisa), 'about' => ! $bill->isFixed(), 'late' => false, 'url' => route('panel.my_bills.show', $bill)];
            }
        }

        $rows = [...$rows, ...($loans ? self::loans($business, $until, $today) : [])];
        usort($rows, fn (object $a, object $b) => [$a->day, $a->title] <=> [$b->day, $b->title]);

        return $rows;
    }

    /** Days of bills that are not made yet, by the id of the bill. @param iterable<RecurringBill> $bills @return array<string, list<string>> */
    public static function next(iterable $bills, string $until): array
    {
        $bills = collect($bills)->filter(fn (RecurringBill $b) => (bool) $b->active);
        $today = BillSettings::today();
        $last = $bills->isEmpty() ? collect() : RecurringBillRun::query()->withoutGlobalScope('business')->whereIn('recurring_bill_id', $bills->map->getKey()->all())->selectRaw('recurring_bill_id, max(bill_date) as last')->groupBy('recurring_bill_id')->pluck('last', 'recurring_bill_id');
        $out = [];

        foreach ($bills as $bill) {
            $after = $last[$bill->getKey()] ?? null;
            $before = CarbonImmutable::parse($today)->subDay()->toDateString();
            // Not made for a day that is over: the job makes those, or they were left out.
            $after = $after === null ? $before : max($before, substr((string) $after, 0, 10));
            $days = BillDates::between(BillScheduler::schedule($bill), $after, $until, 60);
            $days === [] || $out[(string) $bill->getKey()] = $days;
        }

        return $out;
    }

    /** A payment that was undone on the page of the entry: the bill is to pay again. */
    private static function undone(Business $business, string $today): void
    {
        RecurringBillRun::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', RecurringBillRun::PAID)
            ->whereIn('paid_voucher_id', Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', '!=', Voucher::POSTED)->select('id'))
            ->with('bill')->get()->each(fn (RecurringBillRun $run) => Bills::sync($run, null, $today));
    }

    /** Instalments of money borrowed that are not paid yet. @return list<object> */
    private static function loans(Business $business, string $until, string $today): array
    {
        $rows = [];

        foreach (Loan::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Loan::ACTIVE)->whereNotNull('plan_freq')->get() as $loan) {
            if (! LoanSettings::isTaken((string) $loan->loan_kind)) {
                continue;
            }

            foreach (LoanSchedule::instalments($loan) as $row) {
                $row['state'] !== 'paid' && $row['due_on'] <= $until && $rows[] = (object) ['what' => 'loan', 'bill' => null, 'run' => null, 'loan' => $loan, 'title' => (string) $loan->name, 'kind' => 'loan', 'day' => $row['due_on'], 'paisa' => $row['amount'] - $row['paid'], 'about' => false, 'late' => $row['due_on'] < $today, 'url' => route('panel.loans.show', $loan)];
            }
        }

        return $rows;
    }
}
