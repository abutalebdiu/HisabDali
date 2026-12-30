<?php

namespace App\Modules\ExpiryWatch\Tests;

use App\Models\BusinessModule;
use App\Models\Voucher;
use App\Modules\ExpiryWatch\Support\ExpiredSaleException;
use App\Modules\FarmerCredits\Support\FarmerBatches;
use App\Modules\FarmerCredits\Support\Farmers;
use App\Modules\FeedGoods\Models\FeedGood;
use App\Modules\FeedGoods\Tests\ShopSetup;
use App\Modules\Lots\Models\Lot;
use App\Modules\Notifications\Models\Notification;
use App\Modules\OnlineStock\Models\StockOnWay;
use App\Modules\OnlineStock\Support\Allotments;
use App\Modules\OnlineStock\Support\OnlineMath;
use App\Modules\OnlineStock\Support\OnTheWay;
use App\Modules\OnlineStock\Support\Reservations;
use App\Modules\Pos\Support\PosOutlets;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\Stores;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M60.04 Every way goods reach a buyer meets the same stop; every other way out stays open. The clock stands at 22 December 2026. Added by hand (batch 37). */
class SalePathsTest extends TestCase
{
    use RefreshDatabase;
    use ShopSetup { setUp as shopSetUp; }

    private const ORDER = ['type' => 'order', 'id' => '1001', 'label' => 'ORD-26-00001'];

    private FeedGood $drug;

    private FeedGood $feed;

    protected function setUp(): void
    {
        $this->shopSetUp();
        $company = (string) $this->company('Sobuj Vet')->party_id;
        $this->drug = $this->goods('Worm drug', ['kind' => 'medicine'], ['base_unit_id' => $this->unit('piece'), 'pack_unit_id' => null, 'pack_factor' => null, 'sell_price' => '45']);
        $this->feed = $this->goods('Layer feed');
        $this->buy($company, $this->drug, '2026-11-01', '10', '35', ['unit_id' => $this->unit('piece'), 'batch_no' => 'OLD', 'expiry_date' => '2026-12-10']);
        $this->buy($company, $this->feed, '2026-11-01', '4', '3000', ['batch_no' => 'OLDFEED', 'expiry_date' => '2026-12-12']);
    }

    private function left(string $lot): float
    {
        return (float) Lot::query()->where('lot_no', $lot)->value('qty_balance');
    }

    public function test_the_counter(): void
    {
        $outlet = PosOutlets::ensureDefault($this->business, (string) $this->user->id);
        $bill = fn (FeedGood $g, string $unit, string $sum) => ['kind' => 'retail', 'party_id' => null, 'items' => [['item_id' => (string) $g->item_id, 'unit_id' => $this->unit($unit), 'qty' => '1', 'rate' => $sum, 'discount_type' => 'amount', 'discount_value' => null]], 'bill_discount_type' => 'amount', 'bill_discount_value' => null, 'payments' => [['account_id' => $this->account('1010'), 'amount' => $sum]], 'auto_pay' => false];
        $this->assertStringContainsString('Worm drug', (string) json_encode($this->postJson(route('panel.pos.store', $outlet), $bill($this->drug, 'piece', '45'))->assertStatus(422)->json(), JSON_UNESCAPED_UNICODE));
        $this->postJson(route('panel.pos.store', $outlet), $bill($this->feed, 'kg', '65'))->assertStatus(422);
        $this->assertSame([0, 10.0, 200.0], [Voucher::query()->where('voucher_type', 'sale')->count(), $this->left('OLD'), $this->left('OLDFEED')]);
    }

    public function test_the_credit_of_a_farmer(): void
    {
        $farm = Farmers::add($this->business, ['party_name' => 'রহিম পোল্ট্রি', 'keeps' => 'poultry'], (string) $this->user->id);
        $batch = FarmerBatches::add($farm, ['name' => 'এক', 'started_on' => '2026-11-10', 'sells_on' => '2026-12-31'], (string) $this->user->id);
        $url = route('panel.farmer_credits.give.store', $farm->party_id);
        $form = fn (FeedGood $g, string $unit, array $more = []) => $more + ['form_key' => (string) Str::uuid(), 'batch_id' => (string) $batch->id, 'done_on' => '2026-12-22', 'lines' => [['what' => $g->item_id.':'.$this->unit($unit), 'qty' => '১']]];
        $this->from(route('panel.farmer_credits.give', $farm->party_id))->post($url, $form($this->drug, 'piece', ['expired_ok' => '1', 'expired_note' => 'জানে']))->assertSessionHas('error');
        $this->followingRedirects()->from(route('panel.farmer_credits.give', $farm->party_id))->post($url, $form($this->feed, 'kg'))->assertOk()->assertSee('name="expired_ok"', false);
        $this->assertSame(0, Voucher::query()->where('voucher_type', 'sale')->count());
        $this->post($url, $form($this->feed, 'kg', ['expired_ok' => '1', 'expired_note' => 'খামারি জেনে নিলেন']))->assertSessionHasNoErrors();
        $this->assertSame([10.0, 199.0], [$this->left('OLD'), $this->left('OLDFEED')]);
    }

    public function test_an_order_does_not_leave_the_shop_and_one_on_the_way_is_booked_and_told(): void
    {
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $this->business->id, 'module' => 'M15'], ['enabled' => true]);
        $store = Stores::ensureDefault($this->business);
        Allotments::save($this->business, ['x' => ['item_id' => (string) $this->drug->item_id, 'store_id' => (string) $store->id, 'mode' => OnlineMath::FIXED, 'qty' => 10000, 'safety' => 0]], (string) $this->user->id);
        $hold = function (string $key) use ($store) {
            Reservations::hold($this->business, [['item' => $this->drug->item, 'store' => $store, 'qty_base' => 2000]], ['id' => $key] + self::ORDER, 'order-100'.$key);
            Reservations::confirm($this->business, 'order-100'.$key);
        };
        // Batch 51: an order cannot be made for it any more; one that was made while it was good stays, and does not leave the shop.
        try {
            $hold('A');
            $this->fail('It is out of date.');
        } catch (\App\Modules\OnlineStock\Support\OnlineStockException $e) {
            $this->assertSame('not_enough', $e->reason);
        }
        DB::table('lots')->where('lot_no', 'OLD')->update(['expires_on' => '2026-12-30']);
        $hold('A');
        DB::table('lots')->where('lot_no', 'OLD')->update(['expires_on' => '2026-12-10']);

        try {
            OnTheWay::send($this->business, ['id' => 'A'] + self::ORDER, (string) $this->user->id);
            $this->fail('It may not leave.');
        } catch (ExpiredSaleException $e) {
            $this->assertSame('never', $e->reason);
        }

        $this->assertSame([10.0, 0], [$this->left('OLD'), StockOnWay::query()->count()]);

        // Good when it left, over when the buyer took it: it is the buyer's already.
        DB::table('lots')->where('lot_no', 'OLD')->update(['expires_on' => '2026-12-23']);
        OnTheWay::send($this->business, ['id' => 'A'] + self::ORDER, (string) $this->user->id);
        $this->clockAt('2026-12-25 12:00');
        OnTheWay::deliver($this->business, ['id' => 'A'] + self::ORDER, fn ($ways, $from) => SalesService::createSale($this->business, ['voucher_date' => '2026-12-25', 'party_id' => null, 'items' => [['item_id' => (string) $this->drug->item_id, 'qty' => '2', 'unit_id' => $this->unit('piece'), 'rate' => '45', 'stock_location_id' => (string) $from->id]], 'payments' => [['account_id' => $this->account('1010'), 'amount' => '90']]], (string) $this->user->id), [], (string) $this->user->id);
        $this->assertSame(8.0, $this->left('OLD'));
        $this->assertSame(1, Notification::query()->withoutGlobalScopes()->where('type', 'feed_shop.expiry')->where('channel', 'in_app')->count());
    }

    public function test_moving_counting_and_throwing_away_stay_possible(): void
    {
        $store = Stores::ensureDefault($this->business);
        $other = \App\Modules\Stock\Models\StockLocation::query()->forceCreate(['business_id' => $this->business->id, 'name' => 'Back room', 'status' => 'active'] + (\Illuminate\Support\Facades\Schema::hasColumn('stock_locations', 'kind') ? ['kind' => $store->kind] : []));
        StockService::transfer($this->business, $this->drug->item, $store, $other, 3000, ['type' => 'test', 'id' => (string) Str::uuid()], '2026-12-22');
        Adjustments::create($this->business, 'damage', ['item_id' => (string) $this->drug->item_id, 'store_id' => (string) $store->id, 'qty' => '2', 'unit_id' => $this->unit('piece'), 'reason' => 'মেয়াদ শেষ', 'date' => '2026-12-22'], userId: (string) $this->user->id);
        Adjustments::create($this->business, 'count', ['item_id' => (string) $this->drug->item_id, 'store_id' => (string) $store->id, 'qty' => '4', 'unit_id' => $this->unit('piece'), 'reason' => 'গুনে দেখা', 'date' => '2026-12-22'], userId: (string) $this->user->id);
        $this->assertSame(7.0, $this->left('OLD'));
        // Two places: the form asks from which.
        $this->get(route('panel.expiry_watch.away', Lot::query()->where('lot_no', 'OLD')->sole()))->assertOk()->assertSee('Back room');
    }
}
