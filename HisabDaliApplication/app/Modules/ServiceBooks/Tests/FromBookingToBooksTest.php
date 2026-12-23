<?php

namespace App\Modules\ServiceBooks\Tests;

use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Items\Models\Item;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceBooks\Models\BookEntry;
use App\Modules\ServiceBooks\Models\JobBook;
use App\Modules\ServiceBooks\Support\JobBooks;
use App\Modules\ServiceBooks\Support\ServiceMoney;
use App\Modules\ServiceJobs\Models\JobCode;
use App\Modules\ServiceJobs\Support\Jobs;
use App\Modules\ServiceJobs\Support\Quotes;
use App\Modules\ServiceJobs\Tests\JobTestSetup;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\Stores;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.11 The whole way, with the real steps of ServiceJobs and ServiceBills: booked, confirmed, quoted, done, paid, and right in the books. Added by hand (batch 23). */
class FromBookingToBooksTest extends TestCase
{
    use JobTestSetup, RefreshDatabase;

    private function account(string $code): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->cool->business_id)->where('a.code', $code)->selectRaw('coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as n')->value('n');
    }

    public function test_a_quoted_job_with_a_part_from_the_stock_ends_right_in_the_books(): void
    {
        $this->seed([UnitSeeder::class, ProductCategorySeeder::class]);
        $this->rules(['commission_on' => 1, 'commission_percent' => 10, 'commission_base' => 'labour', 'buyer_fee_on' => 1, 'buyer_fee_paisa' => 2500]);
        $this->quoted();
        $shop = $this->cool->business()->firstOrFail();
        $id = (string) $shop->getKey();
        $gas = (new Item)->forceFill(['business_id' => $id, 'name' => 'গ্যাস R32', 'item_type' => 'goods', 'track_stock' => true, 'base_unit_id' => Unit::query()->where('key', 'piece')->value('id'), 'category_id' => ProductCategory::query()->value('id')]);
        $gas->save();
        StockService::move($shop, [['item' => $gas, 'store' => Stores::ensureDefault($shop), 'type' => 'adjust_in', 'qty_base' => 5000, 'total_paisa' => 200005]], ['type' => 'test', 'id' => (string) Str::uuid()], '2026-12-27');

        $this->asProvider();
        $b = $this->job('started', ['option' => null]);
        $by = $shop->owner;
        $quote = Quotes::send($id, $b->number, $by, [
            ['kind' => 'labour', 'name' => 'গ্যাস ভরা', 'qty' => '1.500', 'unit_paisa' => 33333], ['kind' => 'part', 'name' => 'গ্যাস R32', 'qty' => '2', 'unit_paisa' => 65050, 'item_id' => (string) $gas->getKey()],
        ], null, (string) Str::uuid());
        Quotes::approve($this->buyer, $b->number, (string) $quote->getKey());
        $this->at('2026-12-28 12:00');
        Jobs::finish($id, $b->number, $by, ['code' => $this->code($b, JobCode::FINISH)]);

        $bill = ServiceBill::query()->where('service_booking_id', $b->getKey())->sole();
        $labour = 50000; // 1.5 x 333.33 = 499.995
        $this->assertSame([$labour + 130100 + 30000 + 2500, 2500], [$bill->total_paisa, $bill->service_fee_paisa]);
        $book = JobBook::query()->where('service_booking_id', $b->getKey())->sole();
        $this->assertSame(['completed', ['fee' => 'written', 'sale' => 'written']], [$book->state, $book->entries()->orderBy('kind')->get()->sortBy('kind')->pluck('state', 'kind')->all()]);
        $this->assertSame([-80000, -130100, 80002, -2500, $bill->total_paisa, 3000], [$this->account('4010'), $this->account('4020'), $this->account('5010'), $this->account('2130'), $this->account('1100'), StockService::onHand((string) $gas->getKey())]);

        $this->asProvider();
        $this->post(route('panel.service_bills.take', $b->number), ['method' => 'bkash', 'amount' => '২,০০০', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->post(route('panel.service_bills.let_off', $b->number), ['off_amount' => '126', 'off_why' => 'পুরনো ক্রেতা', 'off_left' => (string) $bill->refresh()->left()])->assertSessionHasNoErrors();
        $this->assertSame([200000, 12600, 0, 'let_off'], [$this->account('1030'), $this->account('4970'), $this->account('1100'), $bill->refresh()->left() === 0 ? 'let_off' : $bill->state]);
        $this->assertSame(80000 + 130100 - 80002 - 12600, ProfitService::totals($id, '2026-12-01', '2026-12-31')['profit']);
        $f = ServiceMoney::figures($shop, ServiceMoney::month(null));
        $this->assertSame([1, 210100, 8000], [$f['jobs'], $f['own'], $f['commission']]);

        // Taken by mistake: undone on the page, and in the books.
        $payment = $bill->payments()->sole();
        $this->post(route('panel.service_bills.undo', [$b->number, $payment->getKey()]), ['undo_why' => 'ভুল লেখা', 'why' => 'ভুল লেখা', 'reason' => 'ভুল লেখা'])->assertSessionHasNoErrors();
        $this->assertSame([0, 200000], [$this->account('1030'), $this->account('1100')]);
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee($book->operation->code)->assertDontSee('service_books.');
        $this->assertSame(0, (int) DB::table('ledger_lines')->where('business_id', $id)->selectRaw('sum(debit) - sum(credit) as n')->value('n'));
    }

    public function test_called_off_by_the_buyer_and_not_come_the_card_is_cancelled_by_the_job(): void
    {
        $this->asProvider();
        $b = $this->job('confirmed');
        $this->assertSame('planned', JobBook::query()->where('service_booking_id', $b->getKey())->sole()->state);
        $this->asBuyer();
        Bookings::cancel($this->buyer, $b->number);
        Auth::guard('web')->logout();
        $this->freshAccess();
        JobBooks::run();
        $this->assertSame(['cancelled', 0, 0], [JobBook::query()->where('service_booking_id', $b->getKey())->sole()->state, BookEntry::query()->count(), Voucher::withoutGlobalScope('business')->count()]);
        $this->assertSame(ServiceBooking::CANCELLED, $b->refresh()->state);
        $this->assertSame(0, JobBooks::run()['tried']);
    }
}
