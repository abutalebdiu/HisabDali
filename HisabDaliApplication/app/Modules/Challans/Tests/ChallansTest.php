<?php

namespace App\Modules\Challans\Tests;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Challans\Models\Challan;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\QuotationLine;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Models\StockMovement;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * M12.09 Delivery challan: from a sale or a sales order, part delivery
 * never more than is left, cancelled challans give the quantity back,
 * delivered with a private signature/photo, no stock movement, a sale made
 * from an order is delivered from the order. Written by hand (batch 9);
 * not run in the build sandbox (no vendor/).
 */
class ChallansTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private array $owner;

    private Item $item;

    private StockLocation $home;

    private string $cash;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        $this->owner = $this->signInOwner('retail');
        $this->business = $this->owner['business'];
        BusinessBooks::setUp($this->business);

        $this->home = Stores::ensureDefault($this->business);
        $item = new Item;
        $item->forceFill([
            'business_id' => $this->business->id, 'item_type' => 'goods', 'name' => 'চাল ২৮',
            'category_id' => ProductCategory::query()->value('id'), 'base_unit_id' => $this->unit('kg'),
            'buy_price' => 50, 'sell_price' => 60, 'track_stock' => true, 'status' => Item::ACTIVE,
        ])->save();
        $this->item = $item;
        OpeningStock::create($this->business, [[
            'item_id' => $this->item->id, 'store_id' => $this->home->id, 'qty' => '500', 'unit_id' => $this->unit('kg'), 'rate' => '50',
        ]], now()->toDateString(), userId: $this->owner['user']->id);
        $this->cash = (string) SalesBook::cashAccountId($this->business);
    }

    private function unit(string $key): string
    {
        return (string) Unit::where('key', $key)->value('id');
    }

    /** A cash sale of 50 kg at ৳60, paid in full. */
    private function sale(): Voucher
    {
        $this->post(route('panel.sales.store'), [
            'voucher_date' => now()->toDateString(),
            'items' => [['item_id' => $this->item->id, 'stock_location_id' => $this->home->id, 'qty' => '50', 'unit_id' => $this->unit('kg'), 'rate' => '60']],
            'payments' => [['account_id' => $this->cash, 'amount' => '3000']],
        ])->assertSessionHasNoErrors();

        return Voucher::withoutGlobalScope('business')->where('voucher_type', 'sale')->latest('created_at')->firstOrFail();
    }

    private function challan(string $type, string $id, array $lines): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('panel.challans.store'), [
            'source_type' => $type,
            'source_id' => $id,
            'lines' => $lines,
            'challan_date' => now('Asia/Dhaka')->toDateString(),
            'delivered_to_name' => 'রফিক মিয়া',
            'delivered_to_mobile' => '০১৭১১০০০০০০',
            'delivered_to_address' => 'বাজার রোড, সিরাজগঞ্জ',
            'vehicle_note' => 'ভ্যান, চালক জামাল',
        ]);
    }

    public function test_a_sale_is_delivered_in_parts_and_never_more_than_was_sold(): void
    {
        $sale = $this->sale();
        $line = SalesBook::lines($sale, 'item')->first();
        $moves = StockMovement::withoutGlobalScope('business')->count();

        $this->challan('sale', $sale->id, [$line->id => '২০'])->assertSessionHasNoErrors()->assertRedirect();
        $first = Challan::withoutGlobalScope('business')->firstOrFail();
        $this->assertSame(Challan::PREPARED, $first->status);
        $this->assertStringStartsWith('DC-', $first->number);
        $this->assertSame('+8801711000000', $first->delivered_to_mobile);

        $this->challan('sale', $sale->id, [$line->id => '31'])->assertSessionHasErrors('lines.'.$line->id);
        $this->challan('sale', $sale->id, [$line->id => '30'])->assertSessionHasNoErrors();
        $this->assertSame(2, Challan::withoutGlobalScope('business')->count());

        // A challan never moves stock.
        $this->assertSame($moves, StockMovement::withoutGlobalScope('business')->count());

        // Cancelling gives the quantity back.
        $this->post(route('panel.challans.cancel', $first), ['reason' => 'গাড়ি পাওয়া যায়নি'])->assertSessionHasNoErrors();
        $this->challan('sale', $sale->id, [$line->id => '20'])->assertSessionHasNoErrors();
    }

    public function test_delivered_with_a_private_signature_photo(): void
    {
        Storage::fake('local');
        $sale = $this->sale();
        $line = SalesBook::lines($sale, 'item')->first();
        $this->challan('sale', $sale->id, [$line->id => '50'])->assertSessionHasNoErrors();
        $challan = Challan::withoutGlobalScope('business')->firstOrFail();

        $this->post(route('panel.challans.deliver', $challan), [
            'received_by' => 'রফিক মিয়া',
            'proof' => UploadedFile::fake()->image('sign.jpg', 400, 300),
        ])->assertSessionHasNoErrors();

        $challan->refresh();
        $this->assertSame(Challan::DELIVERED, $challan->status);
        $this->assertNotNull($challan->delivered_at);
        Storage::disk('local')->assertExists($challan->proof_path);
        $this->get(route('panel.challans.proof', $challan))->assertOk();

        // A delivered challan cannot be changed.
        $this->get(route('panel.challans.edit', $challan))->assertRedirect(route('panel.challans.show', $challan));

        // The print page has no prices.
        $this->get(route('panel.challans.print', $challan))->assertOk()->assertDontSee('৬০.০০')->assertDontSee('60.00');
    }

    public function test_a_proof_file_too_big_or_of_the_wrong_kind_is_refused(): void
    {
        Storage::fake('local');
        $sale = $this->sale();
        $line = SalesBook::lines($sale, 'item')->first();
        $this->challan('sale', $sale->id, [$line->id => '5'])->assertSessionHasNoErrors();
        $challan = Challan::withoutGlobalScope('business')->firstOrFail();

        $this->post(route('panel.challans.deliver', $challan), ['proof' => UploadedFile::fake()->create('a.exe', 10)])->assertSessionHasErrors('proof');
        $this->post(route('panel.challans.deliver', $challan), ['proof' => UploadedFile::fake()->image('big.jpg')->size(5000)])->assertSessionHasErrors('proof');
        $this->assertSame(Challan::PREPARED, $challan->fresh()->status);
    }

    public function test_a_sales_order_is_delivered_from_the_order_not_from_its_invoice(): void
    {
        $this->post(route('panel.quotations.store'), [
            'doc_kind' => 'quotation', 'prospect_name' => 'করিম মিয়া', 'prospect_mobile' => '01811000000',
            'quote_date' => now('Asia/Dhaka')->toDateString(), 'valid_until' => now('Asia/Dhaka')->addDays(7)->toDateString(),
            'items' => [['item_id' => $this->item->id, 'unit_id' => $this->unit('kg'), 'qty' => '40', 'rate' => '60']],
        ])->assertSessionHasNoErrors();
        $order = Quotation::withoutGlobalScope('business')->firstOrFail();
        $this->post(route('panel.quotations.accept', $order))->assertSessionHasNoErrors();
        $this->post(route('panel.quotations.order', $order))->assertSessionHasNoErrors();
        $orderLine = QuotationLine::withoutGlobalScope('business')->where('quotation_id', $order->id)->firstOrFail();

        $this->challan('order', $order->id, [$orderLine->id => '15'])->assertSessionHasNoErrors();

        $this->post(route('panel.quotations.invoice_store', $order), [
            'voucher_date' => now('Asia/Dhaka')->toDateString(),
            'lines' => [$orderLine->id => ['qty' => '40', 'stock_location_id' => $this->home->id]],
        ])->assertSessionHasNoErrors();
        $sale = Voucher::withoutGlobalScope('business')->where('voucher_type', 'sale')->firstOrFail();
        $saleLine = SalesBook::lines($sale, 'item')->first();

        $this->challan('sale', $sale->id, [$saleLine->id => '10'])->assertSessionHasErrors('source');
        $this->challan('order', $order->id, [$orderLine->id => '26'])->assertSessionHasErrors('lines.'.$orderLine->id);
        $this->challan('order', $order->id, [$orderLine->id => '25'])->assertSessionHasNoErrors();
    }

    public function test_a_viewer_cannot_make_a_challan(): void
    {
        $sale = $this->sale();
        $this->signInStaff($this->business, 'viewer');

        $this->get(route('panel.challans.index'))->assertOk();
        $this->challan('sale', $sale->id, [])->assertForbidden();
    }
}
