<?php

namespace App\Modules\Quotations\Tests;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Modules\Sms\Models\SmsMessage;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Parties\Models\Party;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\QuotationLine;
use App\Modules\Quotations\Support\Quotations;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M12.07 Quotation, estimate and sales order: totals, customer check,
 * accept → order → partial invoices with per-line quantities, advance on
 * an order, expiry, signed share link, SMS only on click. Written by hand
 * (batch 9); not run in the build sandbox (no vendor/).
 */
class QuotationsTest extends TestCase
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
        $this->item = $this->item('মসুর ডাল');
        OpeningStock::create($this->business, [[
            'item_id' => $this->item->id, 'store_id' => $this->home->id, 'qty' => '100', 'unit_id' => $this->unit('kg'), 'rate' => '80',
        ]], now()->toDateString(), userId: $this->owner['user']->id);
        $this->cash = (string) SalesBook::cashAccountId($this->business);
    }

    private function unit(string $key): string
    {
        return (string) Unit::where('key', $key)->value('id');
    }

    private function item(string $name): Item
    {
        $item = new Item;
        $item->forceFill([
            'business_id' => $this->business->id,
            'item_type' => 'goods',
            'name' => $name,
            'category_id' => ProductCategory::query()->value('id'),
            'base_unit_id' => $this->unit('kg'),
            'buy_price' => 80,
            'sell_price' => 110,
            'track_stock' => true,
            'status' => Item::ACTIVE,
        ])->save();

        return $item;
    }

    private function party(string $name = 'নাসির পাইকার', ?string $mobile = '01711000000'): Party
    {
        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->business_id = $this->business->id;
        $party->save();
        $party->roles()->create(['role_key' => 'customer']);

        return $party;
    }

    /** 10 kg at ৳110 with ৳50 off the bill: ৳1,050. Bangla digits on purpose. */
    private function form(array $over = []): array
    {
        return array_replace([
            'doc_kind' => 'quotation',
            'party_id' => null,
            'prospect_name' => 'করিম মিয়া',
            'prospect_mobile' => '০১৮১১০০০০০০',
            'quote_date' => now('Asia/Dhaka')->toDateString(),
            'valid_until' => now('Asia/Dhaka')->addDays(15)->toDateString(),
            'items' => [[
                'item_id' => $this->item->id, 'unit_id' => $this->unit('kg'), 'qty' => '১০', 'rate' => '১১০',
                'discount_type' => 'amount', 'discount_value' => '',
            ]],
            'bill_discount_type' => 'amount',
            'bill_discount_value' => '৫০',
            'notes' => null,
            'terms' => 'দাম ১৫ দিন ঠিক থাকবে',
        ], $over);
    }

    private function last(): Quotation
    {
        return Quotation::withoutGlobalScope('business')->latest('created_at')->latest('id')->firstOrFail();
    }

    private function order(array $over = []): Quotation
    {
        $this->post(route('panel.quotations.store'), $this->form($over))->assertSessionHasNoErrors();
        $quotation = $this->last();
        $this->post(route('panel.quotations.accept', $quotation))->assertSessionHasNoErrors();
        $this->post(route('panel.quotations.order', $quotation))->assertSessionHasNoErrors();

        return $quotation->fresh();
    }

    private function invoice(Quotation $order, string $qty): \Illuminate\Testing\TestResponse
    {
        $line = QuotationLine::withoutGlobalScope('business')->where('quotation_id', $order->id)->firstOrFail();

        return $this->post(route('panel.quotations.invoice_store', $order), [
            'voucher_date' => now('Asia/Dhaka')->toDateString(),
            'lines' => [$line->id => ['qty' => $qty, 'stock_location_id' => $this->home->id]],
            'payments' => [],
        ]);
    }

    public function test_a_quotation_takes_bangla_digits_and_works_out_the_totals(): void
    {
        $this->post(route('panel.quotations.store'), $this->form())->assertSessionHasNoErrors()->assertRedirect();

        $quotation = $this->last();
        $this->assertSame(Quotation::DRAFT, $quotation->status);
        $this->assertStringStartsWith('QT-', $quotation->number);
        $this->assertSame(110000, (int) $quotation->subtotal_paisa);
        $this->assertSame(5000, (int) $quotation->discount_paisa);
        $this->assertSame(105000, (int) $quotation->total_paisa);
        $this->assertSame('+8801811000000', $quotation->prospect_mobile);

        // Nothing moves in the books or the stock for a quotation.
        $this->assertFalse(Voucher::withoutGlobalScope('business')->where('voucher_type', 'sale')->exists());
    }

    public function test_a_customer_is_needed_and_valid_until_cannot_be_before_the_date(): void
    {
        $this->post(route('panel.quotations.store'), $this->form(['prospect_name' => '']))->assertSessionHasErrors('prospect_name');
        $this->post(route('panel.quotations.store'), $this->form(['valid_until' => now('Asia/Dhaka')->subDay()->toDateString()]))->assertSessionHasErrors('valid_until');
        $this->assertSame(0, Quotation::withoutGlobalScope('business')->count());
    }

    public function test_an_accepted_quotation_becomes_an_order_and_is_invoiced_in_parts(): void
    {
        $order = $this->order();
        $this->assertSame(Quotation::ORDERED, $order->status);
        $this->assertStringStartsWith('OR-', $order->order_number);
        // The prospect became a customer party with the same mobile.
        $this->assertNotNull($order->party_id);

        // 4 of 10 kg: ৳440 less 4/10 of the ৳50 discount = ৳420.
        $this->invoice($order, '৪')->assertSessionHasNoErrors();
        $sale = Voucher::withoutGlobalScope('business')->where('voucher_type', 'sale')->latest('created_at')->latest('id')->firstOrFail();
        $this->assertSame(42000, (int) $sale->total_paisa);
        $this->assertSame((string) $order->party_id, (string) $sale->party_id);
        $this->assertSame(Quotation::PART_INVOICED, $order->fresh()->status);

        // Never more than is left.
        $this->invoice($order, '7')->assertSessionHasErrors();
        $this->assertSame(1, Voucher::withoutGlobalScope('business')->where('voucher_type', 'sale')->count());

        // The rest takes the rest of the discount: ৳660 − ৳30 = ৳630.
        $this->invoice($order, '6')->assertSessionHasNoErrors();
        $last = Voucher::withoutGlobalScope('business')->where('voucher_type', 'sale')->latest('created_at')->latest('id')->firstOrFail();
        $this->assertSame(63000, (int) $last->total_paisa);
        $this->assertSame(Quotation::INVOICED, $order->fresh()->status);
    }

    public function test_an_advance_on_an_order_is_a_collection_set_against_its_invoice(): void
    {
        $order = $this->order(['party_id' => $this->party()->id, 'prospect_name' => '', 'prospect_mobile' => '']);

        $this->post(route('panel.quotations.advance', $order), [
            'voucher_date' => now('Asia/Dhaka')->toDateString(),
            'payments' => [['account_id' => $this->cash, 'amount' => '৩০০']],
        ])->assertSessionHasNoErrors();

        $advance = Voucher::withoutGlobalScope('business')->where('voucher_type', 'collection')->firstOrFail();
        $this->assertSame(30000, (int) $advance->total_paisa);
        $this->assertSame((string) $order->id, (string) $advance->meta['sales_order_id']);
        $this->assertSame([], $advance->meta['allocations']);
        $this->assertSame(30000, Quotations::advancePaisa($order->fresh()));

        $this->invoice($order, '10')->assertSessionHasNoErrors();
        $sale = Voucher::withoutGlobalScope('business')->where('voucher_type', 'sale')->firstOrFail();
        $allocations = $advance->fresh()->meta['allocations'];
        $this->assertSame((string) $sale->id, (string) $allocations[0]['voucher_id']);
        $this->assertSame(30000, (int) $allocations[0]['amount_paisa']);
    }

    /** Batch 27: an invoice of a part is reversed; the advance it had taken goes on the next one. */
    public function test_an_advance_is_free_again_when_its_invoice_is_reversed(): void
    {
        $order = $this->order(['party_id' => $this->party()->id, 'prospect_name' => '', 'prospect_mobile' => '']);
        $this->post(route('panel.quotations.advance', $order), ['voucher_date' => now('Asia/Dhaka')->toDateString(), 'payments' => [['account_id' => $this->cash, 'amount' => '১০০']]])->assertSessionHasNoErrors();
        $advance = Voucher::withoutGlobalScope('business')->where('voucher_type', 'collection')->firstOrFail();
        $this->invoice($order, '4')->assertSessionHasNoErrors();
        $sale = Voucher::withoutGlobalScope('business')->where('voucher_type', 'sale')->firstOrFail();
        \App\Modules\Sales\Support\SalesService::reverseSale($sale, 'ভুল হয়েছে, আবার হবে');
        $this->invoice($order->fresh(), '4')->assertSessionHasNoErrors();
        $again = Voucher::withoutGlobalScope('business')->where('voucher_type', 'sale')->where('status', Voucher::POSTED)->whereKeyNot($sale->id)->firstOrFail();
        $this->assertSame([[(string) $again->id, 10000]], array_map(fn ($a) => [(string) $a['voucher_id'], (int) $a['amount_paisa']], $advance->fresh()->meta['allocations']));
    }

    /** Batch 28: a reversed invoice, from the page of sales or the general voucher page, gives the order its quantities and its status back at once. */
    public function test_a_reversed_invoice_opens_the_order_again(): void
    {
        $order = $this->order(['party_id' => $this->party()->id, 'prospect_name' => '', 'prospect_mobile' => '']);
        $sale = fn () => Voucher::withoutGlobalScope('business')->where('voucher_type', 'sale')->where('status', Voucher::POSTED)->latest('created_at')->latest('number')->firstOrFail();
        $line = fn () => [(string) QuotationLine::withoutGlobalScope('business')->where('quotation_id', $order->id)->value('invoiced_qty'), Quotation::withoutGlobalScope('business')->whereKey($order->id)->value('status')];
        $undo = fn (Voucher $v) => $this->post(route('panel.vouchers.reverse', $v), ['reason' => 'ভুল দামে বিল হয়েছিল']);

        $this->invoice($order, '4')->assertSessionHasNoErrors();
        $first = $sale();
        $this->invoice($order, '6')->assertSessionHasNoErrors();
        $this->assertSame(['10.000', Quotation::INVOICED], $line());
        $this->invoice($order, '1')->assertSessionHasErrors('lines');

        $undo($sale())->assertSessionHasNoErrors();
        $this->assertSame(['4.000', Quotation::PART_INVOICED], $line());
        $undo($first)->assertSessionHasNoErrors();
        $this->assertSame(['0.000', Quotation::ORDERED], $line());

        $this->invoice($order, '১০')->assertSessionHasNoErrors();
        $this->assertSame(['10.000', Quotation::INVOICED], $line());
        $this->assertSame(105000, (int) $sale()->total_paisa);

        // An order that kept the wrong status from before: the next invoice looks for itself.
        \App\Modules\Sales\Support\SalesService::reverseSale($sale(), 'আবার ভুল হয়েছে');
        \Illuminate\Support\Facades\DB::table('quotations')->where('id', $order->id)->update(['status' => Quotation::INVOICED]);
        $this->invoice($order, '10')->assertSessionHasNoErrors();
        $this->assertSame(['10.000', Quotation::INVOICED], $line());
    }

    public function test_a_quotation_past_its_date_expires(): void
    {
        $this->post(route('panel.quotations.store'), $this->form([
            'quote_date' => now('Asia/Dhaka')->subDays(5)->toDateString(),
            'valid_until' => now('Asia/Dhaka')->subDays(2)->toDateString(),
        ]))->assertSessionHasNoErrors();

        $this->assertSame(1, Quotations::expireDue($this->business));
        $this->assertSame(Quotation::EXPIRED, $this->last()->status);
        $this->post(route('panel.quotations.accept', $this->last()))->assertSessionHas('error');
    }

    public function test_the_share_link_opens_only_with_a_valid_signature(): void
    {
        $this->post(route('panel.quotations.store'), $this->form())->assertSessionHasNoErrors();
        $quotation = $this->last();

        $this->post(route('panel.quotations.link', $quotation))->assertSessionHas('quotation_link');
        $link = session('quotation_link');
        $this->assertSame(Quotation::SENT, $quotation->fresh()->status);

        auth()->logout();
        $this->get($link)->assertOk()->assertSee($this->business->name);
        $this->get(route('quotations.public', ['quotation' => $quotation->id]))->assertForbidden();
    }

    public function test_the_sms_page_only_shows_a_preview(): void
    {
        $this->post(route('panel.quotations.store'), $this->form())->assertSessionHasNoErrors();

        $this->get(route('panel.quotations.sms', $this->last()))->assertOk();
        $this->assertSame(0, SmsMessage::withoutGlobalScopes()->count());
    }

    public function test_a_viewer_cannot_make_a_quotation(): void
    {
        $this->signInStaff($this->business, 'viewer');

        $this->get(route('panel.quotations.index'))->assertOk();
        $this->post(route('panel.quotations.store'), $this->form())->assertForbidden();
    }
}
