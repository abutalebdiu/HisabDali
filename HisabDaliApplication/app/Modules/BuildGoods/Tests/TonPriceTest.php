<?php

namespace App\Modules\BuildGoods\Tests;

use App\Models\Voucher;
use App\Modules\BuildGoods\Models\BuildGood;
use App\Modules\BuildGoods\Support\BuildReport;
use App\Modules\BuildGoods\Support\Reckoner;
use App\Modules\Items\Models\Item;
use App\Modules\Pos\Support\PosCatalogue;
use App\Modules\Pos\Support\PosOutlets;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\Sales\Support\SalesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Batch 51: a ton at ৳88,333 is no whole paisa a kilo. A line is always the
 * quantity in the unit sold times the price of that unit, rounded once.
 */
class TonPriceTest extends TestCase
{
    use HardwareSetup;
    use RefreshDatabase;

    private function rod(string $ton = '88333'): BuildGood
    {
        return $this->good('rod', ['size' => '16', 'brand' => 'নমুনা'], ['per' => 'ton', 'sell_price' => $ton])->fresh(['item.baseUnit', 'item.packUnit']);
    }

    public function test_the_counter_the_forms_and_the_pages_ask_the_price_that_was_typed(): void
    {
        $rod = $this->rod();
        $id = (string) $rod->item_id;
        [$ton, $kg] = [$this->unit('ton'), $this->unit('kg')];
        $this->assertSame(['88.33', 8833300], [$rod->item->sell_price, $rod->item->sell_unit_paisa]);

        $outlet = PosOutlets::ensureDefault($this->business, $this->by());
        $rate = fn (string $unit) => $this->getJson(route('panel.pos.rate', [$outlet, 'item_id' => $id, 'unit_id' => $unit]))->assertOk()->json('rate');
        $this->assertSame(['88333.00', '88.33'], [$rate($ton), $rate($kg)]);
        $saved = PosCatalogue::for($this->business, $outlet, $this->by())['items']->{$id};
        $this->assertSame([8833, 8833300], [$saved['sell'], $saved['prices'][$ton]]);
        $this->getJson(route('panel.price_lists.lookup', ['item_id' => $id, 'unit_id' => $ton]))->assertOk()->assertJsonPath('own', '88333.00');
        $this->assertSame('৮৮,৩৩৩', preg_replace('/^[^০-৯]*|\.০০.*$/u', '', BuildReport::price($rod)));
        $this->assertSame(4416650, Reckoner::of($this->business, $rod, '0.5', $ton)['total']);
        $this->get(route('panel.build_goods.index'))->assertOk()->assertSee('৮৮,৩৩৩');
        $this->get(route('panel.build_goods.show', $id))->assertOk()->assertSee('৮৮,৩৩৩');
        $choice = SalesForms::itemChoices($this->business)[$id];
        $this->assertContains($choice['rate'], ['88333', '88.33']);

        // Somebody changes the price of a kilo on the page of the item: the ton follows the new price.
        Item::query()->whereKey($id)->first()->forceFill(['sell_price' => '90.00'])->save();
        $this->assertSame('90000.00', $rate($ton));
        // One that goes in evenly needs nothing beside it.
        $this->assertNull($this->good('rod', ['size' => '10', 'brand' => 'নমুনা'], ['per' => 'ton', 'sell_price' => '90000'])->item->fresh()->sell_unit_paisa);
    }

    public function test_a_line_is_quantity_times_the_price_of_its_unit_everywhere(): void
    {
        $rod = $this->rod();
        $bought = $this->buy($rod, '3', 'ton', '88333', pay: 'none');
        $this->assertSame(26499900, (int) $bought->total_paisa);
        $to = $this->party();

        foreach ([['1', 'ton', '88333', 8833300], ['0.5', 'ton', '88333', 4416650], ['0.25', 'ton', '88333', 2208325], ['250', 'kg', '88.33', 2208250]] as [$qty, $unit, $rate, $paisa]) {
            $sale = $this->sell([[$rod, $qty, $unit, $rate]], $to);
            $this->assertSame([$paisa, $paisa], [(int) $sale->total_paisa, (int) SalesBook::lines($sale, 'item')->first()->amount_paisa], $qty.' '.$unit);
        }

        // At the counter the price is not typed: it is the one asked for.
        $outlet = PosOutlets::ensureDefault($this->business, $this->by());
        $this->post(route('panel.pos.store', $outlet), ['kind' => 'retail', 'items' => [['item_id' => (string) $rod->item_id, 'unit_id' => $this->unit('ton'), 'qty' => '০.৫', 'rate' => '88333']], 'payments' => [['account_id' => $this->account('1010'), 'amount' => '1']], 'auto_pay' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(4416650, (int) Voucher::query()->where('voucher_type', 'sale')->latest('created_at')->latest('id')->firstOrFail()->total_paisa);
        $this->balanced();
    }

    public function test_parts_that_come_back_are_never_worth_more_than_was_paid(): void
    {
        $rod = $this->rod();
        $bought = $this->buy($rod, '1', 'ton', '88333', pay: 'none');
        $supplier = (string) $bought->party_id;
        $line = (string) $bought->lines()->where('line_kind', 'item')->firstOrFail()->id;

        // 0.3 + 0.3 + 0.4 of a ton go back to the mill: the whole sum, to the paisa.
        foreach (['0.333', '0.333', '0.334'] as $qty) {
            PurchaseBook::purchaseReturn($this->business, $bought->fresh(), ['voucher_date' => '2026-12-11', 'lines' => [$line => ['qty' => $qty]], 'reason' => 'মাল বদলে দেবে'], $this->by());
        }
        $this->assertSame(0, $this->holds('2010', $supplier));

        // Sold with VAT on top and a discount, back in parts.
        $this->withVat();
        $this->buy($rod, '1', 'ton', '88333', '2026-12-11', 'none');
        $to = $this->party();
        $sale = $this->sell([[$rod, '1', 'ton', '88333']], $to, more: ['bill_discount_type' => 'amount', 'bill_discount_value' => '333.33']);
        $owed = $this->holds('1100', (string) $to->id);
        $this->assertSame((int) $sale->total_paisa, $owed);
        $this->assertGreaterThan(8833300 - 33333, $owed);
        $of = (string) SalesBook::lines($sale, 'item')->first()->id;
        $left = $owed;

        foreach (['0.333', '0.333', '0.334'] as $qty) {
            SalesService::createReturn($this->business, $sale->fresh(), ['voucher_date' => '2026-12-12', 'lines' => [$of => ['qty' => $qty]], 'return_reason' => 'বেশি নিয়েছিলেন', 'refunds' => []], $this->by());
            $now = $this->holds('1100', (string) $to->id);
            $this->assertLessThan($left, $now);
            $this->assertGreaterThanOrEqual(0, $now);
            $left = $now;
        }
        $this->assertSame(0, $left);
        $this->balanced();
    }

    public function test_many_tiny_parts_never_add_up_to_more(): void
    {
        // Five pieces for 3 paisa in all: 0.6 of a paisa each, rounded up one by one it would be 4 paisa after four.
        $line = new \App\Models\VoucherLine;
        $line->forceFill(['amount_paisa' => 3, 'discount_paisa' => 0, 'qty' => '5']);
        $done = ['qty' => 0, 'amount' => 0, 'base' => 0];
        for ($i = 0; $i < 5; $i++) {
            $done['amount'] += \App\Modules\Sales\Support\Types\SaleReturnType::amountFor($line, 1000, $done);
            $done['qty'] += 1000;
            $this->assertLessThanOrEqual(3, $done['amount']);
        }
        $this->assertSame(3, $done['amount']);
    }

    private function withVat(): void
    {
        $this->post(route('panel.vat.rates_defaults'));
        $rate = (string) \App\Modules\Vat\Models\VatRate::query()->where('percent', 15)->value('id');
        $this->put(route('panel.vat.settings_update'), ['registration' => 'registered', 'bin' => '000-123-456-0101', 'enabled' => '1', 'prices_include_vat' => '0', 'purchase_vat' => '0', 'default_rate_id' => $rate, 'signer_name' => 'আবুল হাসান', 'signer_title' => 'ব্যবস্থাপক'])->assertSessionHasNoErrors();
        $this->business->refresh();
    }
}
