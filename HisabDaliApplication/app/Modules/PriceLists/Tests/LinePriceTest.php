<?php

namespace App\Modules\PriceLists\Tests;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\PriceLists\Support\PriceBook;
use App\Modules\PriceLists\Support\PriceLists;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\PurchaseForm;
use App\Modules\Quotations\Models\QuotationLine;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\Stock\Controllers\OpeningStockController;
use App\Modules\Stock\Models\ProduceItem;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Batch 47: without a price list too, a line costs what its unit holds: a bag is not sold for the price of a kilo. */
class LinePriceTest extends TestCase
{
    use RefreshDatabase;

    private Business $b;

    private string $u;

    private Item $item;

    private string $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        ['user' => $user, 'business' => $this->b] = $this->signInOwner('retail');
        $this->u = (string) $user->getKey();
        BusinessBooks::setUp($this->b);
        $this->store = (string) Stores::ensureDefault($this->b)->getKey();
        $this->item = $this->item('মসুর ডাল', ['pack_unit_id' => $this->unit('bag'), 'pack_factor' => 50]);
        OpeningStock::create($this->b, [['item_id' => $this->item->id, 'store_id' => $this->store, 'qty' => '1000', 'unit_id' => $this->unit('kg'), 'rate' => '20']], $this->today(), userId: $this->u);
    }

    private function today(): string
    {
        return now('Asia/Dhaka')->toDateString();
    }

    private function unit(string $key): string
    {
        return (string) Unit::query()->where('key', $key)->valueOrFail('id');
    }

    /** @param array<string, mixed> $more */
    private function item(string $name, array $more = []): Item
    {
        $item = (new Item)->forceFill(['business_id' => $this->b->id, 'item_type' => 'goods', 'name' => $name, 'category_id' => ProductCategory::query()->value('id'), 'base_unit_id' => $this->unit('kg'), 'buy_price' => '27.13', 'sell_price' => '33.33', 'track_stock' => true, 'status' => Item::ACTIVE, ...$more]);
        $item->save();

        return $item;
    }

    /** @return array<string, mixed> */
    private function lookup(string $unit): array
    {
        return $this->getJson(route('panel.price_lists.lookup', ['item_id' => $this->item->id, 'unit_id' => $this->unit($unit)]))->assertOk()->json();
    }

    private function sell(string $unit, mixed $rate, string $qty = '1', ?string $item = null): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('panel.sales.store'), ['voucher_date' => $this->today(), 'new_party_name' => 'করিম', 'confirm_below_cost' => '1',
            'items' => [['item_id' => $item ?? $this->item->id, 'stock_location_id' => $this->store, 'qty' => $qty, 'unit_id' => $this->unit($unit), 'rate' => $rate]]]);
    }

    private function lastRate(): int
    {
        $sale = Voucher::withoutGlobalScope('business')->where('voucher_type', 'sale')->orderByDesc('id')->firstOrFail();

        return (int) VoucherLine::withoutGlobalScope('business')->where('voucher_id', $sale->id)->where('line_kind', 'item')->value('rate_paisa');
    }

    public function test_the_page_is_told_the_products_own_price_in_the_unit_when_no_list_has_it(): void
    {
        $this->assertSame(['rate' => null, 'list_name' => null, 'own' => '33.33'], $this->lookup('kg'));
        $this->assertSame('1666.50', $this->lookup('bag')['own']);
        $this->assertSame('1333.20', $this->lookup('maund')['own']);
        $this->assertSame('0.03', $this->lookup('gram')['own']);
        // Not a unit of this product.
        $this->assertNull($this->lookup('piece')['own']);

        $list = PriceLists::save($this->b, null, ['name' => 'খুচরা', 'kind' => 'retail', 'valid_from' => null, 'valid_to' => null, 'is_default' => true, 'active' => true, 'notes' => null], $this->u);
        PriceLists::saveLines($this->b, $list, [['item_id' => (string) $this->item->id, 'unit_id' => $this->unit('kg'), 'rate' => '30']], $this->u);
        $this->assertSame(['rate' => '1500.00', 'list_name' => 'খুচরা'], $this->lookup('bag'));
    }

    public function test_a_sale_line_without_a_price_gets_that_of_its_unit_and_a_typed_one_stays(): void
    {
        $this->sell('bag', '')->assertSessionHasNoErrors();
        $this->assertSame(166650, $this->lastRate());
        $this->sell('kg', null, '২')->assertSessionHasNoErrors();
        $this->assertSame(3333, $this->lastRate());
        $this->sell('bag', '১৫০০.৫০')->assertSessionHasNoErrors();
        $this->assertSame(150050, $this->lastRate());
        // Given away: 0 is typed.
        $this->sell('bag', '0')->assertSessionHasNoErrors();
        $this->assertSame(0, $this->lastRate());

        // A product without a price is asked for one, as before.
        $this->sell('kg', '', '1', (string) $this->item('দামছাড়া', ['sell_price' => null])->id)->assertSessionHasErrors('items.0.rate');
    }

    public function test_a_product_of_another_business_gives_no_price(): void
    {
        $mine = $this->b;
        $theirs = $this->item;
        ['business' => $other] = $this->signInOwner('retail');
        $this->assertNull(PriceBook::forSale($other, (string) $theirs->id, null, null, $this->today()));
        $this->assertNotNull(PriceBook::forSale($mine, (string) $theirs->id, null, null, $this->today()));
        $this->assertSame(['rate' => null, 'list_name' => null], $this->getJson(route('panel.price_lists.lookup', ['item_id' => $theirs->id]))->json());
    }

    public function test_a_quotation_line_without_a_price_gets_that_of_its_unit(): void
    {
        $this->post(route('panel.quotations.store'), ['doc_kind' => 'quotation', 'prospect_name' => 'করিম', 'quote_date' => $this->today(), 'valid_until' => $this->today(),
            'items' => [['item_id' => $this->item->id, 'unit_id' => $this->unit('bag'), 'qty' => '2', 'rate' => '', 'price_source' => ''], ['item_id' => $this->item->id, 'unit_id' => $this->unit('bag'), 'qty' => '1', 'rate' => '1600']]])->assertSessionHasNoErrors();
        $this->assertSame([166650, 160000], QuotationLine::query()->withoutGlobalScope('business')->orderBy('line_no')->pluck('rate_paisa')->map(fn ($p) => (int) $p)->all());
    }

    public function test_the_price_a_form_begins_with_is_that_of_the_unit_it_begins_with(): void
    {
        $produce = $this->item('ধান', ['sell_price' => '32.55', 'buy_price' => '30.25']);
        (new ProduceItem)->forceFill(['business_id' => $this->b->id, 'item_id' => $produce->id])->save();
        $row = SalesForms::itemChoices($this->b)[(string) $produce->id];
        $this->assertSame($this->unit('maund'), $row['unit']);
        $this->assertSame('1302', $row['rate']);
        $this->assertSame('33.33', SalesForms::itemChoices($this->b)[(string) $this->item->id]['rate']);
        $buy = PurchaseForm::items($this->b)[(string) $produce->id];
        $this->assertSame([$this->unit('maund'), '1210'], [$buy['unit'], $buy['rate']]);
        $first = OpeningStockController::itemChoices($this->b)[(string) $produce->id];
        $this->assertSame([$this->unit('maund'), '1210', 40000000], [$first['unit'], $first['rate'], $first['factors'][$this->unit('maund')]]);
        // The new price is told as if it was typed, or the discount of a season stays that of the old one (eid_seasons::partials.fill).
        $this->get(route('panel.sales.create'))->assertOk()->assertSee('window.HisabLinePrice = (opts)', false)->assertSee("changed: () => form.dispatchEvent(new Event('input'))", false);
        $this->get(route('panel.quotations.create'))->assertOk()->assertSee('window.HisabLinePrice = (opts)', false);
    }

    public function test_a_purchase_begins_with_the_last_price_in_its_unit_and_tells_what_the_others_hold(): void
    {
        $row = PurchaseForm::items($this->b)[(string) $this->item->id];
        $this->assertSame([$this->unit('kg'), '27.13'], [$row['unit'], $row['rate']]);
        $this->assertSame([1000000, 50000000, 40000000], [$row['factors'][$this->unit('kg')], $row['factors'][$this->unit('bag')], $row['factors'][$this->unit('maund')]]);

        PurchaseBook::purchase($this->b, ['voucher_date' => $this->today(), 'new_party_name' => 'রহিম', 'lines' => [['item_id' => $this->item->id, 'qty' => '2', 'unit_id' => $this->unit('bag'), 'rate' => '1400']], 'payments' => []], $this->u);
        $row = PurchaseForm::items($this->b)[(string) $this->item->id];
        $this->assertSame([$this->unit('bag'), '1400'], [$row['unit'], $row['rate']]);

        // The bag is no unit of it any more: its price is not that of a kilo.
        $this->item->forceFill(['pack_unit_id' => null, 'pack_factor' => null])->save();
        $row = PurchaseForm::items($this->b)[(string) $this->item->id];
        $this->assertSame([$this->unit('kg'), '27.13'], [$row['unit'], $row['rate']]);
        $this->get(route('panel.purchases.create'))->assertOk()->assertSee('window.HisabUnitRate = (line', false);
        $this->get(route('panel.stock.opening_create'))->assertOk()->assertSee('window.HisabUnitRate = (line', false);
    }
}
