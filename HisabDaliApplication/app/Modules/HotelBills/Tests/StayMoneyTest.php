<?php

namespace App\Modules\HotelBills\Tests;

use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\HotelAgents\Support\Agents;
use App\Modules\HotelBills\Support\StayBoard;
use App\Modules\HotelBills\Support\StayItems;
use App\Modules\HotelBills\Support\StayMoney;
use App\Modules\HotelBills\Support\StayPaper;
use App\Modules\HotelBills\Support\StayRules;
use App\Modules\HotelRooms\Models\HotelRoom;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Support\Availability;
use App\Modules\HotelStays\Support\Stays;
use App\Modules\HotelStays\Tests\HotelSetup;
use App\Modules\Items\Support\ItemBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Vat\Models\VatRate;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M69.04 Advance, food on the room, nights, check-out and calling off: the page says what the books say, also when a paper is taken back elsewhere. Added by hand (batch 41). */
class StayMoneyTest extends TestCase
{
    use HotelSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHotel();
    }

    /** @return array<string, mixed> */
    private function form(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid()];
    }

    private function laundry(string $taka, array $more = []): array
    {
        return $this->form($more + ['services' => [['kind' => 'laundry', 'name' => null, 'qty' => '1', 'rate' => $taka]]]);
    }

    /** What the page says of all stays is what the guests owe by the books, on 1100. */
    private function assertBooks(): void
    {
        $sum = 0;

        foreach ($stays = Stays::query($this->hotel)->get() as $stay) {
            $m = StayMoney::figures($stay);
            $sum += $m['billed'] - $m['paid'];
            $this->assertSame($m['total'], $m['rooms'] + $m['charges']);
            $this->assertSame($m['total'] - $m['paid'], $m['due'] - $m['over']);
            $paper = StayPaper::of($this->hotel, $stay);
            $this->assertSame([$m['total'], 0], [$paper['sum'] - $paper['discount'] - $paper['returned'] + $paper['vat_top'], $paper['other']]);
        }

        $this->assertNotEmpty($stays);
        $this->assertSame($this->balance('1100'), $sum);
    }

    public function test_from_the_advance_to_the_check_out(): void
    {
        $stay = $this->stay();
        $form = $this->form(['amount' => '2000']);
        $first = StayMoney::take($stay, $form, $this->by);
        $this->assertSame((string) $first->id, (string) StayMoney::take($stay, $form, $this->by)->id);
        $this->assertSame([-200000, 0], [$this->owed(), $this->balance('4090')]);
        $this->assertSame(['rooms' => 600000, 'to_bill' => 600000, 'charges' => 0, 'total' => 600000, 'paid' => 200000, 'due' => 400000, 'over' => 0], array_slice(StayMoney::figures($stay), 0, 7));
        $this->refused('hotel_bills.over_left', fn () => StayMoney::take($stay, $this->form(['amount' => '4000.01']), $this->by));
        $this->refused('hotel_bills.amount', fn () => StayMoney::take($stay, $this->form(['amount' => '0']), $this->by));
        $this->refused('hotel_bills.not_in', fn () => StayMoney::charge($stay, $this->laundry('100'), $this->by));
        $this->refused('hotel_bills.not_in', fn () => StayMoney::checkOut($stay, $this->form(), $this->by));

        $stay = Stays::checkIn($stay, $this->by);
        $form = $this->laundry('150.50');
        $sale = StayMoney::charge($stay, $form, $this->by);
        $this->assertSame((string) $sale->id, (string) StayMoney::charge($stay, $form, $this->by)->id);
        $this->assertSame((string) $stay->operation_id, (string) $sale->operation_id);
        // The advance pays the food at once.
        $this->assertSame([15050, 15050], [(int) data_get($first->fresh()->meta, 'allocations.0.amount_paisa'), StayMoney::figures($stay)['billed']]);
        $this->assertBooks();

        $this->clock('2026-12-31 10:00');
        $told = StayMoney::reckon($stay, null, false);
        $this->assertSame([615050, 415050, 0, 0], [$told['total'], $told['due'], $told['extra'], $told['unslept']]);
        $this->refused('hotel_bills.changed', fn () => StayMoney::checkOut($stay, $this->form(['seen_paisa' => 600000]), $this->by));
        $this->refused('hotel_bills.over_left', fn () => StayMoney::checkOut($stay, $this->form(['amount' => '4150.51']), $this->by));
        $form = $this->form(['seen_paisa' => 615050, 'amount' => '4000']);
        StayMoney::checkOut($stay, $form, $this->by);
        StayMoney::checkOut($stay, $form, $this->by);
        $stay = $stay->fresh();
        $this->assertSame([HotelStay::OUT, 'completed'], [$stay->state, $stay->operation->status]);
        $this->assertSame([2, 2], [Voucher::query()->where('voucher_type', 'sale')->count(), Voucher::query()->where('voucher_type', 'collection')->count()]);
        $line = VoucherLine::query()->where('voucher_id', $stay->nights()->first()->voucher_id)->where('line_kind', 'item')->sole();
        $this->assertSame(['রুম ১০১, ২ রাত', 600000, 2.0], [$line->description, (int) $line->amount_paisa, (float) $line->qty]);
        $this->assertSame([15050, 15050], [$this->owed(), StayMoney::figures($stay)['due']]);
        $this->assertSame(HotelRoom::DIRTY, $this->rooms['101']->fresh()->cleaning);
        $this->assertSame([15050, 0], [StayBoard::of($this->hotel, 'left')['sum'], StayBoard::of($this->hotel, 'back')['sum']]);
        // Income carries the stay.
        $this->assertSame(615050, (int) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('accounts.code', 'like', '4%')->where('ledger_lines.operation_id', $stay->operation_id)->sum('credit'));
        $this->assertBooks();

        StayMoney::take($stay, $this->form(['amount' => '150.50']), $this->by);
        $this->assertSame([0, 0], [$this->owed(), StayMoney::figures($stay)['due']]);
        $this->refused('hotel_bills.not_in', fn () => StayMoney::charge($stay, $this->laundry('100'), $this->by));
        $this->assertBooks();
    }

    public function test_goods_leave_the_stock_and_come_back(): void
    {
        $good = ['item_type' => 'goods', 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'), 'base_unit_id' => (string) Unit::query()->where('key', 'piece')->value('id')];
        $water = ItemBook::create($good + ['name' => 'পানি', 'track_stock' => true, 'sell_price' => '20', 'opening_qty' => '24', 'opening_rate' => '12']);
        $tea = ItemBook::create($good + ['name' => 'চা', 'track_stock' => false]);
        $store = StockLocation::query()->firstOrFail();
        $before = $water->fresh()->stockQty();
        $stay = $this->inHouse();
        $goods = fn (array $rows) => $this->form(['goods' => $rows]);
        $this->refused('hotel_bills.nothing', fn () => StayMoney::charge($stay, $goods([]), $this->by));
        $this->refused('hotel_bills.no_price', fn () => StayMoney::charge($stay, $goods([['item_id' => (string) $tea->id, 'qty' => '2']]), $this->by));
        $this->refused('hotel_bills.low_price', fn () => StayMoney::charge($stay, $goods([['item_id' => (string) $water->id, 'qty' => '2', 'rate' => '15']]), $this->by));
        $this->refused('hotel_bills.charge_day', fn () => StayMoney::charge($stay, ['day' => '2026-12-28'] + $goods([['item_id' => (string) $water->id, 'qty' => '2']]), $this->by));
        $sale = StayMoney::charge($stay, $goods([['item_id' => (string) $water->id, 'qty' => '3'], ['item_id' => (string) $tea->id, 'qty' => '2', 'rate' => '15']]), $this->by);
        $this->assertSame([9000, $before - 3], [(int) $sale->total_paisa, $water->fresh()->stockQty()]);
        $this->assertBooks();

        $other = $this->inHouse(['rooms' => [$this->room('102')]]);
        $this->refused('hotel_bills.not_of_stay', fn () => StayMoney::uncharge($other, $sale, 'ভুল রুমে লেখা', $this->by));
        $this->refused('hotel_bills.reason', fn () => StayMoney::uncharge($stay, $sale, ' ', $this->by));
        StayMoney::uncharge($stay, $sale, 'ভুল রুমে লেখা', $this->by);
        StayMoney::uncharge($stay, $sale->fresh(), 'ভুল রুমে লেখা', $this->by);
        $this->assertSame([0, $before, 0], [StayMoney::figures($stay)['charges'], $water->fresh()->stockQty(), $this->owed()]);

        // Some of it comes back on the common page of returns: the account is less at once.
        $sale = StayMoney::charge($stay, $goods([['item_id' => (string) $water->id, 'qty' => '5']]), $this->by);
        StayMoney::take($stay, $this->form(['amount' => '100']), $this->by);
        $line = VoucherLine::query()->where('voucher_id', $sale->id)->where('line_kind', 'item')->sole();
        $back = SalesService::createReturn($this->hotel, $sale, ['voucher_date' => '2026-12-29', 'return_reason' => 'বেশি দেওয়া হয়েছিল', 'notes' => 'ফেরত', 'lines' => [(string) $line->id => ['qty' => '2', 'stock_location_id' => (string) $store->id]]], $this->by);
        $this->assertSame([6000, 10000], [StayMoney::figures($stay)['charges'], StayMoney::figures($stay)['paid']]);
        $this->assertBooks();
        Vouchers::reverse($back, 'ভুল করে লেখা হয়েছিল', $this->by);
        $this->assertSame(10000, StayMoney::figures($stay)['charges']);
        $this->assertBooks();
    }

    public function test_a_long_stay_is_billed_in_between(): void
    {
        $stay = $this->inHouse(['leave_on' => '2027-01-08', 'rooms' => [$this->room('101'), $this->room('201')]]);
        $this->assertNull(StayMoney::billNights($stay, '2026-12-29', $this->by));
        $this->clock('2027-01-02 09:00');
        $this->refused('hotel_bills.bill_day', fn () => StayMoney::billNights($stay, '2027-01-03', $this->by));
        $sale = StayMoney::billNights($stay, '2027-01-02', $this->by);
        // Four nights in two rooms: two lines; a second press finds nothing.
        $this->assertSame([1680000, 2], [(int) $sale->total_paisa, VoucherLine::query()->where('voucher_id', $sale->id)->where('line_kind', 'item')->count()]);
        $this->assertNull(StayMoney::billNights($stay, '2027-01-02', $this->by));
        $this->assertSame([2520000, 4200000, 1680000], array_values(array_intersect_key(StayMoney::figures($stay), ['total' => 1, 'to_bill' => 1, 'billed' => 1])));
        $this->assertBooks();

        // He cannot have left before the nights that are billed.
        $this->refused('hotel_bills.billed_later', fn () => StayMoney::checkOut($stay, $this->form(['day' => '2027-01-01']), $this->by));
        $this->clock('2027-01-05 09:00');
        StayMoney::checkOut($stay, $this->form(['amount' => '29400']), $this->by);
        // Seven nights: the other three were not slept and are free.
        $this->assertSame([2940000, 0, 0], [StayMoney::figures($stay->fresh())['total'], StayMoney::figures($stay->fresh())['due'], $this->owed()]);
        $this->assertSame(1, Availability::rooms($this->hotel, '2027-01-05', '2027-01-08')->where('number', '101')->count());
        $this->assertBooks();

        // The first bill is taken back on the common page: its nights are to be billed again and he is in the house; the last bill stands.
        Vouchers::reverse($sale->fresh(), 'ভুল করে বিল করা হয়েছে', $this->by);
        $stay = $stay->fresh();
        $this->assertSame([HotelStay::IN, 'active'], [$stay->state, $stay->operation->status]);
        $this->assertSame([1260000, 2940000], [StayMoney::figures($stay)['billed'], StayMoney::figures($stay)['paid']]);
        $this->assertBooks();
        $this->refused('hotel_bills.billed_later', fn () => StayMoney::checkOut($stay, $this->form(['day' => '2027-01-03']), $this->by));
        StayMoney::checkOut($stay, $this->form(), $this->by);
        $this->assertSame([2940000, 0], [StayMoney::figures($stay->fresh())['billed'], $this->owed()]);
        $this->assertBooks();
    }

    public function test_leaving_earlier_or_later_than_booked(): void
    {
        // Three nights booked and paid, two slept.
        $stay = $this->inHouse(['leave_on' => '2027-01-01']);
        StayMoney::take($stay, $this->form(['amount' => '9000']), $this->by);
        $this->clock('2026-12-31 09:00');
        $this->assertSame([1, 300000, 300000], [($told = StayMoney::reckon($stay, null, false))['unslept'], $told['unslept_paisa'], $told['over']]);
        $this->refused('hotel_bills.over_left', fn () => StayMoney::checkOut($stay, $this->form(['amount' => '1']), $this->by));
        $this->refused('hotel_bills.back_over', fn () => StayMoney::checkOut($stay, $this->form(['back' => '3000.01']), $this->by));
        StayMoney::checkOut($stay, $this->form(['back' => '1000']), $this->by);
        $this->assertSame([600000, 200000, 100000, -200000], [($m = StayMoney::figures($stay->fresh()))['total'], $m['over'], $m['back'], $this->owed()]);
        $this->assertBooks();

        // Taken back: the night is his again. Then he pays for it all the same.
        StayMoney::undoCheckOut($stay, 'আরও থাকবেন', $this->by);
        $this->assertSame([HotelStay::IN, 3, 900000], [$stay->fresh()->state, $stay->fresh()->nights()->count(), StayMoney::figures($stay->fresh())['total']]);
        $this->assertBooks();
        $this->assertSame(0, StayMoney::reckon($stay->fresh(), null, true)['over']);
        StayMoney::checkOut($stay, $this->form(['bill_rest' => true]), $this->by);
        $this->assertSame([900000, 100000], [StayMoney::figures($stay->fresh())['total'], $this->owed()]);
        $this->assertSame(1, Availability::rooms($this->hotel, '2026-12-31', '2027-01-01')->where('number', '101')->count());
        $this->assertBooks();
        // Taken back from the common page: the night that was billed and not slept is his again too.
        Vouchers::reverse(Voucher::query()->findOrFail($stay->allNights()->whereNotNull('voucher_id')->value('voucher_id')), 'ভুল করে বিল করা হয়েছে', $this->by);
        $this->assertSame([HotelStay::IN, 3, 0], [$stay->fresh()->state, $stay->fresh()->nights()->count(), $stay->allNights()->whereNotNull('voucher_id')->count()]);
        $this->assertBooks();

        // Somebody who should have left two days ago, at a price that was agreed.
        $late = $this->inHouse(['rooms' => [['room_id' => $this->room('102'), 'price_paisa' => 250000]], 'arrive_on' => '2026-12-31', 'leave_on' => '2027-01-01']);
        $this->clock('2027-01-03 09:00');
        $told = StayMoney::reckon($late, null, false);
        $this->assertSame([2, 750000], [$told['extra'], $told['total']]);
        StayMoney::checkOut($late, $this->form(['seen_paisa' => $told['total'], 'discount_type' => 'percent', 'discount_value' => '10']), $this->by);
        $this->assertSame([675000, 3], [StayMoney::figures($late->fresh())['total'], $late->fresh()->nights()->count()]);
        $this->assertBooks();
    }

    public function test_the_room_is_somebody_elses_now(): void
    {
        $stay = $this->inHouse(['leave_on' => '2027-01-02']);
        $this->clock('2026-12-30 09:00');
        StayMoney::checkOut($stay, $this->form(), $this->by);
        $this->inHouse(['arrive_on' => '2026-12-30', 'leave_on' => '2027-01-02']);

        try {
            StayMoney::undoCheckOut($stay, 'ভুল চাপ', $this->by);
            $this->fail('Somebody else sleeps there.');
        } catch (VoucherException $e) {
            $this->assertSame('hotel_stay', $e->codeKey);
        }

        // Nothing was changed by it.
        $this->assertSame([HotelStay::OUT, 300000], [$stay->fresh()->state, StayMoney::figures($stay->fresh())['billed']]);
        $this->assertBooks();
    }

    public function test_the_agent_pays_for_the_guest(): void
    {
        $this->refused('hotel_bills.no_agent', function () {
            $stay = $this->inHouse(['rooms' => [$this->room('102')]]);
            StayMoney::checkOut($stay, $this->form(['agent' => '100']), $this->by);
        });
        $agent = Agents::save($this->hotel, null, ['party_name' => 'নমুনা এজেন্ট', 'percent' => null, 'base' => 'rooms', 'taker' => 'agent', 'state' => 'open'], $this->by);
        $stay = $this->inHouse(['agent_id' => (string) $agent->id, 'asked_by' => 'agent']);
        StayMoney::charge($stay, $this->laundry('200'), $this->by);
        $this->clock('2026-12-31 09:00');
        $this->refused('hotel_bills.over_left', fn () => StayMoney::checkOut($stay, $this->form(['amount' => '201', 'agent' => '6000']), $this->by));
        $form = $this->form(['amount' => '200', 'agent' => '6000']);
        StayMoney::checkOut($stay, $form, $this->by);
        $money = fn () => StayMoney::figures($stay->fresh());
        $this->assertSame([620000, 620000, 600000, 20000, 0], [$money()['total'], $money()['paid'], $money()['agent'], $money()['taken'], $money()['due']]);
        // The guest of 102 owes his own nights only; the agent owes these.
        $this->assertSame([0, 600000], [$this->owed(), $this->owed($agent->party)]);

        // Taken back and done once more with the very same form: no money comes a second time.
        StayMoney::undoCheckOut($stay, 'তারিখ ভুল', $this->by);
        $this->assertSame([620000, 620000], [$money()['total'], $money()['paid']]);
        StayMoney::checkOut($stay, ['amount' => '200', 'agent' => null] + $form, $this->by);
        $this->assertSame([620000, 0, 20000], [$money()['paid'], $money()['over'], $money()['taken']]);
        $this->assertSame([0, 600000], [$this->owed(), $this->owed($agent->party)]);

        // The paper of the agent is taken back on the common page: the guest owes it again.
        Vouchers::reverse(Voucher::query()->where('voucher_type', 'hotel_agent_due')->where('status', 'posted')->sole(), 'এজেন্ট টাকা পায়নি', $this->by);
        $this->assertSame([600000, 0, 600000], [$money()['due'], $this->owed($agent->party), $this->owed()]);
    }

    public function test_calling_off_by_the_rules_of_the_day_of_booking(): void
    {
        StayRules::save($this->hotel, $rules = ['advance_type' => 'percent', 'advance_value' => '50', 'cancel' => [['days' => 0, 'percent' => '100', 'words' => null], ['days' => 7, 'percent' => '20', 'words' => null]], 'no_show' => '75'] + StayRules::NONE);
        $stay = $this->stay(['arrive_on' => '2027-01-10', 'leave_on' => '2027-01-12']);
        $this->assertSame(300000, StayBoard::of($this->hotel, 'advance')['sum']);
        StayMoney::take($stay, $this->form(['amount' => '3000']), $this->by);
        $this->assertSame(0, StayBoard::of($this->hotel, 'advance')['sum']);
        // Other rules afterwards do not touch it.
        StayRules::save($this->hotel, ['cancel' => []] + $rules);
        $off = fn (array $more) => $this->form($more + ['reason' => 'আসতে পারবেন না']);
        $this->refused('hotel_bills.why', fn () => StayMoney::callOff($stay, $off(['keep_paisa' => 0, 'back_paisa' => 300000]), $this->by));
        $this->refused('hotel_bills.keep_over', fn () => StayMoney::callOff($stay, $off(['keep_paisa' => 60000, 'back_paisa' => 240001]), $this->by));
        $this->refused('hotel_bills.too_soon', fn () => StayMoney::callOff($stay, $off(['state' => 'no_show', 'keep_paisa' => 225000]), $this->by));
        $this->refused('hotel_bills.reason', fn () => StayMoney::callOff($stay, ['reason' => ''] + $off(['keep_paisa' => 60000]), $this->by));
        $cash = $this->balance('1010');
        $form = $off(['keep_paisa' => 60000, 'back_paisa' => 200000]);
        StayMoney::callOff($stay, $form, $this->by);
        StayMoney::callOff($stay, $form, $this->by);
        $stay = $stay->fresh();
        $this->assertSame([HotelStay::CANCELLED, 'cancelled', 0], [$stay->state, $stay->operation->status, $stay->nights()->count()]);
        $this->assertSame([-60000, $cash - 200000, -40000], [$this->balance('4090'), $this->balance('1010'), $this->owed()]);
        $this->assertSame([0, 40000, 60000, 200000], [($m = StayMoney::figures($stay))['total'], $m['over'], $m['kept'], $m['back']]);
        $this->assertSame((string) $stay->operation_id, (string) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('accounts.code', '4090')->value('ledger_lines.operation_id'));
        $this->assertSame(40000, StayBoard::of($this->hotel, 'back')['sum']);
        $this->refused('hotel_bills.cancelled', fn () => StayMoney::take($stay, $this->form(['amount' => '1']), $this->by));
        $this->assertBooks();

        // The rest later; the same form twice pays once.
        $key = (string) Str::uuid();
        $this->refused('hotel_bills.back_over', fn () => StayMoney::settleOver($stay, 40001, false, null, $this->by, $key));
        StayMoney::settleOver($stay, 30000, false, null, $this->by, $key);
        StayMoney::settleOver($stay, 30000, false, null, $this->by, $key);
        $this->assertSame(10000, StayMoney::figures($stay)['over']);
        StayMoney::settleOver($stay, 10000, true, null, $this->by, (string) Str::uuid());
        $this->assertSame([0, -70000], [$this->owed(), $this->balance('4090')]);
        $this->refused('hotel_bills.nothing_left', fn () => StayMoney::settleOver($stay, 1, true, null, $this->by, (string) Str::uuid()));
        $this->assertBooks();
    }

    public function test_who_did_not_come_and_papers_taken_back_elsewhere(): void
    {
        StayRules::save($this->hotel, ['no_show' => '75'] + StayRules::NONE);
        $stay = $this->stay();
        $paid = StayMoney::take($stay, $this->form(['amount' => '1000.01']), $this->by);
        $this->clock('2026-12-30 08:00');
        StayMoney::callOff($stay, $this->form(['state' => 'no_show', 'keep_paisa' => 75001, 'back_paisa' => 25000]), $this->by);
        $stay = $stay->fresh();
        $this->assertSame([HotelStay::NO_SHOW, 0], [$stay->state, $this->owed()]);

        try {
            Vouchers::reverse($paid->fresh(), 'ভুল করে লেখা হয়েছিল', $this->by);
            $this->fail('Money that went back cannot be taken off a second time.');
        } catch (VoucherException $e) {
            $this->assertStringNotContainsString('.errors.', $e->getMessage());
        }

        foreach (Voucher::query()->whereIn('voucher_type', ['advance_back', 'income'])->get() as $paper) {
            Vouchers::reverse($paper, 'ভুল করে লেখা হয়েছিল', $this->by);
        }

        $this->assertSame([100001, 0, 0, -100001], [($m = StayMoney::figures($stay))['over'], $m['kept'], $m['back'], $this->owed()]);
        $this->assertBooks();
        Vouchers::reverse($paid->fresh(), 'ভুল করে লেখা হয়েছিল', $this->by);
        $this->assertSame([0, 0], [$this->owed(), StayMoney::figures($stay)['over']]);
    }

    public function test_money_of_one_stay_never_pays_another(): void
    {
        $here = $this->inHouse();
        $next = $this->stay(['arrive_on' => '2027-02-01', 'leave_on' => '2027-02-03']);
        StayMoney::take($next, $this->form(['amount' => '3000']), $this->by);
        $this->clock('2026-12-31 09:00');
        StayMoney::checkOut($here, $this->form(), $this->by);
        $this->assertSame([600000, 300000, 300000], [StayMoney::figures($here->fresh())['due'], StayMoney::figures($next)['paid'], $this->owed()]);
        $this->assertSame(600000, StayBoard::of($this->hotel, 'left')['sum']);
        // Money taken on the common page of collections is set against the open bill of this stay.
        SalesService::createCollection($this->hotel, ['party_id' => (string) $this->karim->id, 'voucher_date' => '2026-12-31', 'payments' => [['account_id' => $this->cash, 'amount' => '1000']]], $this->by);
        $this->assertSame([500000, 100000, 200000], [StayMoney::figures($here->fresh())['due'], StayPaper::of($this->hotel, $here->fresh())['other'], $this->owed()]);
        $this->refused('hotel_bills.over_left', fn () => StayMoney::take($here->fresh(), $this->form(['amount' => '5000.01']), $this->by));
    }

    public function test_the_vat_is_told_before_the_bill_as_it_will_be(): void
    {
        $rate = VatRate::query()->forceCreate(['business_id' => $this->hotel->getKey(), 'name' => '১৫%', 'percent' => 15, 'kind' => 'standard', 'active' => true]);
        $this->hotel->forceFill(['settings' => ['vat' => ['enabled' => true, 'registration' => 'registered', 'default_rate_id' => (string) $rate->getKey(), 'prices_include_vat' => false]] + (array) $this->hotel->fresh()->settings])->save();
        $stay = $this->inHouse(['rooms' => [['room_id' => $this->room('101'), 'price_paisa' => 299933], ['room_id' => $this->room('201'), 'price_paisa' => 119977]]]);
        $told = StayMoney::figures($stay);
        $this->assertGreaterThan(0, $told['vat']);
        StayMoney::take($stay, $this->form(['amount' => Money::toTaka($told['due'])]), $this->by);
        $this->clock('2026-12-31 09:00');
        StayMoney::checkOut($stay, $this->form(['seen_paisa' => $told['total']]), $this->by);
        $after = StayMoney::figures($stay->fresh());
        $this->assertSame([$told['total'], $told['vat'], 0, 0], [$after['total'], $after['vat'], $after['due'], $this->owed()]);
        $this->assertBooks();
    }

    public function test_nights_without_a_price_and_the_rules_in_words(): void
    {
        $stay = $this->inHouse(['rooms' => [$this->room('301')]]);
        $this->clock('2026-12-31 09:00');
        $this->assertTrue(StayMoney::reckon($stay, null, false)['unpriced']);
        $this->refused('hotel_bills.no_discount', fn () => StayMoney::checkOut($stay, $this->form(['discount_value' => '5']), $this->by));
        StayMoney::checkOut($stay, $this->form(), $this->by);
        $this->assertSame([HotelStay::OUT, 0], [$stay->fresh()->state, Voucher::query()->where('voucher_type', 'sale')->count()]);
        StayMoney::undoCheckOut($stay, 'ভুল চাপ', $this->by);
        $this->assertSame(HotelStay::IN, $stay->fresh()->state);
        $this->refused('hotel_bills.not_out', fn () => StayMoney::undoCheckOut($stay->fresh(), 'ভুল চাপ', $this->by));

        $this->assertSame([], StayRules::words(StayRules::copy($this->hotel)));
        $this->assertSame([], StayRules::words(null));
        $words = StayRules::words(['check_in' => 'দুপুর ২টা', 'check_out' => 'সকাল ১১টা', 'advance_type' => 'amount', 'advance_value' => '1000', 'cancel' => [['days' => 7, 'percent' => '12.50', 'words' => ''], ['days' => 0, 'percent' => '50', 'words' => 'কথা হলে কম']], 'no_show' => '100', 'words' => 'ধন্যবাদ']);
        $this->assertCount(7, $words);
        $this->assertStringContainsString('১২.৫%', $words[3]);

        foreach (['bn', 'en'] as $l) {
            foreach (['room', ...StayItems::SERVICES] as $kind) {
                $this->assertStringNotContainsString('hotel_bills.', __('hotel_bills.items.'.$kind, [], $l));
            }
        }
    }

    public function test_a_lower_price_and_a_discount_share_one_limit(): void
    {
        $this->hotel->forceFill(['settings' => ['discount_limits' => ['data_entry' => 10]] + (array) $this->hotel->fresh()->settings])->save();
        $clerk = (string) $this->only(['service.hotel.bill.record'])->id;
        $book = fn (string $room, int $paisa, string $who) => Stays::checkIn(Stays::create($this->hotel, $this->typed(['own_price' => $who === $this->by, 'rooms' => [['room_id' => $this->room($room), 'price_paisa' => $paisa]]]), $who), $this->by);
        // 9 percent when he booked: 1 percent is left.
        $stay = $book('101', 273000, $clerk);
        // Agreed by the owner, far below: nobody has to ask about that again.
        $low = $book('102', 150000, $this->by);
        $this->clock('2026-12-31 11:00');

        try {
            StayMoney::checkOut($stay, $this->form(['discount_type' => 'percent', 'discount_value' => '5']), $clerk);
            $this->fail('Twice the limit.');
        } catch (SalesException $e) {
            $this->assertSame(HotelStay::IN, $stay->fresh()->state);
        }

        StayMoney::checkOut($stay, $this->form(['discount_type' => 'amount', 'discount_value' => '60']), $clerk);
        StayMoney::checkOut($low, $this->form(['discount_type' => 'percent', 'discount_value' => '10']), $clerk);
        $this->assertSame([540000, 270000], [StayMoney::figures($stay->fresh())['total'], StayMoney::figures($low->fresh())['total']]);
        $this->assertBooks();
    }
}
