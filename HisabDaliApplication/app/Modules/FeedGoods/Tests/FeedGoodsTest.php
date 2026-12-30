<?php

namespace App\Modules\FeedGoods\Tests;

use App\Modules\FeedGoods\Models\FeedGood;
use App\Modules\FeedGoods\Support\Goods;
use App\Modules\Items\Models\Item;
use App\Modules\Lots\Models\Lot;
use App\Modules\Sales\Support\SalesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M60.01 Feed and medicine: one form makes the item, its lot and its price; lots by expiry; an old item put on the list. Added by hand (batch 36). */
class FeedGoodsTest extends TestCase
{
    use RefreshDatabase;
    use ShopSetup;

    /** @param array<string, mixed> $data */
    private function add(array $data = []): TestResponse
    {
        return $this->from(route('panel.feed_goods.create'))->post(route('panel.feed_goods.store'), array_replace(['name' => 'লেয়ার ফিড', 'kind' => 'feed', 'base_unit_id' => $this->unit('kg'), 'pack_unit_id' => $this->unit('bag'), 'pack_factor' => '৫০', 'per' => 'pack', 'buy_price' => '৩,০১০', 'sell_price' => '৩,২৫৫', 'opening_date' => '2026-12-22'], $data));
    }

    public function test_one_form_makes_the_item_its_price_and_the_first_lot(): void
    {
        $company = $this->company();
        $this->clean($this->get(route('panel.feed_goods.create')))->assertSee('এখন দোকানে যা আছে');
        $this->add(['company_party_id' => $company->party_id, 'animals' => ['poultry', 'fish'], 'low_stock_qty' => '৪', 'opening_qty' => '১২', 'lot_no' => 'LF-১০১', 'expires_on' => '2027-02-10', 'code' => 'LF50'])->assertSessionHasNoErrors()->assertRedirect();

        $good = FeedGood::query()->with('item')->sole();
        $item = $good->item;
        $this->assertSame(['feed', ['poultry', 'fish'], (string) $company->party_id, null], [$good->kind, $good->animals, (string) $good->company_party_id, $good->company_name]);
        // 3,010 a bag of 50 is 60.20 a kilo; four bags are 200 kilos.
        $this->assertSame(['60.20', '65.10', '200.000', true, true], [$item->buy_price, $item->sell_price, $item->low_stock_qty, (bool) $item->track_lots, (bool) $item->track_expiry]);
        $lot = Lot::query()->sole();
        $this->assertSame(['LF-101', '2027-02-10', 600.0], [$lot->lot_no, $lot->expires_on->toDateString(), (float) $lot->qty_balance]);
        // The first stock is worth exactly 12 bags at 3,010.
        $this->assertSame([-3612000, 600.0], [$this->net('3030'), $item->fresh('stockCost')->stockQty()]);

        $this->clean($this->get(route('panel.feed_goods.index')))->assertSee('লেয়ার ফিড')->assertSee('১২ বস্তা');
        $this->clean($this->get(route('panel.feed_goods.show', $item)))->assertSee('LF-101')->assertSee('মুরগি ও হাঁস, মাছ')->assertDontSee('পশু চিকিৎসক');
        $this->get(route('panel.items.show', $item))->assertOk();
    }

    public function test_medicine_by_the_piece_says_what_the_packet_says_and_asks_for_a_vet(): void
    {
        $this->add(['name' => 'কৃমির ওষুধ', 'kind' => 'medicine', 'base_unit_id' => $this->unit('piece'), 'pack_factor' => '', 'per' => 'base', 'buy_price' => '৩৫.৫০', 'sell_price' => '45', 'company_name' => 'সবুজ ভেট', 'keep_cool' => '1', 'after_days' => 'মাংস ৭ দিন'])->assertSessionHasNoErrors();
        $good = FeedGood::query()->with('item')->sole();
        $this->assertSame(['35.50', null, 'সবুজ ভেট', true, null], [$good->item->buy_price, $good->item->pack_unit_id, $good->companyLabel(), $good->keep_cool, $good->animals]);
        $this->clean($this->get(route('panel.feed_goods.show', $good->item_id)))->assertSee('মাংস ৭ দিন')->assertSee('পশু চিকিৎসক');
        $this->get(route('panel.sales.create'))->assertOk()->assertSee('পশু চিকিৎসক');
        $this->get(route('panel.feed_goods.index', ['cool' => 1]))->assertSee('কৃমির ওষুধ');
        $this->get(route('panel.feed_goods.index', ['company' => 'n:সবুজ ভেট', 'kind' => 'medicine', 'q' => 'কৃমি']))->assertSee('সবুজ ভেট');
        $this->get(route('panel.feed_goods.index', ['kind' => 'feed']))->assertOk()->assertDontSee('কৃমির ওষুধ');
    }

    public function test_what_the_form_refuses(): void
    {
        $this->add(['pack_factor' => ''])->assertSessionHasErrors('pack_factor');
        $this->add(['kind' => 'gun', 'name' => ''])->assertSessionHasErrors(['kind', 'name']);
        $this->add(['opening_qty' => '5', 'buy_price' => ''])->assertSessionHasErrors('buy_price');
        // A lot whose day on the packet is before the day it is counted for.
        $this->add(['opening_qty' => '5', 'expires_on' => '2026-11-01'])->assertSessionHasErrors('lot_no');
        $this->add(['opening_qty' => '5', 'lot_no' => 'a b!'])->assertSessionHasErrors('lot_no');
        $this->assertSame([0, 0], [Item::query()->count(), FeedGood::query()->count()], 'Nothing is left of a form that was refused.');
        $this->add(['company_party_id' => '01900000-0000-7000-8000-000000000000'])->assertSessionHasErrors('company_party_id');
        $this->add(['animals' => 'poultry'])->assertSessionHasErrors('animals');
        $this->add(['name' => ['x'], 'kind' => ['feed'], 'expires_on' => ['x']])->assertSessionHasErrors(['name', 'kind']);
        $this->get(route('panel.feed_goods.create'))->assertOk();
        $this->add()->assertSessionHasNoErrors();
        $this->add(['name' => ' লেয়ার  ফিড'])->assertSessionHasErrors('name');
    }

    public function test_an_old_item_is_put_on_the_list_changed_and_taken_off(): void
    {
        $item = new Item(['item_type' => 'goods', 'name' => 'ভিটামিন', 'category_id' => Goods::categoryId('tool'), 'base_unit_id' => $this->unit('piece'), 'track_stock' => true, 'details' => ['brand' => 'ক'], 'sell_price' => '20']);
        $item->save();
        $this->clean($this->get(route('panel.feed_goods.adopt')))->assertSee('ভিটামিন');
        $data = ['item_id' => $item->id, 'kind' => 'supplement', 'after_days' => 'দুধ ৩ দিন'];
        $this->post(route('panel.feed_goods.adopt.store'), $data)->assertSessionHasNoErrors()->assertRedirect(route('panel.feed_goods.show', $item));
        $this->assertTrue((bool) $item->fresh()->track_expiry);
        $this->post(route('panel.feed_goods.adopt.store'), $data)->assertSessionHasErrors('item_id');
        $this->get(route('panel.feed_goods.adopt'))->assertDontSee('value="'.$item->id.'"', false);

        $this->clean($this->get(route('panel.feed_goods.edit', $item)))->assertSee('দুধ ৩ দিন');
        $this->put(route('panel.feed_goods.update', $item), ['kind' => 'tool', 'note' => 'নতুন'])->assertSessionHasNoErrors();
        $this->assertSame(['tool', null, 'নতুন', 'ক', true], [($g = FeedGood::query()->sole())->kind, $g->after_days, $g->note, $item->fresh()->brand(), (bool) $item->fresh()->track_lots]);
        // Bought from somebody, no company told: the paper of lots names who brought it, as the page does.
        $this->buy((string) $this->company('জামাল ট্রেডার্স')->party_id, $item->fresh(), '2026-12-01', '4', '15', ['unit_id' => $this->unit('piece'), 'batch_no' => 'V1', 'expiry_date' => '2027-03-01']);
        $this->get(route('panel.feed_goods.lots'))->assertSee('জামাল ট্রেডার্স');
        $this->assertStringContainsString('জামাল ট্রেডার্স', (string) $this->get(route('panel.feed_goods.lots', ['export' => 'csv']))->assertOk()->getContent());
        $this->delete(route('panel.feed_goods.destroy', $item))->assertRedirect(route('panel.feed_goods.index'));
        $this->assertSame([0, 1], [FeedGood::query()->count(), Item::query()->count()]);
    }

    public function test_lots_stand_by_expiry_with_company_and_purchase_and_what_is_over_apart(): void
    {
        $company = $this->company();
        $feed = $this->goods('লেয়ার ফিড', ['company_party_id' => $company->party_id]);
        $drug = $this->goods('কৃমির ওষুধ', ['kind' => 'medicine', 'after_days' => 'মাংস ৭ দিন'], ['base_unit_id' => $this->unit('piece'), 'pack_unit_id' => null, 'pack_factor' => null]);
        $late = $this->buy((string) $company->party_id, $feed, '2026-11-01', '2', '3000', ['batch_no' => 'OLD', 'expiry_date' => '2026-12-10']);
        $this->buy((string) $company->party_id, $feed, '2026-12-01', '4', '3000', ['batch_no' => 'LATER', 'expiry_date' => '2027-03-01']);
        $this->buy((string) $company->party_id, $drug, '2026-12-02', '10', '35', ['unit_id' => $this->unit('piece'), 'batch_no' => 'SOON', 'expiry_date' => '2027-01-05']);

        $lots = Goods::lots($this->business, Goods::query($this->business)->get());
        $this->assertSame([['OLD'], ['SOON', 'LATER']], [array_map(fn ($r) => $r['lot']->lot_no, $lots['over']), array_map(fn ($r) => $r['lot']->lot_no, $lots['good'])]);
        $this->assertSame(['next' => '2027-03-01', 'over' => 100.0], Goods::days($this->business, [(string) $feed->item_id])[(string) $feed->item_id]);
        $this->clean($this->get(route('panel.feed_goods.lots')))->assertDontSee('বিক্রি করা যাবে না')->assertSeeInOrder(['বিক্রি করবেন না, আলাদা রাখুন', 'OLD', 'SOON', 'LATER'])->assertSee('সোনালী ফিড');
        $this->clean($this->get(route('panel.feed_goods.show', $feed->item_id)))->assertSee($late->number)->assertSee('OLD')->assertDontSee('SOON');

        // A sale takes the lot that goes first and is not over; the paper tells the seller what to say.
        $store = (string) \App\Modules\Stock\Support\Stores::ensureDefault($this->business)->id;
        [$sale] = SalesService::createSale($this->business, ['voucher_date' => '2026-12-22', 'party_id' => null, 'items' => [['item_id' => $feed->item_id, 'qty' => '1', 'unit_id' => $this->unit('bag'), 'rate' => '3250', 'stock_location_id' => $store], ['item_id' => $drug->item_id, 'qty' => '3', 'unit_id' => $this->unit('piece'), 'rate' => '45', 'stock_location_id' => $store]], 'payments' => [['account_id' => $this->account('1010'), 'amount' => '3385']]], (string) $this->user->id);
        $this->assertSame([100.0, 150.0, 7.0], [(float) Lot::query()->where('lot_no', 'OLD')->value('qty_balance'), (float) Lot::query()->where('lot_no', 'LATER')->value('qty_balance'), (float) Lot::query()->where('lot_no', 'SOON')->value('qty_balance')]);
        $this->get(route('panel.sales.show', $sale))->assertOk()->assertSee('মাংস ৭ দিন');
        $sold = Goods::sold($feed, 30);
        $this->assertSame([50.0, 325000, 1], [$sold['qty'], $sold['paisa'], $sold['last']->count()]);
        $this->clean($this->get(route('panel.feed_goods.show', $feed->item_id)))->assertSee($sale->number);

        foreach (['pdf', 'xlsx', 'csv'] as $format) {
            $this->get(route('panel.feed_goods.index', ['export' => $format]))->assertOk();
            $this->get(route('panel.feed_goods.lots', ['export' => $format]))->assertOk();
        }
    }

    public function test_who_may_see_and_change(): void
    {
        $feed = $this->goods('লেয়ার ফিড');
        $this->only(['core.inventory.item.view']);
        $this->get(route('panel.feed_goods.index'))->assertOk()->assertDontSee(route('panel.feed_goods.create'));
        $this->get(route('panel.feed_goods.show', $feed->item_id))->assertOk()->assertDontSee('গত ৩০ দিনে');
        $this->get(route('panel.feed_goods.lots'))->assertOk();
        $this->get(route('panel.feed_goods.create'))->assertForbidden();
        $this->post(route('panel.feed_goods.store'), [])->assertForbidden();
        $this->get(route('panel.feed_goods.edit', $feed->item_id))->assertForbidden();
        $this->delete(route('panel.feed_goods.destroy', $feed->item_id))->assertForbidden();
        $this->only([]);
        $this->get(route('panel.feed_goods.index'))->assertForbidden();
    }

    public function test_another_shop_sees_nothing_of_it(): void
    {
        $feed = $this->goods('লেয়ার ফিড');
        [, $other] = $this->owner('feed');
        $this->shopOn($other);
        $this->get(route('panel.feed_goods.index'))->assertOk()->assertDontSee('লেয়ার ফিড');
        $this->get(route('panel.feed_goods.show', $feed->item_id))->assertNotFound();
        $this->put(route('panel.feed_goods.update', $feed->item_id), ['kind' => 'feed'])->assertNotFound();
        $this->post(route('panel.feed_goods.adopt.store'), ['item_id' => $feed->item_id, 'kind' => 'feed'])->assertSessionHasErrors('item_id');
        DB::table('business_modules')->where('business_id', $other->id)->where('module', 'M60')->update(['enabled' => false]);
        \App\Models\Business::query()->whereKey($other->id)->first()->refresh();
        $this->freshAccess();
        $this->assertNotSame(200, $this->get(route('panel.feed_goods.index'))->getStatusCode());
    }

    public function test_the_pages_in_english(): void
    {
        $company = $this->company('Golden Feed');
        $feed = $this->goods('Layer feed', ['company_party_id' => $company->party_id, 'keep_cool' => true, 'after_days' => 'meat 7 days', 'animals' => ['poultry']]);
        $this->buy((string) $company->party_id, $feed, '2026-12-01', '4', '3000', ['batch_no' => 'A1', 'expiry_date' => '2027-03-01']);
        $this->withSession(['locale' => 'en']);

        foreach (['index', 'lots', 'create', 'adopt'] as $page) {
            $this->english(route('panel.feed_goods.'.$page));
        }

        $this->english(route('panel.feed_goods.show', $feed->item_id));
        $this->english(route('panel.feed_goods.edit', $feed->item_id));
    }

    /** A sack of 40 kilos at ৳1,333 is 33.325 a kilo: at the counter, on the sale form and on credit the sack costs what was typed for a sack (batch 51). */
    public function test_a_sack_costs_what_was_typed_for_a_sack(): void
    {
        $this->add(['pack_factor' => '৪০', 'sell_price' => '১৩৩৩'])->assertSessionHasNoErrors();
        $item = \App\Modules\Items\Models\Item::query()->where('name', 'লেয়ার ফিড')->firstOrFail();
        $this->assertSame('33.33', $item->sell_price);
        $outlet = \App\Modules\Pos\Support\PosOutlets::ensureDefault($this->business, (string) $this->user->id);
        $rate = fn (string $unit) => $this->getJson(route('panel.pos.rate', [$outlet, 'item_id' => $item->id, 'unit_id' => $this->unit($unit)]))->assertOk()->json('rate');
        $this->assertSame(['1333.00', '33.33'], [$rate('bag'), $rate('kg')]);
        $choices = \App\Modules\FarmerCredits\Support\CreditSales::choices($this->business);
        $this->assertSame(['1333.00', '33.33'], [$choices[$item->id.':'.$this->unit('bag')]['rate'], $choices[$item->id.':'.$this->unit('kg')]['rate']]);
        // Another price of a kilo later: the sack follows it.
        $item->forceFill(['sell_price' => '34.00'])->save();
        $this->assertSame('1360.00', $rate('bag'));
    }
}
