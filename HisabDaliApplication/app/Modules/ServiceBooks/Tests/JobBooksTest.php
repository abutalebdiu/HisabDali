<?php

namespace App\Modules\ServiceBooks\Tests;

use App\Models\Voucher;
use App\Modules\Commission\Models\SellerPayment;
use App\Modules\Commission\Support\SellerPayments;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\Operations\Support\StatusFlow;
use App\Modules\Parties\Models\Party;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceBooks\Models\BookEntry;
use App\Modules\ServiceBooks\Models\JobBook;
use App\Modules\ServiceBooks\Support\BooksSettings;
use App\Modules\ServiceBooks\Support\JobBooks;
use App\Modules\ServiceBooks\Support\ServiceFees;
use App\Modules\ServiceBooks\Support\ServiceMoney;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vat\Models\VatRate;
use App\Modules\Vat\Support\VatBook;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.11 From the booking into the provider's own books: job card, sale, stock, money, HisabDali's fee, to the paisa. Added by hand (batch 23). */
class JobBooksTest extends TestCase
{
    use BooksTestSetup, RefreshDatabase;

    public function test_the_job_card_goes_with_the_booking(): void
    {
        $booking = $this->confirmed();
        $book = $this->book($booking);
        $this->assertSame([JobBook::PLANNED, 'planned', '2026-12-28', 'job_card'], [$book->state, $book->operation->status, $book->operation->starts_on->toDateString(), $book->operation->operation_type]);
        $this->assertStringStartsWith('JC-26-', $book->operation->code);
        $this->assertStringContainsString($booking->number, $book->operation->title);
        $this->assertStringNotContainsString('করিম', $book->operation->title.json_encode($book->operation->fields(), JSON_UNESCAPED_UNICODE));
        JobBooks::confirmed($booking);
        $this->assertSame(1, DB::table('operations')->where('operation_type', 'job_card')->count());

        // Another day, then begun and over.
        $booking->forceFill(['day' => '2026-12-29'])->save();
        JobBooks::confirmed($booking);
        $this->assertSame('2026-12-29', $this->book($booking)->operation->planned_start_on->toDateString());
        $this->travelTo('2026-12-29 06:00:00');
        $booking->forceFill(['state' => ServiceBooking::DONE, 'started_at' => now()->subHour(), 'done_at' => now()])->save();
        JobBooks::done($booking);
        $card = $this->book($booking)->operation;
        $this->assertSame(['completed', '2026-12-29', '2026-12-29'], [$card->status, $card->starts_on->toDateString(), $card->ends_on->toDateString()]);

        // Called off: the card is cancelled; picked and confirmed once more: the same card stands again.
        $this->seed(EntityTypeSeeder::class);
        StatusFlow::flush();
        $this->travelTo('2026-12-27 03:00:00');
        $other = $this->confirmed(['slot' => '14-16']);
        Bookings::callOff((string) $this->cool->business_id, $other->number, $this->asProvider(), 'busy');
        JobBooks::cancelled($other->refresh());
        $this->assertSame([JobBook::CANCELLED, 'cancelled'], [$this->book($other)->state, $this->book($other)->operation->status]);
        $other->forceFill(['state' => ServiceBooking::CONFIRMED])->save();
        JobBooks::confirmed($other);
        $this->assertSame([JobBook::PLANNED, 'planned', null], [$this->book($other)->state, $this->book($other)->operation->status, $this->book($other)->operation->ends_on]);
        $this->assertSame(2, DB::table('operations')->where('operation_type', 'job_card')->count());
    }

    public function test_a_bill_with_parts_a_fee_and_two_payments_is_right_to_the_paisa(): void
    {
        $gas = $this->part('গ্যাস R32', 10, 45050);
        $booking = $this->finished();
        $op = (string) $this->book($booking)->operation_id;
        $bill = $this->bill($booking, [
            ['kind' => 'work', 'unit' => 50000, 'name' => 'এসি ধোয়া'], ['kind' => 'labour', 'unit' => 30033, 'qty' => '1.500', 'amount' => 45050, 'name' => 'বাড়তি মজুরি'], ['kind' => 'visit', 'unit' => 20000],
            ['kind' => 'part', 'unit' => 70000, 'qty' => '2.000', 'item' => (string) $gas->getKey(), 'name' => 'গ্যাস'], ['kind' => 'part', 'unit' => 12345, 'name' => 'তার, বাজার থেকে'], ['kind' => 'fee', 'unit' => 5000],
        ]);
        $this->assertSame(['sale' => ['written'], 'fee' => ['written']], $this->states($booking));
        $sale = $this->book($booking)->entries()->where('kind', 'sale')->sole()->voucher;
        $this->assertSame([267395, 0, 'sale', 'posted', $op, 'system', (string) $this->shop()->owner_id], [$sale->total_paisa, $sale->paid_paisa, $sale->voucher_type, $sale->status, (string) $sale->operation_id, $sale->origin, (string) $sale->created_by]);
        $this->assertSame(['এসি ধোয়া', 'বাড়তি মজুরি', 'লাইন visit', 'গ্যাস', 'তার, বাজার থেকে'], $sale->lines()->withoutGlobalScope('business')->orderBy('line_no')->pluck('description')->all());

        // The service chart: 4010 income of services, 4020 goods; the fee is owed to HisabDali; the gas left the store at its cost.
        $this->assertSame([-115050, -152345, 90100, -5000, 272395], [$this->account('4010', $op), $this->account('4020', $op), $this->account('5010', $op), $this->account('2130'), $this->buyerOwes()]);
        $this->assertSame([8000, 1], [StockService::onHand((string) $gas->getKey()), Party::withoutGlobalScope('business')->where('business_id', $this->cool->business_id)->where('mobile', '+8801755667788')->count()]);
        $this->assertSame(267395 - 90100, ProfitService::totals((string) $this->cool->business_id, '2026-12-01', '2026-12-31')['profit']);
        $this->assertSame([$op => ['income' => 267395, 'cost' => 90100, 'profit' => 177295]], ServiceMoney::results($this->shop(), [$op]));

        $this->take($bill, 200000);
        $this->take($bill, 72395, 'bkash');
        $this->assertSame(['written', 'written'], $this->states($booking)['payment']);
        $this->assertSame([200000, 72395, 0, 0, 'paid'], [$this->account('1010'), $this->account('1030'), $this->buyerOwes(), SalesBook::openOn($sale->refresh()), $bill->state]);

        // Told once more, and the job: nothing twice.
        JobBooks::billed($bill);
        $this->nobody();
        $this->assertSame(0, JobBooks::run()['tried']);
        $this->assertSame([4, 0], [Voucher::withoutGlobalScope('business')->where('business_id', $this->cool->business_id)->count(), $this->buyerOwes()]);
        $this->assertSame(0, (int) DB::table('ledger_lines')->where('business_id', $this->cool->business_id)->selectRaw('sum(debit) - sum(credit) as n')->value('n'));
    }

    public function test_a_payment_undone_goes_back_and_a_let_off_closes_the_sale(): void
    {
        $booking = $this->finished();
        $op = (string) $this->book($booking)->operation_id;
        $bill = $this->bill($booking, [['kind' => 'work', 'unit' => 100000], ['kind' => 'fee', 'unit' => 2000]]);
        $first = $this->take($bill, 60000);
        $first->forceFill(['undone_at' => now(), 'undone_why' => 'ভুল'])->save();
        $bill->forceFill(['paid_paisa' => 0, 'state' => 'due'])->save();
        JobBooks::undone($first);
        JobBooks::undone($first);
        $this->assertSame([['undone'], 0, 102000], [$this->states($booking)['payment'], $this->account('1010'), $this->buyerOwes()]);
        $this->assertSame('reversed', $this->book($booking)->entries()->where('kind', 'payment')->sole()->voucher->status);

        $this->take($bill, 90000, 'nagad');
        $this->let($bill, 7000);
        $this->let($bill, 5000);
        $sale = $this->book($booking)->entries()->where('kind', 'sale')->sole()->voucher;
        // 4970 takes it off the job; the fee of HisabDali stays owed.
        $this->assertSame([['written', 'written'], 12000, 0, 90000, -2000], [$this->states($booking)['let_off'], $this->account('4970', $op), $this->buyerOwes(), $this->account('1031'), $this->account('2130')]);
        $this->assertSame(['income' => 88000, 'cost' => 0, 'profit' => 88000], ServiceMoney::results($this->shop(), [$op])[$op]);
        $this->assertSame([88000, []], [ProfitService::totals((string) $this->cool->business_id, '2026-12-01', '2026-12-31')['profit'], SalesBook::openSales((string) $this->cool->business_id, (string) $sale->party_id) === [] ? [] : [SalesBook::openOn($sale)]]);
    }

    public function test_the_fee_of_buyers_is_taken_off_the_expense_for_hisabdali_and_comes_back_with_it(): void
    {
        $booking = $this->finished();
        $this->bill($booking, [['kind' => 'work', 'unit' => 100000], ['kind' => 'fee', 'unit' => 2500]]);
        $shop = $this->shop();
        $this->assertSame(2500, ServiceFees::held($shop));
        $category = DB::table('accounts')->where('business_id', $shop->getKey())->where('code', '5190')->value('id');
        $pay = (new SellerPayment)->forceFill(['business_id' => $shop->getKey(), 'method' => 'bkash', 'txn_id' => 'ABC123XYZ9', 'amount_paid_paisa' => 12500, 'amount_received_paisa' => 12500, 'paid_on' => '2026-12-27', 'status' => SellerPayment::APPROVED, 'source' => 'seller']);
        $pay->save();
        $voucher = SellerPayments::writeExpense($pay, $shop, (string) $category, (string) BooksSettings::accountId($shop, 'cash'), (string) $shop->owner_id);
        // ৳125 went out: ৳25 was the buyers' fee, ৳100 is the cost of the business.
        $this->assertSame([10000, 0, -12500, 0], [$this->account('5190'), $this->account('2130'), $this->account('1010'), ServiceFees::held($shop)]);
        Vouchers::reverse($voucher, 'ভুল করে লেখা হয়েছিল', (string) $shop->owner_id);
        $this->assertSame([0, -2500, 0], [$this->account('5190'), $this->account('2130'), $this->account('1010')]);

        // A business that never had it: nothing more is written.
        $this->assertSame(0, ServiceFees::held($this->cold->business));
    }

    public function test_too_little_stock_a_closed_day_and_the_choices_of_the_owner(): void
    {
        $gas = $this->part('গ্যাস R32', 1, 40000);
        $booking = $this->finished();
        $bill = $this->bill($booking, [['kind' => 'work', 'unit' => 50000], ['kind' => 'part', 'unit' => 70000, 'qty' => '2.000', 'item' => (string) $gas->getKey(), 'name' => 'গ্যাস']]);
        $this->take($bill, 190000);
        $entry = $this->book($booking)->entries()->where('kind', 'sale')->sole();
        $this->assertSame([['problem:stock'], ['waiting'], 1], [$this->states($booking)['sale'], $this->states($booking)['payment'], $entry->tries]);
        $this->assertSame(['গ্যাস R32', 0, 1000, 'paid'], [$entry->note, Voucher::withoutGlobalScope('business')->where('business_id', $this->cool->business_id)->count(), StockService::onHand((string) $gas->getKey()), $bill->state]);

        // The job tries again ten minutes later; still too little, then half an hour.
        $this->nobody();
        $this->assertSame(0, JobBooks::run()['tried']);
        $this->travel(11)->minutes();
        $this->assertSame(1, JobBooks::run()['tried']);
        $this->assertSame([2, '30'], [$entry->refresh()->tries, (string) (int) round(now()->diffInMinutes($entry->next_try_at))]);

        // Bought meanwhile: written, and the money after it.
        StockService::move($this->shop(), [['item' => $gas, 'store' => Stores::ensureDefault($this->shop()), 'type' => 'adjust_in', 'qty_base' => 3000, 'total_paisa' => 120000]], ['type' => 'test', 'id' => (string) Str::uuid()], '2026-12-27');
        $this->travel(31)->minutes();
        JobBooks::run();
        $this->assertSame([['written'], ['written'], 2000, 0, 80000], [$this->states($booking)['sale'], $this->states($booking)['payment'], StockService::onHand((string) $gas->getKey()), $this->buyerOwes(), $this->account('5010')]);

        // The owner writes it without the stock.
        $second = $this->finished(['slot' => '14-16']);
        $this->bill($second, [['kind' => 'part', 'unit' => 70000, 'qty' => '3.000', 'item' => (string) $gas->getKey(), 'name' => 'গ্যাস']]);
        $this->assertSame(['problem:stock'], $this->states($second)['sale']);
        $this->assertTrue(JobBooks::again($this->shop(), $second, ['without_stock' => true]));
        $this->assertSame([['written'], 2000, 80000, 210000], [$this->states($second)['sale'], StockService::onHand((string) $gas->getKey()), $this->account('5010'), $this->buyerOwes()]);

        // The day is closed: said, and written with today's day when the owner says so.
        $third = $this->finished(['slot' => '16-18']);
        $this->travelTo('2026-12-28 04:00:00');
        $this->shop()->forceFill(['lock_date' => '2026-12-27'])->save();
        $late = $this->bill($third, [['kind' => 'work', 'unit' => 30000]], ['issued_at' => '2026-12-27 10:00:00']);
        $this->assertSame(['problem:period'], $this->states($third)['sale']);
        $this->assertTrue(JobBooks::again($this->shop(), $third, ['today' => true]));
        $this->assertSame('2026-12-28', $this->book($third)->entries()->sole()->voucher->voucher_date->toDateString());
        $this->assertSame('due', $late->refresh()->state);
    }

    public function test_a_sale_taken_out_by_hand_is_never_written_again(): void
    {
        $booking = $this->finished();
        $bill = $this->bill($booking, [['kind' => 'work', 'unit' => 100000]]);
        $sale = $this->book($booking)->entries()->sole()->voucher;
        SalesService::reverseSale($sale, 'নিজে আলাদা লিখেছি', (string) $this->shop()->owner_id);
        $this->assertSame(['taken_out'], $this->states($booking)['sale']);
        $this->take($bill, 100000);
        $this->nobody();
        JobBooks::run();
        $this->assertTrue(JobBooks::again($this->shop(), $booking));
        $this->assertSame([['taken_out'], ['off'], 0, 0], [$this->states($booking)['sale'], $this->states($booking)['payment'], $this->account('1010'), $this->buyerOwes()]);
    }

    public function test_the_switch_of_the_business_and_the_button_for_what_was_left_out(): void
    {
        $booking = $this->finished();
        $shop = $this->shop();
        BooksSettings::save($shop, ['auto' => false, 'accounts' => ['cash' => null, 'bkash' => (string) BooksSettings::accountId($shop, 'nagad'), 'nagad' => null]]);
        $bill = $this->bill($booking, [['kind' => 'work', 'unit' => 100000]]);
        $this->take($bill, 40000, 'bkash');
        $this->assertSame([['off'], ['off'], 'completed'], [$this->states($booking)['sale'], $this->states($booking)['payment'], $this->book($booking)->state]);
        $this->nobody();
        $this->assertSame(0, JobBooks::run()['tried']);
        $this->assertTrue(JobBooks::again($this->shop(), $booking));
        // bKash goes where the owner said.
        $this->assertSame([40000, 0, 60000], [$this->account('1031'), $this->account('1030'), $this->buyerOwes()]);
    }

    public function test_what_a_buyer_does_is_written_by_the_job_and_leaves_no_trace_of_the_buyer(): void
    {
        $booking = $this->confirmed();
        $this->asBuyer();
        $before = DB::table('audit_logs')->count();
        Bookings::cancel($this->buyer, $booking->number);
        JobBooks::cancelled($booking->refresh());
        $this->bill($booking, [['kind' => 'cancel', 'unit' => 15000]]);
        $this->assertSame([JobBook::PLANNED, $before], [$this->book($booking)->state, DB::table('audit_logs')->where('business_id', $this->cool->business_id)->where('actor_user_id', $this->buyer->getKey())->count() + $before]);
        $this->nobody();
        $this->assertSame(1, JobBooks::run()['tried']);
        $this->assertSame([JobBook::CANCELLED, ['written'], -15000, 15000], [$this->book($booking)->state, $this->states($booking)['sale'], $this->account('4010'), $this->buyerOwes()]);
        $this->assertSame(0, DB::table('audit_logs')->where('business_id', $this->cool->business_id)->where('actor_user_id', $this->buyer->getKey())->count());
        $this->assertSame((string) $this->shop()->owner_id, (string) $this->book($booking)->entries()->sole()->voucher->created_by);

        // Another provider's books know nothing of it.
        $this->assertSame([0, 0], [JobBook::query()->where('business_id', $this->cold->business_id)->count(), BookEntry::query()->where('business_id', $this->cold->business_id)->count()]);
    }

    public function test_a_bill_of_nothing_and_vat_inside_the_agreed_price(): void
    {
        $free = $this->finished();
        $this->bill($free, [['kind' => 'work', 'unit' => 0]], ['state' => 'paid']);
        $this->assertSame(['nothing'], $this->states($free)['sale']);

        $shop = $this->shop();
        $rate = (new VatRate)->forceFill(['business_id' => $shop->getKey(), 'name' => 'VAT ১৫%', 'kind' => 'standard', 'percent' => '15.00', 'active' => true]);
        $rate->save();
        $shop->forceFill(['settings' => ['vat' => ['enabled' => true, 'registration' => 'registered', 'prices_include_vat' => false, 'default_rate_id' => (string) $rate->getKey()]] + (array) $shop->settings])->save();
        $this->assertTrue(VatBook::enabled($shop->refresh()));
        $booking = $this->finished(['slot' => '14-16']);
        $this->bill($booking, [['kind' => 'work', 'unit' => 115000]]);
        $this->assertSame([['written'], 115000, -100000, -15000], [$this->states($booking)['sale'], $this->buyerOwes(), $this->account('4010'), $this->account('2050')]);
    }

    public function test_the_tables_go_and_come_back_and_nothing_is_written_twice(): void
    {
        $booking = $this->finished();
        $bill = $this->bill($booking, [['kind' => 'work', 'unit' => 100000], ['kind' => 'fee', 'unit' => 2000]]);
        $this->take($bill, 30000);
        $migration = require app_path('Modules/ServiceBooks/Database/Migrations/2026_12_28_104000_create_service_book_tables.php');
        $migration->down();
        $migration->up();
        $this->nobody();
        $this->assertSame(1, JobBooks::run()['tried']);
        // Our rows are new, the vouchers are the old ones.
        $this->assertSame([['sale' => ['written'], 'fee' => ['written'], 'payment' => ['written']], 3, 72000, 30000], [$this->states($booking), Voucher::withoutGlobalScope('business')->where('business_id', $this->cool->business_id)->count(), $this->buyerOwes(), $this->account('1010')]);
    }

    public function test_a_way_without_its_account_goes_to_cash_and_money_paid_online_stands_apart(): void
    {
        $booking = $this->finished();
        $bill = $this->bill($booking, [['kind' => 'work', 'unit' => 100000]]);
        DB::table('accounts')->where('business_id', $this->cool->business_id)->where('code', '1030')->update(['status' => 'archived']);
        $this->take($bill, 40000, 'bkash');
        $this->assertSame([40000, 60000], [$this->account('1010'), $this->buyerOwes()]);

        $online = (new OnlinePayment)->forceFill(['number' => 'OP-26-000001', 'gateway' => 'bkash', 'amount_paisa' => 60000, 'state' => 'paid', 'paid_at' => now(), 'txn_id' => 'TRX1', 'received_paisa' => 60000, 'purpose' => 'service_bill', 'about_id' => $bill->getKey(), 'user_id' => $this->buyer->getKey(), 'parts' => []]);
        $online->save();
        $this->take($bill, 60000, 'online', ['online_payment_id' => $online->getKey()]);
        $this->assertSame([['written', 'written'], 0, 60000, 40000], [$this->states($booking)['payment'], $this->buyerOwes(), (int) DB::table('ledger_lines')->where('account_id', Holds::ownAccount($this->shop()))->sum('debit'), $this->account('1010')]);
    }
}
