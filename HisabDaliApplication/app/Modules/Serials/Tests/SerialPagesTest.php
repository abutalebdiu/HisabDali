<?php

namespace App\Modules\Serials\Tests;

use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use App\Modules\PhoneGoods\Models\PhoneGood;
use App\Modules\PhoneGoods\Support\ShopSettings;
use App\Modules\Pos\Support\PosOutlets;
use App\Modules\Sales\Support\MemoData;
use App\Modules\Serials\Models\SerialUnit;
use App\Modules\Serials\Support\LineNumbers;
use App\Modules\Serials\Support\Missing;
use App\Modules\Serials\Support\Serials;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M63.01 The pages: goods, writing numbers, the sale form and the counter, looking up, who may what. Added by hand (batch 38). */
class SerialPagesTest extends TestCase
{
    use PhoneSetup;
    use RefreshDatabase;

    public function test_a_good_is_made_with_its_item_and_its_stock_asks_for_numbers(): void
    {
        $this->clean($this->get(route('panel.phone_goods.create')));
        $form = ['brand' => 'নমুনা', 'model' => 'এ৫৪', 'kind' => 'phone', 'number_kind' => 'imei', 'two_numbers' => '1', 'warranty_by' => 'company', 'warranty_months' => '১২', 'buy_price' => '৩২০০০', 'sell_price' => '৩৫৫০০', 'opening_qty' => '২', 'opening_date' => '2026-12-20'];
        $this->post(route('panel.phone_goods.store'), ['warranty_months' => ''] + $form)->assertSessionHasErrors('warranty_months');
        $this->assertSame(0, Item::query()->count());
        $this->post(route('panel.phone_goods.store'), $form)->assertSessionHasNoErrors();
        $good = PhoneGood::query()->with('item')->firstOrFail();
        $this->assertSame(['নমুনা এ৫৪', 12, true], [$good->item->name, $good->warranty_months, $good->two_numbers]);
        $this->clean($this->get(route('panel.serials.opening', $good->item_id)));
        // Both numbers of one phone on one line, or on two.
        $this->post(route('panel.serials.opening.save', $good->item_id), ['numbers' => strtr(self::imei(1), '0123456789', '9876543210')])->assertSessionHasErrors('numbers');
        $this->post(route('panel.serials.opening.save', $good->item_id), ['numbers' => self::imei(1).' '.self::imei(2)])->assertSessionHasNoErrors();
        $this->post(route('panel.serials.opening.save', $good->item_id), ['numbers' => self::imei(3)."\n".self::imei(4), 'pairs' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(2, SerialUnit::query()->whereNotNull('number2')->count());
        $this->assertSame((string) SerialUnit::query()->where('number', self::imei(3))->value('id'), (string) Serials::find($this->business, self::imei(4))->id);
        $this->post(route('panel.serials.opening.save', $good->item_id), ['numbers' => self::imei(5)])->assertSessionHasErrors('numbers');
        $this->clean($this->get(route('panel.phone_goods.index')));
        $this->clean($this->get(route('panel.phone_goods.show', $good->item_id)));
        $this->clean($this->get(route('panel.phone_goods.edit', $good->item_id)));
        $this->clean($this->get(route('panel.serials.count')));
        // An item from before is put on the list.
        $old = $this->phone('পুরোনো টিভি');
        $old->delete();
        $this->clean($this->get(route('panel.phone_goods.adopt')))->assertSee('পুরোনো টিভি');
        $this->post(route('panel.phone_goods.adopt.store'), ['item_id' => (string) $old->item_id, 'kind' => 'tv_fridge', 'number_kind' => 'serial', 'warranty_by' => 'shop', 'replace_days' => '৭'])->assertSessionHasNoErrors();
        $this->assertSame('serial', PhoneGood::query()->where('item_id', $old->item_id)->value('number_kind'));
    }

    public function test_the_sale_form_asks_for_the_number(): void
    {
        $good = $this->phone();
        [$a, $b] = $this->numbers($good, $purchase = $this->buy($good, 2), 1, 2)->all();
        $this->clean($this->get(route('panel.purchases.show', $purchase)))->assertSee(route('panel.serials.purchase', $purchase));
        $this->clean($this->get(route('panel.serials.purchase', $purchase)))->assertSee($a->number);
        $this->clean($this->get(route('panel.sales.create')))->assertSee('data-serials', false)->assertSee($a->number, false);
        $send = fn (array $form) => $this->post(route('panel.sales.store'), $form);
        $send($this->saleForm($good, '১'))->assertSessionHasErrors('items.0.numbers');
        $send($this->saleForm($good, '1.5', $a->number))->assertSessionHasErrors('items.0.qty');
        $send($this->saleForm($good, '1', self::imei(77)))->assertSessionHasErrors('items.0.numbers');
        $send($this->saleForm($good, '1', $a->number.' '.$b->number))->assertSessionHasErrors('items.0.numbers');
        $send($this->saleForm($good, '২', $a->number."\n".strtr($b->number, ['0' => '০', '1' => '১', '2' => '২'])))->assertSessionHasNoErrors();
        $sale = Voucher::query()->where('voucher_type', 'sale')->firstOrFail();
        $this->assertSame(2, Serials::ofSale($sale)->count());
        // The numbers stand on the page, the memo and the receipt.
        $this->clean($this->get(route('panel.sales.show', $sale)))->assertSee($a->number)->assertSee($b->number);
        $this->assertSame([[$a->number, $b->number]], collect(MemoData::for($sale)['items'])->pluck('serials')->all());
        $this->get(route('panel.sales.memo', $sale))->assertOk()->assertSee($a->number);
        $this->get(route('panel.pos.receipt', $sale))->assertOk()->assertSee($b->number);
        $this->assertCount(1, LineNumbers::of($sale));
        // The shop does not want to be asked.
        $this->put(route('panel.phone_goods.settings.save'), ['center_days' => '২০'])->assertSessionHasNoErrors();
        $this->assertSame(['ask_number' => 0, 'center_days' => 20], ShopSettings::of($this->business->refresh()));
        $this->buy($good, 1);
        $send($this->saleForm($good, '1'))->assertSessionHasNoErrors();
        $this->assertCount(1, Missing::ofSales($this->business));
        $this->clean($this->get(route('panel.serials.sale', Voucher::query()->where('voucher_type', 'sale')->latest('created_at')->latest('number')->first())));
    }

    public function test_the_counter_sells_by_scan_and_keeps_a_bill_made_without_internet(): void
    {
        $good = $this->phone();
        [$a, $b] = $this->numbers($good, $this->buy($good, 3), 1, 2)->all();
        $outlet = PosOutlets::ensureDefault($this->business, (string) $this->user->id);
        $this->get(route('panel.pos.screen', $outlet))->assertOk()->assertSee('HisabSerials', false)->assertSee($a->number, false);
        $bill = fn (string $numbers) => ['kind' => 'retail', 'auto_pay' => '1', 'items' => [['item_id' => (string) $good->item_id, 'unit_id' => $this->piece(), 'qty' => '1', 'rate' => '12000', 'numbers' => $numbers]], 'payments' => [['account_id' => $this->cash(), 'amount' => '1']]];
        $this->postJson(route('panel.pos.store', $outlet), $bill(''))->assertStatus(422);
        $this->postJson(route('panel.pos.quote', $outlet), $bill(''))->assertOk();
        $this->postJson(route('panel.pos.store', $outlet), $bill($a->number))->assertSuccessful();
        $this->assertSame(SerialUnit::SOLD, $this->state($a));
        // Without internet: the number that is not there any more stays open, the bill is kept.
        $offline = \App\Modules\Pos\Support\PosOfflineBill::create($this->business, $outlet, ['items' => [['item_id' => (string) $good->item_id, 'unit_id' => $this->piece(), 'qty' => '2', 'rate' => '12000', 'numbers' => $a->number.' '.$b->number]], 'payments' => [['account_id' => $this->cash(), 'amount' => '24000']]], ['device_time' => '2026-12-26T11:00:00+06:00'], (string) Str::uuid(), (string) $this->user->id);
        $this->assertSame([(string) $b->id], Serials::ofSale($offline)->pluck('id')->map(strval(...))->all());
        $this->assertSame(1, array_values(Missing::ofSale($offline))[0]['missing']);
    }

    public function test_looking_up_and_who_may_see_what(): void
    {
        $good = $this->phone();
        $units = $this->numbers($good, $this->buy($good, 2), 1, 2);
        $customer = $this->customer();
        $this->sell($good, 1, [(string) $units[0]->id], $customer);
        $this->get(route('panel.serials.index', ['q' => self::imei(1)]))->assertRedirect(route('panel.serials.show', $units[0]));
        $page = $this->clean($this->get(route('panel.serials.show', $units[0])))->assertSee('রহিম মিয়া')->assertSee('নমুনা ডিলার')->assertSee('১০,০০০');
        $this->assertStringNotContainsString('1711223344', strtr((string) $page->getContent(), array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9))));
        $this->clean($this->get(route('panel.serials.index', ['state' => 'sold'])))->assertSee(self::imei(1))->assertDontSee(self::imei(2));
        $this->clean($this->get(route('panel.serials.index', ['q' => '০০০০১', 'item' => ['x']])));
        $this->get(route('panel.serials.index', ['export' => 'csv']))->assertOk();
        $this->get(route('panel.serials.count', ['export' => 'xlsx']))->assertOk();
        $this->clean($this->get(route('panel.home')))->assertSee(route('panel.serials.index'))->assertDontSee('নম্বর লেখা বাকি');
        $this->buy($good, 2);
        $this->clean($this->get(route('panel.home')))->assertSee('নম্বর লেখা বাকি: ২');

        foreach (['core.inventory.item.view' => 200] as $key => $code) {
            $this->only([$key]);
            $page = $this->get(route('panel.serials.show', $units[0]))->assertStatus($code);
            $page->assertDontSee('রহিম মিয়া')->assertDontSee('নমুনা ডিলার')->assertDontSee('১০,০০০');
            $this->get(route('panel.serials.count'))->assertForbidden();
            $this->post(route('panel.serials.opening.save', $good->item_id), ['numbers' => self::imei(9)])->assertForbidden();
            $this->post(route('panel.serials.gone', $units[1]), ['kind' => 'damage', 'word' => 'ভেঙে গেছে'])->assertForbidden();
            $this->get(route('panel.warranties.index'))->assertForbidden();
        }

        $this->only(['core.inventory.item.view', 'commerce.phone_shop.serial.manage']);
        $this->post(route('panel.serials.gone', $units[1]), ['kind' => 'damage', 'word' => 'ভেঙে গেছে'])->assertForbidden();
    }

    public function test_the_pages_in_english(): void
    {
        $good = $this->phone('Sample A1', ['brand' => 'Sample', 'model' => 'A1']);
        $purchase = $this->buy($good, 3, supplier: 'Sample dealer');
        $units = $this->numbers($good, $purchase, 1, 2);
        $sale = $this->sell($good, 1, [(string) $units[0]->id], $this->customer('Rahim', null));
        $waits = $this->sell($good, 1, origin: 'pos', channel: \App\Modules\Ledger\Support\Posting::SYNC);

        foreach ([route('panel.phone_goods.index'), route('panel.phone_goods.create'), route('panel.phone_goods.show', $good->item_id), route('panel.phone_goods.edit', $good->item_id), route('panel.phone_goods.settings'), route('panel.phone_goods.adopt'), route('panel.serials.index'), route('panel.serials.count'),
            route('panel.serials.show', $units[0]), route('panel.serials.show', $units[1]), route('panel.serials.purchase', $purchase), route('panel.serials.opening', $good->item_id), route('panel.serials.sale', $waits)] as $url) {
            $this->english($url);
        }
    }

    /** A helper of this shop with just these rights signs in. @param list<string> $keys */
    private function only(array $keys): void
    {
        $this->signInStaff($this->business, 'data_entry');
        $role = \App\Models\Role::query()->withoutGlobalScopes()->where('business_id', $this->business->id)->where('key', 'data_entry')->firstOrFail();
        \Illuminate\Support\Facades\DB::table('role_permissions')->where('role_id', $role->id)->delete();

        foreach ($keys as $key) {
            \Illuminate\Support\Facades\DB::table('role_permissions')->insert(['id' => (string) Str::uuid(), 'role_id' => $role->id, 'permission' => $key]);
        }

        $this->freshAccess();
    }
}
