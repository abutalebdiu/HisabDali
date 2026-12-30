<?php

namespace App\Modules\MedGoods\Tests;

use App\Models\AuditLog;
use App\Models\ProductCategory;
use App\Models\UnitConversion;
use App\Models\User;
use App\Modules\FeedGoods\Models\FeedGood;
use App\Modules\Items\Models\Item;
use App\Modules\Lots\Models\Lot;
use App\Modules\MedGoods\Models\MedDetail;
use App\Modules\MedGoods\Support\MedException;
use App\Modules\MedGoods\Support\Medicines;
use App\Modules\MedGoods\Support\MedWords;
use App\Modules\MedGoods\Support\UnitPrices;
use App\Modules\Stock\Support\ItemUnits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M83.01, M83.03 Medicines of a pharmacy: the form, strip and box, prices, changing one, an old product, rights. Added by hand (batch 46). */
class MedGoodsTest extends TestCase
{
    use MedSetup;
    use RefreshDatabase;

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function form(array $more = []): array
    {
        return $more + ['brand' => 'নমুনা-এ', 'generic' => 'Generic A', 'strength' => '৫০০ mg', 'form' => 'tablet', 'kind' => 'medicine', 'strip_pieces' => '১৪', 'box_count' => '১০', 'sale_unit' => 'strip', 'sell_piece' => '', 'sell_strip' => '২৫', 'sell_box' => '', 'buy_price' => '২০০', 'buy_per' => 'box', 'opening_unit' => 'piece'];
    }

    private function refused(string $reason, \Closure $do): void
    {
        try {
            $do();
            $this->fail('not refused: '.$reason);
        } catch (MedException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('med_goods.', $e->userMessage());
        }
    }

    public function test_a_new_medicine_with_its_first_batch_in_one_form(): void
    {
        $this->clean($this->get(route('panel.med_goods.create')));
        $this->post(route('panel.med_goods.store'), $this->form(['opening_qty' => '৫', 'opening_unit' => 'strip', 'lot_no' => 'NM-১', 'expires_on' => '2027-06-30', 'company_name' => 'নমুনা ফার্মা', 'shelf' => 'ক-২']))->assertSessionHasNoErrors()->assertRedirect();

        $med = MedDetail::query()->with('item.baseUnit')->sole();
        $this->assertSame(['নমুনা-এ ৫০০ mg', 'piece', '14.000000'], [$med->item->name, $med->item->baseUnit->key, (string) $med->item->pack_factor]);
        $this->assertSame(['generic a', '500mg', 14, 10, 'strip'], [$med->generic_key, $med->strength_key, $med->strip_pieces, $med->box_count, $med->sale_unit]);
        // The closed category, lots and expiry on, the company on the row every page of goods reads.
        $this->assertSame('medicine', ProductCategory::query()->find($med->item->category_id)->key);
        $good = FeedGood::query()->sole();
        $this->assertSame(['medicine', 'নমুনা ফার্মা'], [$good->kind, $good->company_name]);
        $lot = Lot::query()->sole();
        $this->assertSame(['NM-1', '2027-06-30', 70.0], [$lot->lot_no, $lot->expires_on->toDateString(), (float) $lot->qty_balance]);
        // 200 taka a box of 140: a strip is 20 taka, five strips 100 taka.
        $this->assertSame(10000, (int) DB::table('stock_movements')->sum('total_cost_paisa'));
        $this->assertSame([14 * 1000000, 140 * 1000000], [ItemUnits::factor($med->item, $this->business, $this->unit('strip')), ItemUnits::factor($med->item, $this->business, $this->unit('box'))]);
        $this->assertSame([179, 2500, 25000], array_map(fn ($u) => UnitPrices::of($med->refresh(), $u), MedDetail::UNITS));
        $this->assertSame('৫ পাতা', Medicines::say($med, 70));
        $this->assertSame('২ পাতা ৩ পিস', Medicines::say($med, '31.000'));

        $page = $this->clean($this->get(route('panel.med_goods.show', $med->item_id)));
        $page->assertSee('ব্যাচ NM-1')->assertSee('৳২৫.০০ / পাতা')->assertSee('তাক ক-২');
        $this->clean($this->get(route('panel.med_goods.index')))->assertSee('নমুনা-এ ৫০০ mg')->assertSee('৫ পাতা');
        $this->get(route('panel.med_goods.index', ['export' => 'csv']))->assertOk();
    }

    public function test_the_form_refuses_what_does_not_fit(): void
    {
        $post = fn (array $more) => $this->from(route('panel.med_goods.create'))->post(route('panel.med_goods.store'), $this->form($more));
        $post(['brand' => ''])->assertSessionHasErrors('brand');
        $post(['strip_pieces' => ''])->assertSessionHasErrors('strip_pieces');
        $post(['box_count' => '', 'buy_per' => 'box'])->assertSessionHasErrors('box_count');
        $post(['form' => 'cake', 'kind' => 'feed'])->assertSessionHasErrors(['form', 'kind']);
        $post(['opening_qty' => '3', 'buy_price' => ''])->assertSessionHasErrors('buy_price');
        $post(['brand' => ['a']])->assertSessionHasErrors('brand');
        $this->assertSame([0, 0, 0], [MedDetail::query()->count(), Item::query()->count(), FeedGood::query()->count()]);

        // Napkins and thermometers fit too, but they are no medicine.
        $post(['brand' => 'থার্মোমিটার', 'kind' => 'tool', 'form' => '', 'strength' => '', 'generic' => '', 'strip_pieces' => '', 'box_count' => '', 'sale_unit' => 'piece', 'sell_strip' => '', 'sell_piece' => '120', 'buy_per' => 'piece', 'buy_price' => '80'])->assertSessionHasNoErrors();
        $this->assertSame('other', ProductCategory::query()->find(Item::query()->sole()->category_id)->key);
    }

    public function test_the_same_medicine_is_not_written_twice_but_its_syrup_is_another(): void
    {
        $this->med('Sample A', ['code' => 'S-1']);
        $this->refused('already', fn () => $this->med(' sample  a ', ['strength' => '500mg']));
        $this->refused('code_taken', fn () => $this->med('Sample B', ['code' => 's-1']));
        $syrup = $this->med('Sample A', ['form' => 'syrup', 'strip_pieces' => null, 'box_count' => null]);
        $this->assertSame('Sample A 500 mg (সিরাপ)', $syrup->item->name);
        $this->assertSame(['piece'], $syrup->units());
        $box = $this->med('Ampoule', ['form' => 'injection', 'strip_pieces' => null, 'box_count' => 5]);
        $this->assertSame([$this->unit('piece') => 1, $this->unit('box') => 5], array_map(fn ($o) => $o['pieces'], Medicines::unitChoices($box)));
        $this->assertStringContainsString('Ampoule', implode('|', Medicines::options($this->business)));
    }

    public function test_generic_names_and_strengths_are_read_one_way(): void
    {
        $this->assertSame('caffeine+paracetamol', MedWords::generic(' Paracetamol  +  Caffeine '));
        $this->assertSame(MedWords::generic('Caffeine and paracetamol'), MedWords::generic('PARACETAMOL+CAFFEINE.'));
        $this->assertNull(MedWords::generic('  '));
        $this->assertSame('500mg', MedWords::strength('৫০০ মি.গ্রা.'));
        $this->assertSame('120mg/5ml', MedWords::strength('120 mg / 5 ml'));
        $this->assertSame('0.5mg', MedWords::strength('0.5 mg'));
        // The strengths go with their parts: turned round they are the same, crossed they are not.
        $this->assertSame(MedWords::strength('500+125 mg', 'Alpha + Beta'), MedWords::strength('125 mg + 500 mg', 'Beta + Alpha'));
        $this->assertNotSame(MedWords::strength('500+125 mg', 'Alpha + Beta'), MedWords::strength('125+500 mg', 'Alpha + Beta'));
    }

    public function test_prices_typed_and_prices_that_follow(): void
    {
        $med = $this->med('Sample A', ['sell_piece' => null, 'sell_strip' => '25', 'strip_pieces' => 14]);
        $this->assertSame(['piece' => null, 'strip' => 2500, 'box' => null], UnitPrices::typed($med->refresh()->load('item')));
        $this->clean($this->get(route('panel.med_goods.edit', $med->item_id)))->assertSee('value="২৫.০০"', false)->assertSee('placeholder="২৫০.০০"', false);

        // A new price of a strip takes the piece and the box with it.
        $edit = ['brand' => 'Sample A', 'generic' => 'Generic A', 'strength' => '500 mg', 'form' => 'tablet', 'kind' => 'medicine', 'strip_pieces' => '14', 'box_count' => '10', 'sale_unit' => 'piece'];
        $this->put(route('panel.med_goods.update', $med->item_id), $edit + ['sell_strip' => '২৮'])->assertSessionHasNoErrors()->assertRedirect();
        $med = Medicines::find($this->business, (string) $med->item_id);
        $this->assertSame([200, 2800, 28000], array_map(fn ($u) => UnitPrices::of($med, $u), MedDetail::UNITS));
        $this->assertSame([null, null], [$med->strip_paisa, $med->box_paisa]);
        // All three of their own.
        $this->put(route('panel.med_goods.update', $med->item_id), $edit + ['sell_piece' => '2.50', 'sell_strip' => '30', 'sell_box' => '290'])->assertSessionHasNoErrors();
        $med = Medicines::find($this->business, (string) $med->item_id);
        $this->assertSame([250, 3000, 29000], array_map(fn ($u) => UnitPrices::of($med, $u), MedDetail::UNITS));
        // A strip cheaper than its pieces: a box is ten of the strips, not a hundred of the pieces.
        $this->assertSame(['piece' => 200, 'strip' => 1800, 'box' => 18000], UnitPrices::work(['piece' => 200, 'strip' => 1800, 'box' => null], ['piece' => 1, 'strip' => 10, 'box' => 100]));
        // The price of the item changed on another page: strip and box follow it, not the old ones.
        $med->item->forceFill(['sell_price' => '3'])->save();
        $this->assertSame([300, 4200, 42000], array_map(fn ($u) => UnitPrices::of($med, $u), MedDetail::UNITS));
        $this->assertSame([], UnitPrices::own($this->business));
        // No price at all.
        $this->put(route('panel.med_goods.update', $med->item_id), $edit)->assertSessionHasNoErrors();
        $this->assertNull(UnitPrices::of(Medicines::find($this->business, (string) $med->item_id), 'strip'));
    }

    public function test_a_strip_of_another_size_while_there_is_stock(): void
    {
        $med = $this->med('Sample A');
        $this->buy($med, '5', 'strip', '15', 'B-1', '2027-06-30');
        $data = ['brand' => 'Sample A', 'generic' => 'Generic A', 'strength' => '500 mg', 'form' => 'tablet', 'kind' => 'medicine', 'strip_pieces' => '14', 'box_count' => '10', 'sale_unit' => 'piece', 'sell_piece' => '2'];
        $this->followingRedirects()->from(route('panel.med_goods.edit', $med->item_id))->put(route('panel.med_goods.update', $med->item_id), $data)->assertOk()->assertSee('৫০ পিস আছে')->assertSee('name="pack_ok"', false);
        $this->assertSame(10, $med->refresh()->strip_pieces);
        // Bought by the strip, so the strip stays.
        $this->from(route('panel.med_goods.edit', $med->item_id))->put(route('panel.med_goods.update', $med->item_id), ['strip_pieces' => ''] + $data)->assertSessionHasErrors('strip_pieces');
        // Said yes: the pieces stay 50, the paper of the purchase keeps strips of ten, the box follows the strip.
        $this->put(route('panel.med_goods.update', $med->item_id), $data + ['pack_ok' => '1'])->assertSessionHasNoErrors();
        $med = Medicines::find($this->business, (string) $med->item_id);
        $this->assertSame([14, 50.0, '3 strip 8 piece'], [$med->strip_pieces, $med->item->stockQty(), (function () use ($med) {
            app()->setLocale('en');
            $said = Medicines::say($med, $med->item->stockQty());
            app()->setLocale('bn');

            return $said;
        })()]);
        $this->assertSame(140 * 1000000, ItemUnits::factor($med->item, $this->business, $this->unit('box')));
        $this->assertSame('10.000000', (string) DB::table('stock_movements')->value('factor'));
        // The box was never used: it may go.
        $this->put(route('panel.med_goods.update', $med->item_id), ['box_count' => ''] + $data)->assertSessionHasNoErrors();
        $this->assertSame(0, UnitConversion::query()->where('scope', 'item')->count());
    }

    public function test_name_on_the_bill_follows_brand_and_strength(): void
    {
        $med = $this->med('Sample A');
        $data = ['brand' => 'Sample AA', 'generic' => 'Generic A', 'strength' => '250 mg', 'form' => 'tablet', 'kind' => 'medicine', 'strip_pieces' => '10', 'box_count' => '10', 'sale_unit' => 'piece', 'sell_piece' => '2'];
        $this->put(route('panel.med_goods.update', $med->item_id), $data)->assertSessionHasNoErrors();
        $this->assertSame('Sample AA 250 mg', Item::query()->sole()->name);
        Item::query()->sole()->forceFill(['name' => 'Sample AA (new pack)'])->save();
        $this->put(route('panel.med_goods.update', $med->item_id), ['strength' => '300 mg'] + $data)->assertSessionHasNoErrors();
        $this->assertSame('Sample AA (new pack)', Item::query()->sole()->name);
        $this->assertGreaterThan(0, AuditLog::query()->where('event', 'commerce.pharmacy.medicine.updated')->count());
    }

    public function test_an_old_product_is_put_on_the_list_and_one_is_taken_off(): void
    {
        $old = Item::query()->create(['item_type' => 'goods', 'name' => 'Old tablet', 'category_id' => Medicines::categoryId('tool'), 'base_unit_id' => $this->unit('piece'), 'sell_price' => '3', 'track_stock' => true]);
        $this->clean($this->get(route('panel.med_goods.adopt', ['item' => $old->id])))->assertSee('Old tablet');
        $data = ['item_id' => (string) $old->id, 'brand' => 'Old tablet', 'generic' => 'Generic A', 'kind' => 'medicine', 'strip_pieces' => '10', 'sale_unit' => 'strip', 'sell_strip' => '30'];
        $this->post(route('panel.med_goods.adopt.store'), $data)->assertSessionHasNoErrors()->assertRedirect(route('panel.med_goods.show', $old->id));
        $this->assertSame('medicine', ProductCategory::query()->find($old->refresh()->category_id)->key);
        $this->assertTrue((bool) $old->track_expiry);
        $this->from(route('panel.med_goods.adopt'))->post(route('panel.med_goods.adopt.store'), $data)->assertSessionHasErrors('item_id');

        $med = Medicines::find($this->business, (string) $old->id);
        $this->buy($med, '1', 'strip', '20', 'B-1', '2027-06-30');
        $this->delete(route('panel.med_goods.destroy', $old->id))->assertSessionHas('error');
        $this->refused('stock', fn () => Medicines::remove($this->business, Medicines::find($this->business, (string) $old->id)));
        $other = $this->med('Sample B');
        $this->delete(route('panel.med_goods.destroy', $other->item_id))->assertRedirect(route('panel.med_goods.index'));
        $this->assertSame([1, 1, 2], [MedDetail::query()->count(), FeedGood::query()->count(), Item::query()->count()]);
    }

    public function test_rights_other_shops_and_a_shop_without_the_module(): void
    {
        $med = $this->med('Sample A');
        $url = route('panel.med_goods.show', $med->item_id);
        $this->only(['core.inventory.item.view']);
        $this->get($url)->assertOk()->assertDontSee(route('panel.med_goods.edit', $med->item_id), false);
        $this->get(route('panel.med_goods.search', ['q' => 'gen']))->assertOk()->assertSee('Sample A');
        foreach ([route('panel.med_goods.create'), route('panel.med_goods.many'), route('panel.med_goods.adopt'), route('panel.med_goods.edit', $med->item_id)] as $shut) {
            $this->get($shut)->assertForbidden();
        }

        [, $other] = $this->owner('pharmacy');
        $this->pharmacyOn($other);
        $this->get($url)->assertNotFound();
        $this->get(route('panel.med_goods.search', ['q' => 'sample']))->assertOk()->assertDontSee('Sample A 500');
        $this->assertSame([], Medicines::options($other));

        // A shop of feed has none of these pages, and a pharmacy none of those of feed.
        $this->get(route('panel.feed_goods.index'))->assertStatus($this->get(route('panel.feed_goods.create'))->getStatusCode());
        $this->assertNotSame(200, $this->get(route('panel.feed_goods.index'))->getStatusCode());
        DB::table('business_modules')->where('business_id', $other->id)->where('module', 'M83')->update(['enabled' => false]);
        $this->freshAccess();
        $this->assertNotSame(200, $this->get(route('panel.med_goods.index'))->getStatusCode());
        $this->assertInstanceOf(User::class, $this->user);
    }

    public function test_every_page_in_english(): void
    {
        $med = $this->med('Sample A', ['company_name' => 'Sample Pharma', 'shelf' => 'A2', 'keep_cool' => true]);
        $this->med('Sample B', ['strength' => '250 mg']);
        $this->buy($med, '3', 'strip', '15', 'B-1', '2027-06-30');
        $this->buy($med, '1', 'strip', '15', 'B-0', '2026-12-20');
        foreach (['index', 'create', 'many', 'adopt'] as $page) {
            $this->english(route('panel.med_goods.'.$page));
        }
        $this->english(route('panel.med_goods.show', $med->item_id));
        $this->english(route('panel.med_goods.edit', $med->item_id));
        $this->english(route('panel.med_goods.search', ['q' => 'generic']));
        $this->english(route('panel.med_goods.search', ['q' => 'nothing here']));
    }
}
