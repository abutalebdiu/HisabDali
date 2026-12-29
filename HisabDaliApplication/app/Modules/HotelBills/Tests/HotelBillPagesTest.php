<?php

namespace App\Modules\HotelBills\Tests;

use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\HotelBills\Database\Seeders\HotelDemoSeeder;
use App\Modules\HotelBills\Support\StayMoney;
use App\Modules\HotelBills\Support\StayRules;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Support\Stays;
use App\Modules\HotelStays\Tests\HotelSetup;
use App\Modules\Items\Support\ItemBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M69.04 The pages: from the room to the paper, in both languages, with Bangla digits, and what a helper may see. Added by hand (batch 41). */
class HotelBillPagesTest extends TestCase
{
    use HotelSetup;
    use RefreshDatabase;

    private const VIEW = ['service.hotel.booking.view', 'service.hotel.bill.view'];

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

    private function good(string $name, ?string $price): string
    {
        return (string) ItemBook::create(['item_type' => 'goods', 'name' => $name, 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'), 'base_unit_id' => (string) Unit::query()->where('key', 'piece')->value('id'), 'track_stock' => false] + ($price === null ? [] : ['sell_price' => $price]))->id;
    }

    public function test_a_stay_on_the_pages(): void
    {
        $stay = $this->stay();
        $at = fn (string $page, array $more = []) => route('panel.hotel_bills.'.$page, ['hotelStay' => $stay] + $more);
        $show = route('panel.hotel_stays.show', $stay);
        $this->get($show)->assertOk()->assertSee('টাকার হিসাব')->assertSee('৬,০০০')->assertSee($at('cancel'))->assertDontSee($at('checkout'));
        $this->post($at('pay'), $this->form(['paid' => '১,০০০', 'account_id' => $this->cash]))->assertSessionHasNoErrors()->assertRedirect($show);
        $this->from($show)->post($at('pay'), $this->form(['paid' => '৫০০১']))->assertRedirect($show)->assertSessionHasErrors('paid');
        $this->assertSame(100000, StayMoney::figures($stay)['paid']);
        // Not in the house yet: no room to write on, no check-out.
        $this->get(route('panel.hotel_bills.room'))->assertOk()->assertSee('এখন কোনো রুমে অতিথি নেই');
        $this->get($at('checkout'))->assertRedirect($show);

        Stays::checkIn($stay, $this->by);
        [$tea, $dinner] = [$this->good('চা', '15'), $this->good('রাতের খাবার', null)];
        $this->get(route('panel.hotel_bills.room'))->assertOk()->assertSee('১০১')->assertSee('করিম সাহেব');
        $page = route('panel.hotel_bills.room', ['room' => $this->room('101')]);
        $this->get($page)->assertOk()->assertSee('রাতের খাবার')->assertSee('দাম লেখা নেই')->assertDontSee('৬,০০০');
        $rows = [['item_id' => $tea, 'qty' => '২'], ['item_id' => $dinner, 'qty' => '']];
        $this->from($page)->post($at('charge'), $this->form(['goods' => [['item_id' => $tea, 'qty' => '']]]))->assertRedirect($page)->assertSessionHasErrors('form');
        $this->from($page)->post($at('charge'), $this->form(['goods' => [['item_id' => $tea, 'qty' => ''], ['item_id' => $dinner, 'qty' => '১']]]))->assertSessionHasErrors('goods.1.rate');
        $this->from($page)->post($at('charge'), $this->form(['services' => [['kind' => 'car', 'name' => 'এয়ারপোর্ট', 'qty' => '1', 'rate' => '']]]))->assertSessionHasErrors('services.0.rate');
        $this->post($at('charge'), $this->form(['goods' => $rows, 'services' => [['kind' => 'laundry', 'name' => '', 'qty' => '1', 'rate' => '১২০.৫০']], 'room_id' => $this->room('101'), 'day' => '2026-12-29']))->assertSessionHasNoErrors()->assertRedirect(route('panel.hotel_bills.room'))->assertSessionHas('success', 'রুম ১০১: ৳১৫০.৫০ লেখা হলো।');
        $this->post($at('charge'), $this->form(['goods' => [['item_id' => $tea, 'qty' => '1']], 'from' => 'stay']))->assertRedirect($show);
        $wrong = Voucher::query()->where('voucher_type', 'sale')->latest('created_at')->latest('id')->firstOrFail();
        $this->get($show)->assertOk()->assertSee('রুমের নামে লেখা')->assertSee($at('uncharge', ['voucher' => $wrong]));
        $this->post($at('uncharge', ['voucher' => $wrong]), $this->form(['reason' => 'ভুল রুমে লেখা']))->assertSessionHasNoErrors();
        $this->assertSame(15050, StayMoney::figures($stay)['charges']);

        $this->clock('2026-12-30 10:00');
        $this->get($show)->assertOk()->assertSee('এখনো বিল হয়নি');
        $this->post($at('nights'), $this->form())->assertSessionHasNoErrors();
        $this->assertSame(315050, StayMoney::figures($stay)['billed']);

        // A day earlier than booked: the last night is free, or on the bill when it is ticked.
        $this->get($at('checkout'))->assertOk()->assertSee('আগে যাচ্ছেন')->assertSee('৳২,১৫০.৫০');
        $this->get($at('checkout', ['rest' => 1]))->assertOk()->assertSee('৳৫,১৫০.৫০')->assertSee('name="seen" value="615050"', false);
        $this->get($at('checkout', ['day' => '2026-12-29']))->assertOk()->assertSee('পর্যন্ত বিল হয়ে গেছে');
        $this->get($at('checkout', ['day' => 'x']))->assertOk();
        $this->from($at('checkout'))->post($at('checkout.save'), $this->form(['day' => '2026-12-30', 'seen' => '1']))->assertRedirect($at('checkout'))->assertSessionHasErrors('form');
        $this->post($at('checkout.save'), $this->form(['day' => '2026-12-30', 'rest' => '1', 'seen' => '615050', 'discount_type' => 'amount', 'discount_value' => '৫০.৫০', 'paid' => '৩০০০', 'account_id' => $this->cash]))->assertSessionHasNoErrors()->assertRedirect($show);
        $this->assertSame([610000, 210000, HotelStay::OUT], [($m = StayMoney::figures($stay->fresh()))['total'], $m['due'], $stay->fresh()->state]);
        $this->get($show)->assertOk()->assertSee($at('back_in'));

        foreach (['house' => 'এখানে কেউ নেই', 'left' => '৳২,১০০', 'advance' => 'এখানে কেউ নেই', 'back' => 'এখানে কেউ নেই'] as $tab => $words) {
            $this->get(route('panel.hotel_bills.index', ['tab' => $tab]))->assertOk()->assertSee($words);
        }

        foreach (['a4', 'a5', 'thermal80'] as $paper) {
            $this->get($at('paper', ['paper' => $paper]))->assertOk()->assertSee('রুম ১০১, এক রাত')->assertSee('লন্ড্রি')->assertSee('চা · ২ × ')->assertSee('বিল নম্বর')->assertSee('২,১০০')->assertDontSee('01711555222')->assertDontSee('1711555222');
        }

        $this->post($at('back_in'), $this->form(['reason' => 'আজও থাকবেন']))->assertSessionHasNoErrors();
        $this->assertSame(HotelStay::IN, $stay->fresh()->state);
    }

    public function test_calling_off_the_rules_and_money_back(): void
    {
        $this->get(route('panel.hotel_bills.rules'))->assertOk()->assertDontSee('value="30"', false);
        $this->from(route('panel.hotel_bills.rules'))->put(route('panel.hotel_bills.rules.save'), ['advance_type' => 'percent', 'cancel' => [['days' => '7', 'percent' => ''], ['days' => '', 'percent' => '']]])->assertSessionHasErrors(['advance_value', 'cancel.0.days']);
        // Batch 41, review: "150" without percent or taka was dropped, and the page said it was kept.
        $this->put(route('panel.hotel_bills.rules.save'), ['advance_type' => '', 'advance_value' => '১৫০'])->assertSessionHasErrors('advance_type');
        $this->put(route('panel.hotel_bills.rules.save'), ['check_in' => 'দুপুর ২টা', 'check_out' => '', 'advance_type' => 'percent', 'advance_value' => '৩০', 'cancel' => [['days' => '০', 'percent' => '৫০', 'words' => ''], ['days' => '৭', 'percent' => '১০', 'words' => '']], 'no_show' => '১০০', 'words' => ''])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame([7, 0], array_column(StayRules::of($this->hotel->fresh())['cancel'], 'days'));
        $this->get(route('panel.hotel_bills.rules'))->assertOk()->assertSee('দুপুর ২টা');
        // Who had one and takes the choice away wants none.
        $had = StayRules::of($this->hotel->fresh());
        $this->put(route('panel.hotel_bills.rules.save'), ['advance_type' => '', 'advance_value' => '৩০'] + $had)->assertSessionHasNoErrors();
        $this->assertNull(StayRules::of($this->hotel->fresh())['advance_type']);
        StayRules::save($this->hotel->fresh(), $had);

        $this->hotel->refresh();
        $stay = $this->stay(['arrive_on' => '2027-01-05', 'leave_on' => '2027-01-06']);
        $at = fn (string $page, array $more = []) => route('panel.hotel_bills.'.$page, ['hotelStay' => $stay] + $more);
        $this->assertSame('30', $stay->rules['advance_value']);
        StayMoney::take($stay, $this->form(['amount' => '1000']), $this->by);
        $this->get($at('cancel'))->assertOk()->assertSee('বুকিংয়ের নিয়ম')->assertSee('value="১০০"', false)->assertSee('value="৯০০"', false);
        $this->from($at('cancel'))->post($at('cancel.save'), $this->form(['state' => 'cancelled', 'reason' => 'আসবেন না', 'keep' => '০', 'back' => '১০০০']))->assertRedirect($at('cancel'))->assertSessionHasErrors('why');
        $this->get($at('cancel'))->assertOk()->assertSee('value="আসবেন না"', false);
        $this->clock('2027-01-06 09:00');
        $this->get($at('cancel', ['state' => 'no_show']))->assertOk()->assertSee('আসেননি')->assertSee('value="১০০০"', false);
        $this->post($at('cancel.save'), $this->form(['state' => 'no_show', 'reason' => '', 'keep' => '১,০০০', 'back' => '0']))->assertSessionHasNoErrors();
        $this->assertSame([HotelStay::NO_SHOW, 100000], [$stay->fresh()->state, StayMoney::figures($stay->fresh())['kept']]);
        $this->get($at('paper'))->assertOk()->assertSee('রেখে দেওয়া হয়েছে');
        $this->get($at('cancel'))->assertRedirect();

        // Money that is over: given back in part, the rest is kept.
        $next = $this->stay(['arrive_on' => '2027-02-05', 'leave_on' => '2027-02-06']);
        StayMoney::take($next, $this->form(['amount' => '300']), $this->by);
        StayMoney::callOff($next, $this->form(['reason' => 'আসবেন না', 'keep_paisa' => 3000]), $this->by);
        $this->get(route('panel.hotel_stays.show', $next))->assertOk()->assertSee('বেশি টাকা');
        $this->post(route('panel.hotel_bills.settle', $next), $this->form(['back' => '২০০', 'account_id' => $this->cash]))->assertSessionHasNoErrors();
        $this->post(route('panel.hotel_bills.settle', $next), $this->form(['back' => '৭০', 'stay' => '1']))->assertSessionHasNoErrors();
        $this->assertSame([0, 10000, 20000], [($m = StayMoney::figures($next->fresh()))['over'], $m['kept'], $m['back']]);
    }

    public function test_who_may_what(): void
    {
        $stay = $this->inHouse();
        $this->good('চা', '15');
        $charge = StayMoney::charge($stay, $this->form(['services' => [['kind' => 'other', 'name' => 'হিটার', 'qty' => '1', 'rate' => '777']]]), $this->by);
        $tea = $this->good('কফি', '40');

        // The kitchen writes on a room and sees no sum of the guest.
        $this->only(['service.hotel.bill.record']);
        $page = route('panel.hotel_bills.room', ['room' => $this->room('101')]);
        $this->get($page)->assertOk()->assertSee('কফি')->assertDontSee('৭৭৭')->assertDontSee('৬,০০০');
        $this->from($page)->post(route('panel.hotel_bills.charge', $stay), $this->form(['goods' => [['item_id' => $tea, 'qty' => '1', 'rate' => '10']]]))->assertSessionHasErrors('goods.0.rate');
        $this->post(route('panel.hotel_bills.charge', $stay), $this->form(['goods' => [['item_id' => $tea, 'qty' => '1']]]))->assertSessionHasNoErrors();

        foreach (['index', 'report'] as $name) {
            $this->get(route('panel.hotel_bills.'.$name))->assertForbidden();
        }

        foreach (['checkout', 'paper', 'cancel'] as $name) {
            $this->get(route('panel.hotel_bills.'.$name, $stay))->assertForbidden();
        }

        $this->post(route('panel.hotel_bills.pay', $stay), $this->form(['paid' => '10']))->assertForbidden();

        // Sees the booking and no sum, also not in the HTML.
        $this->only(['service.hotel.booking.view']);
        $this->get(route('panel.hotel_stays.show', $stay))->assertOk()->assertDontSee('৭৭৭')->assertDontSee('৬,০০০')->assertDontSee('টাকার হিসাব');

        // Sees the sums and writes nothing.
        $this->only(self::VIEW);
        $this->get(route('panel.hotel_stays.show', $stay))->assertOk()->assertSee('৭৭৭')->assertDontSee(route('panel.hotel_bills.pay', $stay));
        $this->get(route('panel.hotel_bills.room'))->assertForbidden();
        $this->post(route('panel.hotel_bills.uncharge', [$stay, $charge]), $this->form(['reason' => 'ভুল লেখা']))->assertForbidden();

        // The desk takes money and checks out; giving back, taking back and the rules stay with the manager.
        $this->only([...self::VIEW, 'service.hotel.bill.record']);
        $this->get(route('panel.hotel_bills.checkout', $stay))->assertOk();
        $this->get(route('panel.hotel_bills.rules'))->assertForbidden();
        $this->post(route('panel.hotel_bills.back_in', $stay), $this->form(['reason' => 'ভুল লেখা']))->assertForbidden();
        $this->post(route('panel.hotel_bills.settle', $stay), $this->form(['back' => '1']))->assertForbidden();
        $this->clock('2026-12-31 10:00');
        $this->from(route('panel.hotel_bills.checkout', $stay))->post(route('panel.hotel_bills.checkout.save', $stay), $this->form(['discount_type' => 'percent', 'discount_value' => '99']))->assertSessionHasErrors('discount_value');
        $this->assertSame(HotelStay::IN, $stay->fresh()->state);
        $this->post(route('panel.hotel_bills.checkout.save', $stay), $this->form(['paid' => '100']))->assertSessionHasNoErrors();
        $this->assertSame(HotelStay::OUT, $stay->fresh()->state);
    }

    /** The words on a credit limit say what the guest owes: not to the kitchen, which sees no sum of a guest. */
    public function test_a_credit_limit_does_not_tell_the_kitchen_what_the_guest_owes(): void
    {
        $stay = $this->inHouse();
        StayMoney::charge($stay, $this->form(['services' => [['kind' => 'other', 'name' => 'হিটার', 'qty' => '1', 'rate' => '777']]]), $this->by);
        $this->karim->forceFill(['credit_limit_paisa' => 80000])->save();
        $page = route('panel.hotel_bills.room', ['room' => $this->room('101')]);
        $write = fn () => $this->from($page)->post(route('panel.hotel_bills.charge', $stay), $this->form(['services' => [['kind' => 'laundry', 'name' => '', 'qty' => '1', 'rate' => '100']]]))->assertRedirect($page);

        $this->only(['service.hotel.bill.record']);
        $write()->assertSessionHasErrors(['override_reason' => __('hotel_bills.errors.credit_limit_blocked')]);
        $this->get($page)->assertOk()->assertDontSee('৮৭৭')->assertDontSee('৮০০');
        $this->only(['service.hotel.bill.record', 'core.party.credit_limit.approve']);
        $write()->assertSessionHasErrors(['override_reason' => __('hotel_bills.errors.credit_limit_reason')]);
        // Who sees the bill is told the sum, as at the counter.
        $this->only([...self::VIEW, 'service.hotel.bill.record']);
        $write()->assertSessionHas('error', fn (string $m) => str_contains($m, '৮৭৭'));
    }

    public function test_the_stay_of_another_hotel_is_not_there(): void
    {
        $stay = $this->inHouse();
        $charge = StayMoney::charge($stay, $this->form(['services' => [['kind' => 'other', 'name' => 'হিটার', 'qty' => '1', 'rate' => '777']]]), $this->by);
        $this->signInOwner('hotel');

        foreach (['checkout', 'paper', 'cancel'] as $name) {
            $this->get(route('panel.hotel_bills.'.$name, $stay))->assertNotFound();
        }

        foreach (['pay', 'charge', 'nights', 'checkout.save', 'back_in', 'cancel.save', 'settle'] as $name) {
            $this->post(route('panel.hotel_bills.'.$name, $stay), $this->form(['paid' => '1']))->assertNotFound();
        }

        $this->post(route('panel.hotel_bills.uncharge', [$stay, $charge]), $this->form(['reason' => 'ভুল লেখা']))->assertNotFound();
    }

    public function test_every_page_in_english_and_the_report(): void
    {
        StayRules::save($this->hotel, ['check_in' => '2 pm', 'check_out' => '11 am', 'advance_type' => 'percent', 'advance_value' => '50', 'cancel' => [['days' => 3, 'percent' => '10', 'words' => null], ['days' => 0, 'percent' => '50', 'words' => null]], 'no_show' => '100', 'words' => 'x']);
        $stay = $this->inHouse(['leave_on' => '2027-01-02']);
        $late = $this->stay(['arrive_on' => '2026-12-29', 'rooms' => [$this->room('102')]]);
        $dorm = $this->inHouse(['rooms' => [$this->room('301')], 'leave_on' => '2026-12-30']);
        StayMoney::take($stay, $this->form(['amount' => '9000']), $this->by);
        StayMoney::charge($stay, $this->form(['services' => [['kind' => 'other', 'name' => 'Heater', 'qty' => '1', 'rate' => '10']]]), $this->by);
        $this->clock('2026-12-31 10:00');
        StayMoney::billNights($stay, '2026-12-31', $this->by);
        $this->only([...self::VIEW, 'service.hotel.bill.record', 'service.hotel.bill.manage', 'core.report.report.export']);
        $pages = [route('panel.hotel_bills.report'), route('panel.hotel_bills.rules'), route('panel.hotel_bills.room'), route('panel.hotel_bills.room', ['room' => $this->room('101')]), route('panel.hotel_bills.room', ['room' => $this->room('101'), 'from' => 'stay']),
            route('panel.hotel_bills.checkout', $stay), route('panel.hotel_bills.checkout', $dorm), route('panel.hotel_bills.paper', $stay), route('panel.hotel_bills.cancel', $late), route('panel.hotel_bills.cancel', ['hotelStay' => $late, 'state' => 'no_show']), route('panel.hotel_stays.show', $stay), route('panel.hotel_stays.show', $late),
            ...array_map(fn ($t) => route('panel.hotel_bills.index', ['tab' => $t]), ['house', 'left', 'advance', 'back'])];

        foreach (['en', 'bn'] as $language) {
            foreach ($pages as $page) {
                $this->withSession(['locale' => $language])->get($page)->assertOk()->assertDontSee('hotel_bills.')->assertDontSee('hotel_stays.')->assertDontSee('1711555222');
            }
        }

        $this->get(route('panel.hotel_bills.report', ['period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-31']))->assertOk()->assertSee('১২-২০২৬')->assertDontSee('করিম');

        foreach (['pdf', 'xlsx', 'csv'] as $format) {
            $this->get(route('panel.hotel_bills.report', ['export' => $format]))->assertOk();
        }
    }

    public function test_the_dashboard_of_a_hotel(): void
    {
        $this->inHouse(['leave_on' => '2026-12-30']);
        $this->stay(['rooms' => [$this->room('102')]]);
        $this->get(route('panel.home'))->assertOk()->assertSee('আজ হোটেলে')->assertSee('৪ টির মধ্যে ২ টি')->assertSee(route('panel.hotel_bills.room'))->assertSee('রুমের ক্যালেন্ডার')->assertDontSee('panel.dashboard.first')->assertDontSee('hotel_bills.');
    }

    public function test_the_demo_is_safe_to_run_again(): void
    {
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(HotelDemoSeeder::class);
        $this->seed(HotelDemoSeeder::class);
        $demo = HotelDemoSeeder::business();
        $money = StayMoney::figuresOf($demo, $all = Stays::query($demo)->get());
        // Those of the online agent (HotelAgentDemo) come on top.
        $this->assertEqualsCanonicalizing(['out', 'out', 'in', 'booked', 'booked', 'cancelled'], $all->whereNull('agent_id')->pluck('state')->all());
        $out = $all->where('state', HotelStay::OUT)->map(fn (HotelStay $s) => $money[(string) $s->getKey()]);
        // One owes a part, one paid all; nothing of them is left without a bill.
        $this->assertSame(0, $out->sum('to_bill'));
        $this->assertGreaterThan(0, $out->where('due', 0)->count());
        $this->assertGreaterThan(0, $out->where('due', '>', 0)->count());
        $this->assertSame((int) collect($money)->sum(fn ($m) => $m['billed'] - $m['paid']), (int) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('accounts.business_id', $demo->id)->where('accounts.code', '1100')->whereIn('ledger_lines.party_id', $all->pluck('party_id'))->sum(DB::raw('debit - credit')));
        $this->assertSame([], DB::table('party_roles')->join('parties', 'parties.id', '=', 'party_roles.party_id')->where('parties.business_id', $demo->id)->where('role_key', 'worker')->pluck('party_id')->all());

        // After a rollback of the tables of the hotel and a new run nothing fails and no paper is written twice.
        $papers = DB::table('vouchers')->where('business_id', $demo->id)->count();
        $this->assertGreaterThan(5, $papers);
        DB::table('hotel_stays')->where('business_id', $demo->id)->delete();
        $this->seed(HotelDemoSeeder::class);
        $this->assertSame($papers, DB::table('vouchers')->where('business_id', $demo->id)->count());
    }
}
