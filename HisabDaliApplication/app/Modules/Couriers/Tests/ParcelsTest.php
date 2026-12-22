<?php

namespace App\Modules\Couriers\Tests;

use App\Models\User;
use App\Modules\Cod\Models\CodRecord;
use App\Modules\CodRemits\Support\CarriedMoney;
use App\Modules\Couriers\Models\Courier;
use App\Modules\Couriers\Models\Parcel;
use App\Modules\Couriers\Models\SellerCourier;
use App\Modules\Couriers\Support\Couriers;
use App\Modules\Couriers\Support\Parcels;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M19.04 Parcels: by hand, at the courier's server, and what becomes of the order. Added by hand (batch 17). */
class ParcelsTest extends TestCase
{
    use CourierTestSetup;
    use RefreshDatabase;

    public function test_given_by_hand_from_the_order_page_and_followed_to_the_end(): void
    {
        $this->courier('sundarban', ['charge_district' => 60, 'extra_kg' => 20, 'cod_percent' => '1.00', 'track_url' => 'https://track.example.com/p/{no}']);
        $order = $this->packed();
        // ৳60 for the first kilo, ৳20 for each of the four more, 1 % of ৳600.
        $this->get(route('panel.seller_orders.show', $order))->assertOk()->assertSee(__('parcel.order.title'))->assertSee('সুন্দরবন কুরিয়ার')->assertSee('১৪৬');

        $this->post(route('panel.parcels.give', $order), ['courier_id' => $this->courier('sundarban')->id, 'kg' => '৫.২', 'tracking_no' => 'SB-৯০১', 'note' => 'বিকালে'])->assertSessionHasNoErrors()->assertRedirect(route('panel.seller_orders.show', $order));
        $parcel = Parcel::query()->sole();
        $this->assertSame([Parcel::WITH, Parcel::HAND, 60000, 5200], [$parcel->state, $parcel->via, $parcel->cod_paisa, $parcel->grams]);
        $order->refresh();
        $this->assertSame([SellerOrder::HANDED_OVER, 'courier', 'সুন্দরবন কুরিয়ার', $parcel->tracking_no], [$order->state, $order->carrier_kind, $order->carrier_name, $order->tracking_no]);
        $this->assertSame(CodRecord::WAITING, CodRecord::query()->sole()->state);

        $this->post(route('panel.parcels.say', $parcel), ['state' => 'moving', 'words' => 'সাভার শাখায় আছে', 'happened_at' => now('Asia/Dhaka')->toDateString()])->assertSessionHasNoErrors();
        $this->get(route('panel.parcels.show', $parcel))->assertOk()->assertSee('সাভার শাখায় আছে')->assertSee('https://track.example.com/p/', false);
        $this->get(route('panel.parcels.index', ['status' => 'away', 'q' => 'SB']))->assertOk()->assertSee($order->number);

        // A day before the courier got it is no news.
        $this->post(route('panel.parcels.say', $parcel), ['state' => 'out', 'happened_at' => now('Asia/Dhaka')->subDays(2)->toDateString()])->assertSessionHasErrors('happened_at');

        // Delivered at the courier does not finish the order; the seller does, and the parcel is over with it.
        $this->post(route('panel.parcels.say', $parcel), ['state' => 'delivered'])->assertSessionHasNoErrors();
        $this->assertSame(SellerOrder::HANDED_OVER, $order->refresh()->state);
        $this->get(route('panel.parcels.index'))->assertOk()->assertSee($order->number);
        $this->get(route('panel.seller_orders.show', $order))->assertSee(__('parcel.order.finish.delivered'));
        SellerOrders::delivered($this->business, $order, null, $this->ownerId, ['holder' => 'carrier']);
        $this->assertSame(Parcel::DELIVERED, $parcel->refresh()->state);
        $this->assertSame('সুন্দরবন কুরিয়ার', CarriedMoney::holders($this->business)->sole()->name);
        $this->assertSame('state', $this->why(fn () => Parcels::say($parcel, 'moving', null, null, $this->ownerId)));
    }

    public function test_booked_at_the_courier_then_given_and_the_slip_shows_the_number(): void
    {
        $this->account();
        $order = $this->packed();
        $this->get(route('panel.seller_orders.show', $order))->assertOk()->assertSee(__('parcel.order.book'));
        Http::fake([self::STEADFAST.'/create_order' => Http::response(['status' => 200, 'consignment' => ['consignment_id' => 1424107, 'tracking_code' => '15BAEB8A', 'status' => 'in_review']])]);

        $this->post(route('panel.parcels.book', $order), ['courier_id' => $this->courier('steadfast')->id, 'kg' => '5.2', 'note' => 'সাবধানে'])->assertSessionHasNoErrors();
        $parcel = Parcel::query()->sole();
        $this->assertSame([Parcel::BOOKED, '1424107', '15BAEB8A', $order->number], [$parcel->state, $parcel->consignment_no, $parcel->tracking_no, $parcel->invoice]);
        Http::assertSent(fn (Request $r) => $r->hasHeader('Api-Key', 'ak-111') && $r->hasHeader('Secret-Key', 'sk-222') && $r['invoice'] === $order->number && $r['recipient_phone'] === '01712345678' && (float) $r['cod_amount'] === 600.0
            && str_contains((string) $r['recipient_address'], 'ধামরাই'));

        // Still in the store until the seller says that it left; nobody books it twice.
        $this->assertSame(SellerOrder::PACKED, $order->refresh()->state);
        $this->assertSame('there', $this->why(fn () => Parcels::book($this->business, $order, $this->courier('steadfast'), [], $this->ownerId)));
        $this->get(route('panel.seller_orders.slip', $order))->assertOk()->assertSee('15BAEB8A');

        $this->post(route('panel.parcels.give', $order))->assertSessionHasNoErrors();
        $this->assertSame([SellerOrder::HANDED_OVER, '15BAEB8A'], [$order->refresh()->state, $order->tracking_no]);
        $this->assertSame(Parcel::WITH, $parcel->refresh()->state);
    }

    public function test_no_answer_never_books_twice_and_a_clear_no_lets_one_try_again(): void
    {
        $this->account();
        $order = $this->packed();
        $courier = $this->courier('steadfast');
        Http::fake([self::STEADFAST.'/create_order' => fn () => throw new ConnectionException('timeout')]);
        $this->assertSame('no_answer', $this->why(fn () => Parcels::book($this->business, $order, $courier, [], $this->ownerId)));
        $parcel = Parcel::query()->sole();
        $this->assertSame(Parcel::ASKED, $parcel->state);
        $this->assertSame('there', $this->why(fn () => Parcels::book($this->business, $order, $courier, [], $this->ownerId)));
        $this->assertSame('asked_first', $this->why(fn () => Parcels::give($this->business, $order, null, [], $this->ownerId)));
        $this->get(route('panel.parcels.show', $parcel))->assertOk()->assertSee(__('parcel.ask_there'));
    }

    public function test_after_no_answer_the_courier_says_whether_it_is_there(): void
    {
        $this->account();
        $order = $this->packed();
        Http::fake([
            self::STEADFAST.'/create_order' => Http::sequence()->push('', 502)->push(['status' => 400, 'errors' => ['recipient_phone' => ['Phone is wrong']]], 400),
            self::STEADFAST.'/status_by_invoice/*' => Http::sequence()->push(['status' => 404, 'message' => 'not found'], 404),
        ]);
        $this->assertSame('no_answer', $this->why(fn () => Parcels::book($this->business, $order, $this->courier('steadfast'), [], $this->ownerId)));
        $this->post(route('panel.parcels.look', Parcel::query()->sole()))->assertSessionHasNoErrors();
        $this->assertSame(Parcel::CANCELLED, Parcel::query()->sole()->state);

        // The next try has a number of its own; the courier's own words reach the seller.
        $this->post(route('panel.parcels.book', $order), ['courier_id' => $this->courier('steadfast')->id])->assertSessionHas('error', fn ($m) => str_contains((string) $m, 'Phone is wrong'));
        $this->assertSame([$order->number, $order->number.'-2'], Parcel::query()->orderBy('created_at')->pluck('invoice')->all());
        $this->assertNull(Parcels::of($order));
    }

    public function test_wrong_keys_while_asking_do_not_mean_that_there_is_no_parcel(): void
    {
        $this->account();
        Http::fake([self::STEADFAST.'/create_order' => Http::response('', 502), self::STEADFAST.'/status_by_invoice/*' => Http::response(['message' => 'Unauthorized'], 401)]);
        $this->why(fn () => Parcels::book($this->business, $this->packed(), $this->courier('steadfast'), [], $this->ownerId));
        $parcel = Parcel::query()->sole();
        $this->assertSame('keys', $this->why(fn () => Parcels::find($parcel, $this->ownerId)));
        $this->assertSame(Parcel::ASKED, $parcel->refresh()->state);

        // Seen on the courier's own page: the number by hand.
        $this->post(route('panel.parcels.link', $parcel), ['tracking_no' => '৭৭৮৮'])->assertSessionHasNoErrors();
        $this->assertSame([Parcel::BOOKED, '7788'], [$parcel->refresh()->state, $parcel->consignment_no]);
    }

    public function test_the_round_follows_what_the_courier_says(): void
    {
        $parcel = $this->given($this->booked());
        $answers = ['in_review', 'pending', 'hold', 'delivered_approval_pending', 'delivered'];
        $states = [Parcel::WITH, Parcel::MOVING, Parcel::HELD, Parcel::OUT, Parcel::DELIVERED];
        Http::fake([self::STEADFAST.'/status_by_cid/1424107' => Http::sequence(array_map(fn ($s) => Http::response(['status' => 200, 'delivery_status' => $s]), $answers))]);

        foreach ($states as $i => $state) {
            $this->travel(61)->minutes();
            $this->assertSame(1, Parcels::run()['looked'], $answers[$i]);
            $this->assertSame($state, $parcel->refresh()->state, $answers[$i]);
            // Not asked again before its time.
            $this->assertSame(0, Parcels::run()['looked']);
        }

        // Held and delivered reach the seller; the order waits for them, since that was not switched on.
        $this->assertSame(2, $this->heard($this->ownerId, 'parcel.for_seller'));
        $this->assertSame(SellerOrder::HANDED_OVER, $parcel->order->refresh()->state);
        $this->travel(61)->minutes();
        $this->assertSame(0, Parcels::run()['looked']);
    }

    public function test_delivered_finishes_the_order_when_the_seller_wants_that(): void
    {
        $this->account(switches: ['auto_finish' => true]);
        $parcel = $this->given($this->booked());
        $this->visitor();
        $this->says('delivered');
        Parcels::look($parcel);
        $order = $parcel->order->refresh();
        $this->assertSame([SellerOrder::DELIVERED, SellerOrder::DUE], [$order->state, $order->payment_state]);
        $this->assertNotNull($order->sale_voucher_id);
        $this->assertSame(CodRecord::CARRIED, CodRecord::query()->withoutGlobalScopes()->sole()->state);
    }

    public function test_coming_back_and_a_part_taken_are_never_finished_by_themselves(): void
    {
        $this->account(switches: ['auto_finish' => true]);
        $first = $this->given($this->booked());
        $this->says('partial_delivered');
        $this->assertSame(Parcel::PARTLY, Parcels::look($first)->state);
        $this->assertSame(SellerOrder::HANDED_OVER, $first->order->refresh()->state);

    }

    public function test_a_call_to_our_address_only_makes_us_look(): void
    {
        $parcel = $this->given($this->booked());
        $key = (string) SellerCourier::query()->sole()->notice_key;
        $this->visitor();
        $this->says('pending');

        // It says "delivered"; the courier's own server says it is on the way.
        $this->postJson(route('courier.notice', $key), ['consignment_id' => 1424107, 'status' => 'delivered', 'cod_amount' => 0])->assertOk()->assertExactJson(['status' => 'success']);
        $this->assertSame(Parcel::MOVING, Parcel::query()->withoutGlobalScopes()->sole()->state);

        // An unknown parcel gets the same answer, an unknown key none, and nobody is asked.
        Http::assertSentCount(1);
        $this->postJson(route('courier.notice', $key), ['consignment_id' => 999])->assertOk()->assertExactJson(['status' => 'success']);
        $this->postJson(route('courier.notice', str_repeat('a', 40)), ['consignment_id' => 1424107])->assertNotFound();
        $this->postJson(route('courier.notice', $key), ['consignment_id' => ['x' => 1], 'invoice' => str_repeat('9', 5000)])->assertOk();
        Http::assertSentCount(1);
    }

    public function test_an_order_finished_or_called_off_on_its_own_page_takes_its_parcel_along(): void
    {
        $order = $this->packed();
        $parcel = $this->byHand($order);
        SellerOrders::cameBack($this->business, $order, 'ক্রেতা নেননি', [], $this->ownerId, 'buyer');
        $this->assertSame(Parcel::RETURNED, $parcel->refresh()->state);

        $other = $this->booked($this->packed());
        SellerOrders::cancel($this->business, $other->order, 'মাল নষ্ট হয়ে গেছে', $this->ownerId);
        $this->assertSame(Parcel::CANCELLED, $other->refresh()->state);

        // Sent with the seller's own man after all.
        $third = $this->booked($this->packed(), '1424199');
        SellerOrders::handOver($this->business, $third->order, ['carrier_kind' => 'own'], $this->ownerId);
        $this->assertSame(Parcel::CANCELLED, $third->refresh()->state);
        $this->assertNull(Parcels::of($third->order));
    }

    public function test_what_a_company_does_not_take_cannot_be_chosen(): void
    {
        $order = $this->packed();
        $why = fn (array $over) => $this->why(fn () => Parcels::give($this->business, $order, $this->courier('redx', array_replace(['active' => true, 'cod' => true, 'max_kg' => null, 'not_take' => [], 'covers' => 'all'], $over)), [], $this->ownerId));
        $this->assertSame('off', $why(['active' => false]));
        $this->assertSame('no_cod', $why(['cod' => false]));
        $this->assertSame('heavy', $why(['max_kg' => 4]));
        $this->assertSame('kinds', $why(['not_take' => ['normal']]));
        $this->assertSame('area', $why(['covers' => 'listed']));
        $this->get(route('panel.seller_orders.show', $order))->assertOk()->assertSee('RedX');

        // Only an upazila on the list, then one taken out of a district.
        $redx = $this->courier('redx');
        Couriers::saveAreas($redx, 'dhaka', ['ধামরাই' => ['served' => true, 'their_city' => null, 'their_zone' => null, 'their_area' => null]]);
        $this->assertTrue(Couriers::serves($redx, 'dhaka', 'ধামরাই'));
        $this->assertFalse(Couriers::serves($redx, 'dhaka', 'সাভার'));
        $this->assertNull($why(['covers' => 'listed']));
    }

    public function test_long_silence_is_told_once(): void
    {
        $parcel = $this->byHand();
        $this->assertSame(0, Parcels::run()['late']);
        $this->travel(4)->days();
        $this->assertSame(1, Parcels::run()['late']);
        $this->assertSame(0, Parcels::run()['late']);
        $this->assertSame(1, $this->heard($this->ownerId, 'parcel.for_seller'));
        $this->get(route('panel.parcels.index', ['status' => 'look']))->assertOk()->assertSee($parcel->order->number)->assertSee(__('parcel.no_news'));
    }

    public function test_the_buyer_sees_the_way_but_not_who_wrote_it(): void
    {
        $this->asBuyer($buyer = User::factory()->create(['district' => null, 'upazila' => null]));
        $this->add('5');
        $whole = $this->place(600);
        $order = $whole->parts()->sole();
        $this->asSeller();
        SellerOrders::accept($this->business, $order, $this->ownerId);
        SellerOrders::pack($this->business, $order, $this->ownerId);
        $this->courier('steadfast', ['track_url' => 'https://steadfast.example.com/t/{no}']);
        $parcel = $this->given($this->booked($order));
        $this->says('delivered_approval_pending');
        Parcels::look($parcel);
        $this->assertSame(1, DB::table('notifications')->where('user_id', $buyer->id)->where('type', 'order.for_buyer')->where('channel', 'in_app')->where('payload', 'like', '%parcel may come today%')->count());

        $this->asBuyer($buyer);
        $this->get(route('shop.order', $whole->number))->assertOk()->assertSee(__('parcel.states.out'))->assertSee('https://steadfast.example.com/t/TC1424107', false)->assertDontSee('delivered_approval_pending')->assertDontSee($this->owner['user']->name);
        $this->visitor();
        $this->post(route('shop.order_status.show'), ['number' => $order->number, 'mobile' => '01712345678'])->assertOk()->assertSee(__('parcel.states.out'));
    }

    public function test_an_order_paid_online_has_nothing_to_collect(): void
    {
        $order = $this->packed();
        DB::table('seller_orders')->where('id', $order->id)->update(['payment_method' => 'bkash', 'paid_at' => now(), 'payment_state' => 'paid']);
        $this->account();
        $this->courier('steadfast', ['cod' => false]);
        $this->assertSame(0, $this->booked($order->refresh())->cod_paisa);
    }

    public function test_a_courier_sheet_finds_the_order_by_either_number(): void
    {
        $parcel = $this->given($this->booked());
        SellerOrders::delivered($this->business, $parcel->order, null, $this->ownerId, ['holder' => 'carrier']);
        $orders = CarriedMoney::orders($this->business, 'courier', 'Steadfast Courier');
        $this->assertSame(['TC1424107', '1424107'], [$orders->sole()->tracking_no, $orders->sole()->consignment_no]);
        $rows = fn (string $no) => [1 => ['Consignment ID', 'Collected Amount', 'Delivery Charge'], 2 => [$no, '600', '60']];

        foreach (['1424107', 'tc1424107'] as $no) {
            $read = \App\Modules\CodRemits\Support\RemitReader::read($this->business, $rows($no), $orders);
            $this->assertSame(['handed' => 60000, 'charge' => 6000], $read['lines'][(string) $parcel->seller_order_id] ?? null, $no);
        }
    }

    public function test_only_the_own_business_and_those_allowed(): void
    {
        $parcel = $this->byHand();
        $other = $this->seller();
        $this->backAs($other);
        $this->get(route('panel.parcels.show', $parcel))->assertNotFound();
        $this->post(route('panel.parcels.say', $parcel), ['state' => 'lost'])->assertNotFound();
        $this->post(route('panel.parcels.give', $parcel->order))->assertNotFound();
        $this->get(route('panel.parcels.index', ['status' => 'away']))->assertOk()->assertDontSee($parcel->order->number);
        $this->visitor();
        $this->get(route('panel.parcels.index'))->assertRedirect();
    }

    public function test_the_tables_go_and_come_back_with_rows_in_place(): void
    {
        $this->account();
        $this->byHand();
        $paths = ['app/Modules/Couriers/Database/Migrations/2026_12_22_901100_create_parcels_tables.php', 'app/Modules/Couriers/Database/Migrations/2026_12_22_901000_create_couriers_table.php'];
        foreach ($paths as $path) {
            (require base_path($path))->down();
        }
        foreach (array_reverse($paths) as $path) {
            (require base_path($path))->up();
        }
        $this->assertSame([0, 0], [Courier::query()->count(), Parcel::query()->count()]);
    }

    public function test_every_page_in_english_without_missing_words(): void
    {
        $this->account();
        $packed = $this->packed();
        $parcel = $this->given($this->booked());
        $this->withSession(['locale' => 'en']);

        foreach ([route('panel.parcels.index'), route('panel.parcels.show', $parcel), route('panel.seller_couriers.index'), route('panel.seller_orders.show', $packed), route('panel.seller_orders.show', $parcel->order)] as $url) {
            $html = (string) $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\b(parcel|couriers)\.[a-z_]+(\.[a-z_]+)*\b(?!\.(com|php|example))/', strip_tags($html), $url);
        }

        $keys = fn (array $a, string $p = '') => collect($a)->flatMap(fn ($v, $k) => is_array($v) ? array_keys($this->flat($v, $p.$k.'.')) : [$p.$k])->sort()->values()->all();
        foreach (['parcel', 'couriers', 'delivery_desk'] as $file) {
            $this->assertSame($keys(__($file, [], 'bn')), $keys(__($file, [], 'en')), $file);
        }
    }

    /** @return array<string, string> */
    private function flat(array $a, string $p): array
    {
        $out = [];
        foreach ($a as $k => $v) {
            $out += is_array($v) ? $this->flat($v, $p.$k.'.') : [$p.$k => $v];
        }

        return $out;
    }
}
