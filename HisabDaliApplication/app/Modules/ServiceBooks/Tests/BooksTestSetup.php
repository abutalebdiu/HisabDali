<?php

namespace App\Modules\ServiceBooks\Tests;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Parties\Models\Party;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBills\Models\ServiceBillLine;
use App\Modules\ServiceBills\Models\ServiceBillPayment;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceBookings\Tests\BookingTestSetup;
use App\Modules\ServiceBooks\Models\BookEntry;
use App\Modules\ServiceBooks\Models\JobBook;
use App\Modules\ServiceBooks\Support\JobBooks;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\Stores;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M81.11 Bookings of কুল কেয়ার with bills and payments made straight in the tables, so that these tests ask nothing of how ServiceJobs and
 * ServiceBills come to them. The clock stands at 27 December 2026, 8 in the morning. Added by hand (batch 23).
 */
trait BooksTestSetup
{
    use BookingTestSetup {
        setUp as private bookingSetUp;
    }

    protected function setUp(): void
    {
        $this->bookingSetUp();
        $this->seed([UnitSeeder::class, ProductCategorySeeder::class]);
    }

    private function shop(): Business
    {
        return $this->cool->business()->firstOrFail();
    }

    /** Nobody is signed in: as the job runs. */
    private function nobody(): void
    {
        Auth::guard('web')->logout();
        $this->freshAccess();
    }

    /** Confirmed by the provider, and in its books. @param array<string, mixed> $over */
    private function confirmed(array $over = []): ServiceBooking
    {
        $booking = $this->booking($over);
        $owner = $this->asProvider();
        $booking = Bookings::confirm((string) $this->cool->business_id, $booking->number, $owner)->refresh();
        JobBooks::confirmed($booking);

        return $booking;
    }

    /** The job is over. @param array<string, mixed> $over */
    private function finished(array $over = []): ServiceBooking
    {
        $booking = $this->confirmed($over);
        $booking->forceFill(['state' => ServiceBooking::STARTED, 'started_at' => now()])->save();
        JobBooks::started($booking);
        $booking->forceFill(['state' => ServiceBooking::DONE, 'done_at' => now(), 'result' => 'work'])->save();
        JobBooks::done($booking);

        return $booking;
    }

    /**
     * @param  list<array<string, mixed>>  $lines  kind, qty, unit (paisa), item (id), name
     * @param  array<string, mixed>  $over
     */
    private function bill(ServiceBooking $booking, array $lines, array $over = [], bool $tell = true): ServiceBill
    {
        $sum = ['work' => 0, 'labour' => 0, 'part' => 0, 'visit' => 0, 'cancel' => 0, 'fee' => 0];
        $rows = [];
        foreach ($lines as $i => $l) {
            $amount = $l['amount'] ?? (int) round((float) ($l['qty'] ?? 1) * $l['unit']);
            $sum[$l['kind']] += $amount;
            $rows[] = ['kind' => $l['kind'], 'name_bn' => $l['name'] ?? 'লাইন '.$l['kind'], 'qty' => $l['qty'] ?? '1', 'unit_paisa' => $l['unit'], 'amount_paisa' => $amount, 'item_id' => $l['item'] ?? null, 'position' => $i];
        }
        $bill = (new ServiceBill)->forceFill($over + [
            'number' => 'SI-26-'.str_pad((string) (ServiceBill::query()->count() + 1), 6, '0', STR_PAD_LEFT), 'service_booking_id' => $booking->getKey(), 'kind' => $sum['cancel'] > 0 ? 'cancel' : 'work', 'business_id' => $booking->business_id,
            'user_id' => $booking->user_id, 'provider_name' => $booking->provider_name, 'labour_paisa' => $sum['work'] + $sum['labour'], 'parts_paisa' => $sum['part'], 'visit_paisa' => $sum['visit'], 'cancel_paisa' => $sum['cancel'],
            'service_fee_paisa' => $sum['fee'], 'total_paisa' => array_sum($sum), 'issued_at' => now(),
        ]);
        $bill->save();
        foreach ($rows as $row) {
            (new ServiceBillLine)->forceFill($row + ['service_bill_id' => $bill->getKey()])->save();
        }
        $tell && JobBooks::billed($bill);

        return $bill->refresh();
    }

    /** @param array<string, mixed> $over */
    private function take(ServiceBill $bill, int $paisa, string $method = 'cash', array $over = [], bool $tell = true): ServiceBillPayment
    {
        $payment = (new ServiceBillPayment)->forceFill($over + ['service_bill_id' => $bill->getKey(), 'method' => $method, 'amount_paisa' => $paisa, 'taken_at' => now(), 'form_key' => (string) Str::uuid(), 'created_at' => now()]);
        $payment->save();
        $bill->forceFill(['paid_paisa' => $bill->paid_paisa + $paisa])->save();
        $bill->forceFill(['state' => $bill->left() === 0 ? ServiceBill::PAID : ServiceBill::PART])->save();
        $tell && JobBooks::paid($payment);

        return $payment->refresh();
    }

    private function let(ServiceBill $bill, int $paisa): void
    {
        $bill->forceFill(['let_off_paisa' => $bill->let_off_paisa + $paisa, 'let_off_at' => now()])->save();
        JobBooks::letOff($bill);
    }

    /** A thing in the main store. @param int $qty whole pieces @param int $cost paisa a piece */
    private function part(string $name, int $qty, int $cost, ?StockLocation $store = null): Item
    {
        $item = (new Item)->forceFill(['business_id' => $this->cool->business_id, 'name' => $name, 'item_type' => 'goods', 'track_stock' => true, 'base_unit_id' => Unit::query()->where('key', 'piece')->value('id'), 'category_id' => ProductCategory::query()->value('id'), 'sell_price' => '700.00']);
        $item->save();
        $qty > 0 && StockService::move($this->shop(), [['item' => $item, 'store' => $store ?? Stores::ensureDefault($this->shop()), 'type' => 'adjust_in', 'qty_base' => $qty * 1000, 'total_paisa' => $qty * $cost]], ['type' => 'test', 'id' => (string) Str::uuid()], '2026-12-27');

        return $item;
    }

    /** Debit less credit of an account in paisa. */
    private function account(string $code, ?string $operationId = null): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->cool->business_id)->where('a.code', $code)
            ->when($operationId, fn ($q) => $q->where('l.operation_id', $operationId))->selectRaw('coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as n')->value('n');
    }

    private function buyerOwes(): int
    {
        $party = Party::withoutGlobalScope('business')->where('business_id', $this->cool->business_id)->where('mobile', '+8801755667788')->value('id');

        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('a.code', '1100')->where('l.party_id', $party)->selectRaw('coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as n')->value('n');
    }

    private function book(ServiceBooking $booking): JobBook
    {
        return JobBook::query()->where('service_booking_id', $booking->getKey())->where('business_id', $this->cool->business_id)->sole();
    }

    /** @return array<string, list<string>> states of the entries by kind */
    private function states(ServiceBooking $booking): array
    {
        return $this->book($booking)->entries()->get()->groupBy('kind')->map(fn ($g) => $g->map(fn (BookEntry $e) => $e->state.($e->problem ? ':'.$e->problem : ''))->all())->all();
    }
}
