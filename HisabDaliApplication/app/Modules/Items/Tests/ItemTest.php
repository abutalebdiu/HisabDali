<?php

namespace App\Modules\Items\Tests;

use App\Modules\Items\Models\Item;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M04.02 / M09.01 Products and stock: add with opening stock, list, rules, edit locks, archive. */
class ItemTest extends TestCase
{
    use RefreshDatabase;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([UnitSeeder::class, ProductCategorySeeder::class]);
        $this->owner = $this->signInOwner();
    }

    private function unit(string $key): string
    {
        return Unit::where('key', $key)->value('id');
    }

    private function category(string $key): string
    {
        return ProductCategory::where('key', $key)->value('id');
    }

    private function add(array $changes = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('panel.items.store'), array_replace([
            'item_type' => 'goods', 'name' => 'মিনিকেট চাল', 'category_id' => $this->category('grocery'),
            'base_unit_id' => $this->unit('kg'), 'buy_price' => '62', 'sell_price' => '68', 'track_stock' => '1',
        ], $changes));
    }

    private function item(string $name): Item
    {
        return Item::withoutGlobalScope('business')->where('name', $name)->firstOrFail();
    }

    public function test_add_a_product_with_a_bag_and_opening_stock_in_bangla_digits(): void
    {
        $this->add([
            'code' => 'CHL-০০১', 'pack_unit_id' => $this->unit('bag'), 'pack_factor' => '৫০',
            'low_stock_qty' => '১০০', 'opening_qty' => '৫০০', 'brand' => 'রশিদ',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $item = $this->item('মিনিকেট চাল');
        $this->assertSame('CHL-001', $item->code);
        $this->assertEquals(50.0, (float) $item->pack_factor);
        $this->assertEquals(500.0, $item->stockQty());
        $this->assertEquals(62.0, (float) $item->opening_rate); // the buying price when no rate is given
        $this->assertEquals(31000.0, $item->stockValue());
        $this->assertSame('ok', $item->stockState());
        $this->assertSame('রশিদ', $item->brand());
        $this->assertSame(now('Asia/Dhaka')->toDateString(), $item->opening_date->toDateString());
    }

    public function test_the_list_shows_totals_filters_and_search(): void
    {
        $this->add(['opening_qty' => '500', 'low_stock_qty' => '100', 'code' => 'CHL-001']);
        $this->add(['name' => 'মসুর ডাল', 'opening_qty' => '80', 'low_stock_qty' => '100']);
        $this->add(['name' => 'চিনি']);
        $this->add(['name' => 'হোম ডেলিভারি', 'item_type' => 'service', 'category_id' => $this->category('service'), 'base_unit_id' => $this->unit('piece'), 'buy_price' => '', 'sell_price' => '30']);

        $this->get(route('panel.items.index'))->assertOk()
            ->assertViewHas('totals', fn ($t) => $t['count'] === 4 && $t['low'] === 1 && $t['out'] === 1 && $t['value'] == 31000 + 80 * 62);
        $this->get(route('panel.items.index', ['filter' => 'low']))->assertSee('মসুর ডাল')->assertDontSee('মিনিকেট চাল');
        $this->get(route('panel.items.index', ['filter' => 'out']))->assertSee('চিনি')
            ->assertViewHas('items', fn ($items) => $items->pluck('name')->all() === ['চিনি']);
        $this->get(route('panel.items.index', ['type' => 'service']))->assertSee('হোম ডেলিভারি')->assertDontSee('চিনি');
        $this->get(route('panel.items.index', ['q' => 'chl-০০১']))->assertSee('মিনিকেট চাল')->assertDontSee('চিনি');
    }

    public function test_rules_name_code_pack_unit_and_zero_price(): void
    {
        $this->add()->assertSessionHasNoErrors();
        $this->add(['name' => ' মিনিকেট  চাল '])->assertSessionHasErrors('name');
        $this->add(['name' => 'মিনিকেট চাল', 'item_type' => 'input'])->assertSessionHasNoErrors(); // another kind may share the name

        $this->add(['name' => 'নতুন চাল', 'code' => 'CHL-001'])->assertSessionHasNoErrors();
        $this->add(['name' => 'আরেক চাল', 'code' => 'chl-001'])->assertSessionHasErrors('code');
        $this->add(['name' => 'আরেক চাল', 'code' => 'চাল ১'])->assertSessionHasErrors('code');

        $this->add(['name' => 'ধান', 'pack_unit_id' => $this->unit('maund'), 'pack_factor' => '400'])->assertSessionHasErrors('pack_factor');
        $this->add(['name' => 'ধান', 'pack_unit_id' => $this->unit('dozen'), 'pack_factor' => '12'])->assertSessionHasErrors('pack_unit_id');
        $this->add(['name' => 'ধান', 'pack_unit_id' => $this->unit('bag')])->assertSessionHasErrors('pack_factor');

        $this->add(['name' => 'বিনা দামের মাল', 'buy_price' => '', 'opening_qty' => '10'])->assertSessionHasErrors('opening_rate');
        $this->add(['name' => 'বিনা দামের মাল', 'buy_price' => '', 'opening_qty' => '10', 'opening_zero_ok' => '1'])->assertSessionHasNoErrors();
        $this->add(['name' => 'পরের মজুদ', 'opening_qty' => '10', 'opening_date' => now('Asia/Dhaka')->addDay()->toDateString()])->assertSessionHasErrors('opening_date');
    }

    public function test_a_service_keeps_no_stock(): void
    {
        $this->add(['name' => 'হোম ডেলিভারি', 'item_type' => 'service', 'track_stock' => '1', 'opening_qty' => '5', 'low_stock_qty' => '2'])
            ->assertSessionHasNoErrors();

        $item = $this->item('হোম ডেলিভারি');
        $this->assertFalse($item->track_stock);
        $this->assertEquals(0.0, $item->stockQty());
        $this->assertNull($item->low_stock_qty);
        $this->assertSame('none', $item->stockState());
    }

    public function test_edit_keeps_the_opening_stock_and_locks_the_unit_once_there_is_stock(): void
    {
        $this->add(['opening_qty' => '500']);
        $item = $this->item('মিনিকেট চাল');

        $this->put(route('panel.items.update', $item), [
            'item_type' => 'goods', 'name' => 'মিনিকেট চাল (নতুন)', 'category_id' => $this->category('grocery'),
            'base_unit_id' => $this->unit('piece'), 'track_stock' => '0', 'sell_price' => '70', 'opening_qty' => '1',
        ])->assertSessionHasNoErrors();

        $item->refresh();
        $this->assertSame('মিনিকেট চাল (নতুন)', $item->name);
        $this->assertSame($this->unit('kg'), $item->base_unit_id);
        $this->assertTrue($item->track_stock);
        $this->assertEquals(500.0, $item->stockQty());
        $this->assertEquals(70.0, (float) $item->sell_price);

        $this->put(route('panel.items.update', $item), ['item_type' => 'service', 'name' => 'x', 'category_id' => $this->category('grocery')])
            ->assertSessionHasErrors('item_type');
    }

    public function test_archive_restore_and_who_may_do_what(): void
    {
        $this->add(['opening_qty' => '500']);
        $item = $this->item('মিনিকেট চাল');

        $this->post(route('panel.items.archive', $item))->assertSessionHas('success');
        $this->assertTrue($item->fresh()->isArchived());
        $this->get(route('panel.items.index'))->assertViewHas('items', fn ($items) => ! $items->contains($item));

        $this->add()->assertSessionHasNoErrors(); // the name is free again while the old one is archived
        $this->post(route('panel.items.restore', $item))->assertSessionHas('error');

        $this->signInStaff($this->owner['business'], 'viewer');
        $this->get(route('panel.items.index'))->assertOk();
        $this->get(route('panel.items.create'))->assertForbidden();

        $this->signInOwner();
        $this->get(route('panel.items.show', $item))->assertNotFound();
    }
}
