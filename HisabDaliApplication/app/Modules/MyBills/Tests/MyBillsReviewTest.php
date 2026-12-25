<?php

namespace App\Modules\MyBills\Tests;

use App\Models\Voucher;
use App\Modules\MyBills\Support\BillList;
use App\Modules\MyBills\Support\MyBills;
use App\Modules\RecurringBills\Models\RecurringBill;
use App\Modules\RecurringBills\Models\RecurringBillRun;
use App\Modules\RecurringBills\Support\BillScheduler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M56.01 Bills of a person that are paid long before their day, or whose day is changed after that. Added by hand (batch 34, review). */
class MyBillsReviewTest extends TestCase
{
    use MySetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMine();
    }

    /** @param array<string, mixed> $with @return array<string, mixed> */
    private function data(array $with = []): array
    {
        return $with + ['name' => 'রাফির স্কুল', 'kind' => 'school', 'amount_kind' => 'fixed', 'paisa' => 1500_00, 'day' => 20, 'remind' => 3, 'frequency' => 'monthly'];
    }

    /** @return list<string> */
    private function days(RecurringBill $bill): array
    {
        return $bill->runs()->orderBy('bill_date')->get()->map(fn (RecurringBillRun $r) => $r->bill_date->toDateString().' '.$r->status)->all();
    }

    private function payEarly(RecurringBill $bill, string $day): void
    {
        $this->post(route('panel.my_bills.early', $bill), ['day' => $day])->assertRedirect(route('panel.my_bills.runs.pay', $run = $bill->runs()->whereDate('bill_date', $day)->sole()));
        $this->post(route('panel.my_bills.runs.pay.store', $run), ['amount' => '1500', 'paid_on' => now('Asia/Dhaka')->toDateString(), 'payment_account_id' => $this->homeAccount('1010')])->assertSessionHasNoErrors();
        $this->assertSame(RecurringBillRun::PAID, $run->refresh()->status);
    }

    public function test_a_new_day_brings_no_second_bill_in_a_month_that_was_paid_ahead(): void
    {
        $bill = MyBills::save($this->home, null, $this->data(), $this->homeUserId);
        $this->payEarly($bill, '2027-01-20');
        MyBills::save($this->home, $bill->refresh(), $this->data(['day' => 25]), $this->homeUserId);
        BillScheduler::run('2027-02-01');
        $this->assertSame(['2027-01-20 paid'], $this->days($bill));
        BillScheduler::run('2027-02-25');
        $this->assertSame(['2027-01-20 paid', '2027-02-25 due'], $this->days($bill));
    }

    public function test_a_new_day_of_a_bill_of_three_months_brings_no_second_one(): void
    {
        $bill = MyBills::save($this->home, null, $this->data(['frequency' => 'quarterly', 'day' => 27]), $this->homeUserId);
        $this->assertSame(['2026-12-27 due'], $this->days($bill));
        MyBills::save($this->home, $bill->refresh(), $this->data(['frequency' => 'quarterly', 'day' => 28]), $this->homeUserId);
        BillScheduler::run('2027-03-28');
        $this->assertSame(['2026-12-27 overdue', '2027-03-28 due'], $this->days($bill));
    }

    public function test_every_bill_of_the_list_can_be_paid_today(): void
    {
        $this->homeClock('2026-12-01 11:00');
        $bill = MyBills::save($this->home, null, $this->data(['day' => 28]), $this->homeUserId);
        $this->payEarly($bill, '2026-12-28');
        // The list goes to the end of the next month, and its first bill has the button.
        $this->assertSame(['2027-01-28'], array_column(BillList::until($this->home, '2027-01-31', false), 'day'));
        $this->payEarly($bill, '2027-01-28');
        $this->assertSame([3000_00, 2], [$this->homeBooks('5190'), Voucher::query()->where('voucher_type', 'expense')->count()]);
    }
}
