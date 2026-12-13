<?php

namespace App\Modules\Discounts\Tests;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Discounts\Support\DiscountReport;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M12.05 Discount (SRS §7.3): role limit with the owner at 100%, the
 * form checks (percent 0–100, amount not above the price, discount_total
 * worked out on the server), the typed discount kept in its own columns,
 * and the discount report. Hand-written; not run in the build sandbox
 * (no vendor/).
 */
class DiscountsTest extends TestCase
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
        $this->item = new Item;
        $this->item->forceFill([
            'business_id' => $this->business->id,
            'item_type' => 'goods',
            'name' => 'মিনিকেট চাল',
            'category_id' => ProductCategory::query()->value('id'),
            'base_unit_id' => $this->unit('kg'),
            'buy_price' => 70,
            'sell_price' => 100,
            'track_stock' => true,
            'status' => Item::ACTIVE,
        ])->save();

        OpeningStock::create($this->business, [[
            'item_id' => $this->item->id, 'store_id' => $this->home->id, 'qty' => '200', 'unit_id' => $this->unit('kg'), 'rate' => '70',
        ]], now()->toDateString(), userId: $this->owner['user']->id);
        $this->cash = (string) SalesBook::cashAccountId($this->business);
    }

    private function unit(string $key): string
    {
        return (string) Unit::where('key', $key)->value('id');
    }

    private function party(): Party
    {
        $party = new Party(['name' => 'হাসান স্টোর']);
        $party->business_id = $this->business->id;
        $party->save();
        $party->roles()->create(['role_key' => 'customer']);

        return $party;
    }

    /** A ৳1,000.00 sale: 10 kg at ৳100.00, ৳500 received, the rest due. */
    private function form(array $over = [], array $line = []): array
    {
        return array_replace([
            'voucher_date' => now()->toDateString(),
            'party_id' => $this->party()->id,
            'items' => [array_replace([
                'item_id' => $this->item->id, 'stock_location_id' => $this->home->id, 'qty' => '10',
                'unit_id' => $this->unit('kg'), 'rate' => '100', 'discount_type' => 'amount', 'discount_value' => '',
            ], $line)],
            'bill_discount_type' => 'amount',
            'bill_discount_value' => '',
            'payments' => [['account_id' => $this->cash, 'amount' => '500']],
            'confirm_below_cost' => '1',
        ], $over);
    }

    private function lastSale(): Voucher
    {
        return Voucher::withoutGlobalScope('business')->where('business_id', $this->business->id)
            ->where('voucher_type', 'sale')->latest('created_at')->firstOrFail();
    }

    private function firstError(string $field): string
    {
        return (string) app('session.store')->get('errors')?->getBag('default')->first($field);
    }

    public function test_ac_m12_05_01_data_entry_is_held_to_five_percent(): void
    {
        $this->signInStaff($this->business, 'data_entry');

        // ৳60 off ৳1,000 is 6%: refused with MSG-M12.05-01.
        $this->post(route('panel.sales.store'), $this->form(['bill_discount_value' => '৬০']))
            ->assertSessionHasErrors('bill_discount_value');
        $this->assertStringContainsString('আপনি সর্বোচ্চ ৫% ছাড় দিতে পারেন', $this->firstError('bill_discount_value'));
        $this->assertSame(0, Voucher::withoutGlobalScope('business')->where('voucher_type', 'sale')->count());

        // ৳50 is 5%: saved, discount_total 50.00.
        $this->post(route('panel.sales.store'), $this->form(['bill_discount_value' => '50']))
            ->assertSessionHasNoErrors();

        $sale = $this->lastSale();
        $this->assertSame(100000, (int) $sale->subtotal_paisa);
        $this->assertSame(5000, (int) $sale->discount_paisa);
        $this->assertSame(95000, (int) $sale->total_paisa);
        $this->assertSame('amount', $sale->discount_type);
        $this->assertEquals(50, (float) $sale->discount_value);
    }

    public function test_the_limit_counts_the_whole_bill_not_each_line(): void
    {
        $this->signInStaff($this->business, 'data_entry');

        // Two lines: ৳1,000 with 10% off (৳100) and ৳1,000 with none.
        // Whole voucher: ৳100 of ৳2,000 is 5%, so it passes (BR-M12.05-02).
        $form = $this->form([], ['discount_type' => 'percent', 'discount_value' => '10']);
        $form['items'][] = [
            'item_id' => $this->item->id, 'stock_location_id' => $this->home->id, 'qty' => '10',
            'unit_id' => $this->unit('kg'), 'rate' => '100', 'discount_type' => 'amount', 'discount_value' => '',
        ];

        $this->post(route('panel.sales.store'), $form)->assertSessionHasNoErrors();

        $line = VoucherLine::withoutGlobalScope('business')->where('voucher_id', $this->lastSale()->id)
            ->where('line_kind', 'item')->where('line_discount_paisa', '>', 0)->firstOrFail();
        $this->assertSame('percent', $line->discount_type);
        $this->assertEquals(10, (float) $line->discount_value);
        $this->assertSame(10000, (int) $line->line_discount_paisa);
    }

    public function test_the_owner_has_no_limit(): void
    {
        // Owner: 30% off goes through.
        $this->post(route('panel.sales.store'), $this->form(['bill_discount_type' => 'percent', 'bill_discount_value' => '30']))
            ->assertSessionHasNoErrors();
        $this->assertSame(30000, (int) $this->lastSale()->discount_paisa);
        $this->assertEquals(100.0, DiscountReport::limit($this->business, (string) $this->owner['user']->id));
    }

    public function test_percent_above_100_and_amount_above_the_price_are_refused(): void
    {
        $this->post(route('panel.sales.store'), $this->form([], ['discount_type' => 'percent', 'discount_value' => '120']))
            ->assertSessionHasErrors('items.0.discount_value');

        // Line ৳500, discount ৳600: MSG-M12.05-02.
        $this->post(route('panel.sales.store'), $this->form(['payments' => []], ['qty' => '5', 'discount_value' => '600']))
            ->assertSessionHasErrors('items.0.discount_value');
        $this->assertSame('ছাড় দামের চেয়ে বেশি হতে পারবে না', $this->firstError('items.0.discount_value'));

        $this->post(route('panel.sales.store'), $this->form(['bill_discount_value' => '1200']))
            ->assertSessionHasErrors('bill_discount_value');

        $this->assertSame(0, Voucher::withoutGlobalScope('business')->where('voucher_type', 'sale')->count());
    }

    public function test_a_sent_discount_total_is_refused(): void
    {
        $this->post(route('panel.sales.store'), $this->form(['discount_total' => '0']))
            ->assertSessionHasErrors('discount_total');
        $this->assertSame(0, Voucher::withoutGlobalScope('business')->where('voucher_type', 'sale')->count());
    }

    public function test_the_report_shows_the_discount_and_who_gave_it(): void
    {
        $this->post(route('panel.sales.store'), $this->form(['bill_discount_value' => '50']))->assertSessionHasNoErrors();

        $this->get(route('panel.discounts.index'))
            ->assertOk()
            ->assertSee(__('discounts.title'))
            ->assertSee($this->owner['user']->name);

        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.discounts.index'))->assertOk();
    }

    public function test_the_settings_page_shows_the_owner_fixed_at_100(): void
    {
        $this->get(route('panel.sales.settings'))
            ->assertOk()
            ->assertSee(__('discounts.owner_role'));
    }
}
