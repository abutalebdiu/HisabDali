<?php

namespace App\Modules\ServiceOffices\Tests;

use App\Models\Voucher;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBills\Models\ServiceBillPayment;
use App\Modules\ServiceBills\Support\BillException;
use App\Modules\ServiceBills\Support\Bills;
use App\Modules\ServiceBooks\Support\JobBooks;
use App\Modules\ServiceChanges\Support\Cancels;
use App\Modules\ServiceOffices\Models\OfficePayment;
use App\Modules\ServiceOffices\Models\OfficeTerm;
use App\Modules\ServiceOffices\Models\ServiceOffice;
use App\Modules\ServiceOffices\Support\OfficeException;
use App\Modules\ServiceOffices\Support\OfficeMonthly;
use App\Modules\ServiceOffices\Support\OfficePays;
use App\Modules\ServiceOffices\Support\Offices;
use App\Support\Business\BusinessSetup;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.16 The account of a month, money for several bills at once, paying monthly, and into the own books. Added by hand (batch 48). */
class OfficeMoneyTest extends TestCase
{
    use OfficeTestSetup;
    use RefreshDatabase;

    /** Three bills at কুল কেয়ার, ৳500, ৳1,000 and ৳1,500, a minute apart; the second at the second place. @return list<ServiceBill> */
    private function three(): array
    {
        $bills = [];

        foreach ([['11-13', 1], ['14-16', 2], ['16-18', 3]] as $i => [$slot, $n]) {
            $this->travel(1)->minutes();
            $bills[] = $this->done($this->begun(['slot' => $slot, 'quantity' => (string) $n], $i === 1 ? $this->second : null));
        }

        return $bills;
    }

    private function left(ServiceBill $bill): int
    {
        return $bill->refresh()->left();
    }

    public function test_money_for_several_bills_goes_to_the_oldest_first_and_comes_back_as_one(): void
    {
        $bills = $this->three();
        $this->asProvider();
        $this->get(route('panel.service_offices.index'))->assertOk()->assertSee('আলো ট্রেডিং')->assertSee('৳৩,০০০');
        $this->get(route('panel.service_offices.show', $this->office))->assertOk()->assertSee('টাকা পেয়েছি');
        $form = ['amount' => '১,২০০.৫০', 'method' => 'bkash', 'reference' => 'TX9', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.service_offices.take', $this->office), $form)->assertSessionHasNoErrors();
        // Pressed twice: once.
        $this->post(route('panel.service_offices.take', $this->office), $form)->assertSessionHasNoErrors();
        $payment = OfficePayment::query()->sole();
        // 500 + 700.50 of the second; 299.50 of it and all of the third stay open.
        $this->assertSame([0, 29950, 150000], array_map($this->left(...), $bills));
        $this->assertSame([50000, 70050], ServiceBillPayment::query()->orderBy('amount_paisa')->pluck('amount_paisa')->all());
        $this->assertMatchesRegularExpression('/^OM-26-\d{6}$/', $payment->number);
        $this->assertStringContainsString('৳১,২০০.৫০', $this->news($this->boss, 'service.for_buyer')[0]);
        $this->get(route('panel.service_offices.receipt', [$this->office, $payment]))->assertOk()->assertSee($payment->number)->assertSee('৳৭০০.৫০');

        // One share alone cannot be undone, nor more taken than is left.
        $share = ServiceBillPayment::query()->first();
        $this->assertThrows(fn () => Bills::undo($share, 'ভুল', null), BillException::class);
        $this->post(route('panel.service_offices.take', $this->office), ['amount' => '1799.51', 'form_key' => (string) Str::uuid()] + $form)->assertSessionHasErrors('amount');
        $this->post(route('panel.service_offices.undo', [$this->office, $payment]), [])->assertSessionHasErrors('why');
        $this->post(route('panel.service_offices.undo', [$this->office, $payment]), ['why' => 'ভুল অফিস'])->assertSessionHasNoErrors();
        $this->assertSame([50000, 100000, 150000], array_map($this->left(...), $bills));
        $this->assertSame(2, ServiceBillPayment::query()->whereNotNull('undone_at')->count());
        OfficePays::undo((string) $this->cool->business_id, (string) $payment->id, 'আবার', (string) $this->cool->business->owner_id);
        $this->assertSame([50000, 100000, 150000], array_map($this->left(...), $bills));

        // Another provider has no such office.
        $this->asProvider($this->cold);
        $this->get(route('panel.service_offices.index'))->assertOk()->assertDontSee('আলো ট্রেডিং');
        $this->get(route('panel.service_offices.show', $this->office))->assertNotFound();
        $this->post(route('panel.service_offices.take', $this->office), $form)->assertNotFound();
        $this->assertThrows(fn () => OfficePays::take((string) $this->cold->business_id, $this->office, 'cash', 100, null, (string) Str::uuid(), (string) $this->boss->id), OfficeException::class);
    }

    public function test_the_books_of_the_provider_hold_every_share(): void
    {
        $this->seed([UnitSeeder::class, ProductCategorySeeder::class]);
        $bills = $this->three();
        $payment = OfficePays::take((string) $this->cool->business_id, $this->office, 'cash', 60000, null, (string) Str::uuid(), (string) $this->cool->business->owner_id);
        JobBooks::run();
        $sum = fn (string $type) => (int) Voucher::withoutGlobalScope('business')->where('business_id', $this->cool->business_id)->where('voucher_type', $type)->where('status', 'posted')->sum('total_paisa');
        $this->assertSame(300000, $sum('sale'));
        $taken = $sum('collection') + $sum('receipt');
        $this->assertSame(60000, $taken, implode(', ', Voucher::withoutGlobalScope('business')->where('business_id', $this->cool->business_id)->pluck('voucher_type')->unique()->all()));
        $this->assertSame(0, $this->left($bills[0]));
        OfficePays::undo((string) $this->cool->business_id, (string) $payment->id, 'ভুল', (string) $this->cool->business->owner_id);
        JobBooks::run();
        $this->assertSame(0, $sum('collection') + $sum('receipt'));
    }

    public function test_the_account_of_the_month_adds_up_on_page_paper_and_excel(): void
    {
        Offices::update($this->boss, $this->office, ['bin' => '001234567-0101']);
        $bills = $this->three();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-01 09:00', 'Asia/Dhaka'));
        $this->done($this->begun(['day' => '2027-01-02']));
        OfficePays::take((string) $this->cool->business_id, $this->office, 'cash', 60000, null, (string) Str::uuid(), (string) $this->cool->business->owner_id);
        $this->asBuyer($this->boss);
        $url = fn (array $q = [], string $what = 'bills') => route('account.service_offices.'.$what, [$this->office] + $q);
        // December: ৳3,000, paid ৳600, owed ৳2,400; January alone ৳500.
        $this->get($url(['month' => '2026-12']))->assertOk()->assertSeeInOrder(['মোট বিল', '৳৩,০০০', 'দেওয়া হয়েছে', '৳৬০০', 'বাকি', '৳২,৪০০']);
        $this->get($url())->assertOk()->assertSeeInOrder(['জানুয়ারি ২০২৭', 'মোট বিল', '৳৫০০']);
        $this->get($url(['month' => '2026-12', 'place' => $this->second->id]))->assertOk()->assertSeeInOrder(['মোট বিল', '৳১,০০০']);
        $this->get($url(['month' => 'all', 'open' => '1']))->assertOk()->assertDontSee(\App\Support\Display::digits($bills[0]->number));
        $this->get($url(['month' => ['x'], 'place' => 'x', 'person' => ['y']]))->assertOk();
        $this->get($url(['month' => '2026-12'], 'bills.print'))->assertOk()->assertSee('BIN 001234567-0101')->assertSee('৳২,৪০০')->assertDontSee('1755000001');
        $file = $this->get($url(['month' => '2026-12'], 'bills.excel'))->assertOk();
        $this->assertStringContainsString('office_bills_2026-12.xlsx', (string) $file->headers->get('Content-Disposition'));
        $this->get(route('account.service_offices.bill', [$this->office, $bills[0]]))->assertOk()->assertSee('আলো ট্রেডিং');
        $this->get(route('account.service_offices.receipt', [$this->office, OfficePayment::query()->sole()]))->assertOk();
    }

    public function test_paying_monthly_needs_the_paper_and_the_yes_of_both(): void
    {
        $first = $this->done($this->begun());
        $id = (string) $this->cool->business_id;
        $this->asProvider();
        $this->post(route('panel.service_offices.monthly', $this->office), ['limit' => '1000', 'pay_day' => '7'])->assertSessionHasErrors('limit');
        $this->office->forceFill(['paper_state' => 'passed'])->save();
        $this->post(route('panel.service_offices.monthly', $this->office), ['limit' => '', 'pay_day' => '30'])->assertSessionHasErrors(['limit', 'pay_day']);
        $this->post(route('panel.service_offices.monthly', $this->office), ['limit' => '১,২০০', 'pay_day' => '৭'])->assertSessionHasNoErrors();
        // Offered is not agreed.
        $this->assertNull($this->done($this->begun(['slot' => '14-16']))->refresh()->pay_by);

        $this->asBuyer($this->head)->post(route('account.service_offices.monthly.agree', [$this->office, $id]), ['seen' => '120000-7'])->assertForbidden();
        $this->asBuyer($this->boss)->get(route('account.service_offices.bills', $this->office))->assertOk()->assertSee('৳১,২০০');
        $this->post(route('account.service_offices.monthly.agree', [$this->office, $id]), ['seen' => '900000-7'])->assertSessionHasErrors('office');
        $this->post(route('account.service_offices.monthly.agree', [$this->office, $id]), ['seen' => '120000-7'])->assertSessionHasNoErrors();
        $this->assertSame('on', OfficeTerm::query()->sole()->state);

        // ৳500 and ৳500 fit into ৳1,200, the third does not; the first was made before.
        $on = [$this->done($this->begun(['slot' => '16-18'])), $this->done($this->begun(['slot' => '18-20'])), $this->done($this->begun(['slot' => '09-11']))];
        $this->assertSame([null, '2027-01-07', '2027-01-07', null], array_map(fn (ServiceBill $b) => $b->refresh()->pay_by?->toDateString(), [$first, ...$on]));

        $before = $this->heard($this->boss, 'service.for_buyer');
        $this->assertSame(0, OfficeMonthly::remind());
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-04 09:40', 'Asia/Dhaka'));
        $this->assertSame([1, 0], [OfficeMonthly::remind(), OfficeMonthly::remind()]);
        $this->assertSame($before + 1, $this->heard($this->boss, 'service.for_buyer'));
        $this->assertSame('০৭-০১-২০২৭ তারিখে কুল কেয়ার-কে দিতে হবে', $this->news($this->boss, 'service.for_buyer')[0]);
        $this->assertStringContainsString('৳১,০০০', $this->news($this->boss, 'service.for_buyer')[1]);

        $this->asProvider();
        $this->post(route('panel.service_offices.monthly_stop', $this->office))->assertSessionHasNoErrors();
        $this->assertSame(['off', '2027-01-07'], [OfficeTerm::query()->sole()->state, $on[0]->refresh()->pay_by->toDateString()]);
    }

    public function test_the_charge_of_a_late_cancel_of_an_office_does_not_stop_the_person(): void
    {
        $b = $this->wanted($this->boss);
        \Illuminate\Support\Facades\DB::transaction(function () use ($b) {
            $b->forceFill(['state' => 'cancelled', 'closed_at' => now(), 'closed_by' => 'buyer'])->save();
            Bills::cancelled($b, 20000);
        });
        $this->assertCount(0, Cancels::owedBy((string) $this->boss->id));
        $this->booking(['slot' => '14-16'], $this->boss);
        $this->expectException(\App\Modules\ServiceBookings\Support\BookingException::class);
        $this->wanted($this->boss, ['slot' => '16-18']);
    }

    public function test_a_paid_bill_goes_into_the_own_books_by_one_press(): void
    {
        $shop = BusinessSetup::create($this->boss, ['name' => 'আলো ট্রেডিং হাউস', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $bill = $this->done($this->begun());
        $write = fn () => $this->post(route('account.service_offices.bills.write', [$this->office, $bill]));
        $this->asBuyer($this->boss);
        $write()->assertSessionHasErrors('office');
        $this->put(route('account.service_offices.update', $this->office), ['name' => 'আলো ট্রেডিং', 'kind' => 'office', 'approval' => 'always', 'contact_user_id' => $this->boss->id, 'business_id' => $this->cool->business_id])->assertSessionHasErrors('business_id');
        $this->put(route('account.service_offices.update', $this->office), ['name' => 'আলো ট্রেডিং', 'kind' => 'office', 'approval' => 'always', 'contact_user_id' => $this->boss->id, 'business_id' => $shop->id])->assertSessionHasNoErrors();
        // Not paid yet: nothing is written.
        $write()->assertSessionHasErrors('office');
        Bills::take($bill, 'cash', 50000, null, (string) Str::uuid(), null);
        $of = fn () => Voucher::withoutGlobalScope('business')->where('business_id', $shop->id)->where('voucher_type', 'expense')->get();
        $this->assertCount(0, $of());
        $write()->assertSessionHasNoErrors();
        $write()->assertSessionHasNoErrors();
        $this->assertSame([50000], $of()->pluck('total_paisa')->map(intval(...))->all());
        $this->get(route('account.service_offices.bills', $this->office))->assertOk()->assertSee('খরচে লেখা আছে');

        // Taken back there: it can be written again.
        \App\Modules\BuyerEntries\Support\BuyerBooks::run((string) $shop->id, (string) $this->boss->id, fn () => Vouchers::reverse($of()->first(), 'ভুল হয়েছিল লেখা', (string) $this->boss->id));
        $write()->assertSessionHasNoErrors();
        $this->assertSame(1, $of()->where('status', 'posted')->count());
    }

    /** BN-62: the provider undoes the money after the office wrote the bill into its books (batch 51). */
    public function test_a_bill_that_changed_later_is_told_and_put_right_by_one_press(): void
    {
        $shop = BusinessSetup::create($this->boss, ['name' => 'আলো ট্রেডিং হাউস', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $this->office->forceFill(['business_id' => $shop->id])->save();
        $bill = $this->done($this->begun());
        $payment = Bills::take($bill, 'cash', 50000, null, (string) Str::uuid(), null);
        $this->asBuyer($this->boss)->post(route('account.service_offices.bills.write', [$this->office, $bill]))->assertSessionHasNoErrors();
        $posted = fn () => Voucher::withoutGlobalScope('business')->where('business_id', $shop->id)->where('voucher_type', 'expense')->where('status', 'posted')->pluck('total_paisa')->map(intval(...))->all();
        $page = fn () => $this->asBuyer($this->boss)->get(route('account.service_offices.bills', $this->office))->assertOk();
        $right = fn (int|string $seen) => $this->post(route('account.service_offices.bills.right', [$this->office, $bill]), ['seen' => (string) $seen]);
        $page()->assertDontSee('আপনার খাতার সাথে মিলছে না');

        Bills::undo($payment, 'ভুল টাকা', null);
        // Told, and nothing moved by itself.
        $news = \Illuminate\Support\Facades\DB::table('notifications')->where('user_id', $this->boss->id)->where('title', 'like', '%খাতার খরচ মিলছে না%')->sole();
        $this->assertStringContainsString('৳৫০০', $news->body);
        $this->assertSame([50000], $posted());
        $page()->assertSee('আপনার খাতার সাথে মিলছে না')->assertSee('খরচটা খাতা থেকে বাদ দিন');

        // Less was taken this time: the expense becomes that sum, once.
        Bills::take($bill->refresh(), 'cash', 42050, null, (string) Str::uuid(), null);
        $page()->assertSee('৳৪২০.৫০');
        $right(0)->assertSessionHasErrors('office');
        $right('৪২০')->assertSessionHasErrors('office');
        $this->asBuyer($this->clerk)->post(route('account.service_offices.bills.right', [$this->office, $bill]), ['seen' => '42050'])->assertForbidden();
        $this->asBuyer($this->boss);
        $right(42050)->assertSessionHasNoErrors();
        $right(42050)->assertSessionHasNoErrors();
        $this->assertSame([42050], $posted());
        $page()->assertDontSee('আপনার খাতার সাথে মিলছে না');

        // All of it undone: out of the books, and it can be written again when it is paid.
        Bills::undo(ServiceBillPayment::query()->whereNull('undone_at')->sole(), 'ভুল', null);
        $right(0)->assertSessionHasNoErrors();
        $this->assertSame([], $posted());
        $balance = (int) \Illuminate\Support\Facades\DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $shop->id)->where('a.account_type', 'expense')->selectRaw('coalesce(sum(l.debit - l.credit), 0) as n')->value('n');
        $this->assertSame(0, $balance);
        Bills::take($bill->refresh(), 'cash', 50000, null, (string) Str::uuid(), null);
        $this->post(route('account.service_offices.bills.write', [$this->office, $bill]))->assertSessionHasNoErrors();
        $this->assertSame([50000], $posted());
    }

    /** The business puts the expense right on its own page (another heading or day): it is still the expense of this bill and is not offered a second time (batch 51). */
    public function test_an_expense_corrected_in_the_own_books_is_not_written_twice(): void
    {
        $shop = BusinessSetup::create($this->boss, ['name' => 'আলো ট্রেডিং হাউস', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $this->office->forceFill(['business_id' => $shop->id])->save();
        $bill = $this->done($this->begun());
        $payment = Bills::take($bill, 'cash', 50000, null, (string) Str::uuid(), null);
        $write = fn () => $this->asBuyer($this->boss)->post(route('account.service_offices.bills.write', [$this->office, $bill]));
        $write()->assertSessionHasNoErrors();
        $posted = fn () => Voucher::withoutGlobalScope('business')->where('business_id', $shop->id)->where('voucher_type', 'expense')->where('status', 'posted')->get();
        $old = $posted()->sole();
        \App\Modules\BuyerEntries\Support\BuyerBooks::run((string) $shop->id, (string) $this->boss->id, function () use ($old) {
            $lines = $old->lines()->withoutGlobalScope('business')->get();
            [$header, $lines] = \App\Modules\IncomeExpense\Support\CategoryVouchers::build('expense', ['voucher_date' => $old->voucher_date->toDateString(), 'notes' => 'এসি ঠিক করা', 'lines' => [['account_id' => $lines->firstWhere('line_kind', 'account')->account_id, 'amount_paisa' => 50000]], 'payments' => [['account_id' => $lines->firstWhere('line_kind', 'payment')->account_id, 'amount_paisa' => 50000]]]);

            return Vouchers::correct($old, 'নোট ঠিক করলাম', $header, $lines, (string) $this->boss->id);
        });
        $write()->assertSessionHasNoErrors();
        $this->assertSame([50000], $posted()->pluck('total_paisa')->map(intval(...))->all());

        // The provider undoes the money: the corrected expense goes, and only that one.
        Bills::undo($payment, 'ভুল টাকা', null);
        $this->asBuyer($this->boss)->post(route('account.service_offices.bills.right', [$this->office, $bill]), ['seen' => '0'])->assertSessionHasNoErrors();
        $this->assertCount(0, $posted());
    }
}
