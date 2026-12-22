<?php

namespace App\Modules\Listings\Tests;

use App\Modules\Items\Models\Item;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\ListingForm;
use App\Modules\Listings\Support\ListingPrices;
use App\Modules\Listings\Support\Listings;
use App\Modules\Listings\Support\ListingStatus;
use App\Modules\Listings\Support\ListingStock;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\OnlineStock\Support\OnlineStock;
use App\Modules\Settings\ShopRules;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\Stores;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M15.04, M15.05, M15.11 to M15.13: the seller's side of an online product. Added by hand (batch 12). */
class OnlineListingTest extends TestCase
{
    use ListingTestSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSeller();
    }

    private function row(Item $item, array $over = []): array
    {
        return array_replace(['item_id' => (string) $item->id, 'unit_id' => (string) $item->base_unit_id], $over);
    }

    public function test_the_form_saves_rows_prices_steps_and_online_quantity_in_bangla_digits(): void
    {
        $small = $this->item('চাল ছোট');
        $big = $this->item('চাল বড়');

        $this->post(route('panel.online_listings.store'), $this->fields() + [
            'specs' => [['label' => 'জাত', 'value' => 'মিনিকেট'], ['label' => '', 'value' => '']],
            'variants' => [
                0 => ['item_id' => '', 'label' => '', 'price' => ''],
                1 => $this->row($small, ['label' => 'সাধারণ', 'price' => '১২০.৫০', 'min_order' => '২', 'order_step' => '০.৫', 'max_order' => '২০', 'mode' => 'fixed', 'online_qty' => '৪০',
                    'tiers' => [['min_qty' => '', 'price' => ''], ['min_qty' => '১০', 'price' => '১১৫']]]),
                2 => ['item_id' => (string) $big->id, 'label' => 'বাছাই করা', 'mode' => 'shared', 'safety' => '১০'],
            ],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $listing = OnlineListing::query()->with('variants.tiers', 'variants.item')->sole();
        [$a, $b] = $listing->variants->all();
        $this->assertSame([12050, null], [$a->price_paisa, $b->price_paisa]);
        $this->assertSame(['2.000', '0.500', '20.000'], [$a->min_order, $a->order_step, $a->max_order]);
        $this->assertSame([['10.000', 11500]], $a->tiers->map(fn ($t) => [$t->min_qty, $t->price_paisa])->all());
        $this->assertSame([['label' => 'জাত', 'value' => 'মিনিকেট']], $listing->specRows());
        $this->assertSame(OnlineListing::DRAFT, $listing->status);
        // The product's own price counts where the row has none; the lowest one is the listing's.
        $this->assertSame(11000, ListingPrices::base($this->business, $b));
        $this->assertSame(11000, $listing->price_paisa);
        // 40 set apart, at most 20 an order; the other one all but 10.
        $this->assertSame([20000, 90000], [ListingStock::orderable($this->business, $listing, $a), ListingStock::orderable($this->business, $listing, $b)]);

        // Wholesale: from 10 the lower price; the order rule.
        $this->assertSame([12050, 60250], [ListingPrices::quote($this->business, $a, 5000)['rate_paisa'], ListingPrices::quote($this->business, $a, 5000)['amount_paisa']]);
        $this->assertSame(11500, ListingPrices::quote($this->business, $a, 10000)['rate_paisa']);
        $this->assertSame(['min', 'step', 'max', null], array_map(fn ($q) => ListingPrices::quote($this->business, $a, $q)['error'], [1000, 2300, 21000, 2500]));

        foreach (['show', 'edit'] as $page) {
            $this->get(route('panel.online_listings.'.$page, $listing))->assertOk()->assertSee('সাধারণ')->assertSee('বাছাই করা');
        }
    }

    public function test_a_wrong_row_is_told_at_its_own_field(): void
    {
        $item = $this->item('চাল');
        $post = fn (array $rows, array $fields = []) => $this->post(route('panel.online_listings.store'), $this->fields($fields) + ['variants' => $rows]);

        // The numbers of the rows are those of the form, also with an empty one before.
        $post([0 => ['item_id' => ''], 3 => $this->row($item, ['mode' => 'fixed', 'online_qty' => '101'])])->assertSessionHasErrors('variants.3.online_qty');
        $post([3 => $this->row($item, ['mode' => 'fixed'])])->assertSessionHasErrors('variants.3.online_qty');
        $post([2 => $this->row($item, ['tiers' => [['min_qty' => '5', 'price' => '150']]])])->assertSessionHasErrors('variants.2.tiers');
        $post([2 => $this->row($item, ['tiers' => [['min_qty' => '5', 'price' => '100'], ['min_qty' => '5', 'price' => '90']]])])->assertSessionHasErrors('variants.2.tiers');
        $post([1 => $this->row($item, ['min_order' => '5', 'max_order' => '2'])])->assertSessionHasErrors('variants.1.max_order');
        $post([$this->row($item, ['label' => 'ক']), $this->row($item, ['label' => 'খ'])])->assertSessionHasErrors('variants.1.item_id');
        $post([$this->row($item), $this->row($this->item('আরেকটা'), ['label' => 'খ'])])->assertSessionHasErrors('variants.0.label');
        $post([$this->row($item, ['unit_id' => $this->unit('litre')])])->assertSessionHasErrors('variants.0.unit_id');
        $post([$this->row($this->item('হালচাষ', ['item_type' => 'service', 'track_stock' => false], 0))])->assertSessionHasErrors('variants.0.item_id');
        $post([$this->row($item, ['price' => 'abc'])])->assertSessionHasErrors('variants.0.price');
        $this->assertSame(0, OnlineListing::query()->count());

        // The page after a refusal opens with what was typed.
        $this->from(route('panel.online_listings.create'))->followingRedirects()
            ->post(route('panel.online_listings.store'), $this->fields() + ['variants' => [3 => $this->row($item, ['price' => 'abc', 'tiers' => [['min_qty' => '৭', 'price' => '']]])]])
            ->assertOk()->assertSee('variants[3][price]', false)->assertSee('value="abc"', false)->assertSee('value="৭"', false);

        // In one listing already.
        Listings::save($this->business, null, $this->fields(), [$this->row($item)], null);
        $post([$this->row($item)])->assertSessionHasErrors('variants.0.item_id');
    }

    public function test_a_product_in_two_units_shares_one_online_quantity_and_saving_again_keeps_it(): void
    {
        $item = $this->item('ডাল', ['pack_unit_id' => $this->unit('bag'), 'pack_factor' => '25'], 100);
        $listing = Listings::save($this->business, null, $this->fields(), [
            $this->row($item, ['label' => 'খোলা', 'mode' => 'fixed', 'online_qty' => '25']),
            $this->row($item, ['label' => 'বস্তা', 'unit_id' => $this->unit('bag'), 'mode' => 'fixed', 'online_qty' => '1']),
        ], null);
        $given = fn () => OnlineStock::of($this->business, (string) $item->id, $this->store())['given'];
        $this->assertSame(50000, $given());

        // What the form shows and sends back changes nothing.
        $this->get(route('panel.online_listings.edit', $listing))->assertOk();
        $data = ListingForm::data($this->business, $listing->refresh());
        $this->assertSame(['50', '0'], array_column($data['rows'], 'online_qty'));
        $this->put(route('panel.online_listings.update', $listing), $this->fields() + ['variants' => $data['rows']])->assertSessionHasNoErrors();
        $this->assertSame(50000, $given());
        $this->put(route('panel.online_listings.update', $listing), $this->fields() + ['variants' => array_replace_recursive($data['rows'], [1 => ['mode' => 'off']])])
            ->assertSessionHasErrors('variants.1.mode');
    }

    public function test_the_area_is_never_wider_than_the_category_allows(): void
    {
        $slug = 'other';
        ShopRules::fake(['review_first' => 0, 'category_scope' => [$slug => 'district']]);
        $item = $this->item('ফুলকপি');
        $send = fn (string $scope) => $this->post(route('panel.online_listings.store'), $this->fields(['sale_scope' => $scope]) + ['variants' => [$this->row($item)]]);

        $send('division')->assertSessionHasErrors('sale_scope');
        $send('pickup')->assertSessionHasNoErrors();
        $this->assertSame('pickup', OnlineListing::query()->sole()->sale_scope);

        // Sellers may not choose a narrower one: the category's counts.
        ShopRules::fake(['review_first' => 0, 'category_scope' => [$slug => 'district'], 'seller_may_narrow' => false]);
        $listing = OnlineListing::query()->sole();
        $this->put(route('panel.online_listings.update', $listing), $this->fields(['sale_scope' => 'pickup']) + ['variants' => [$this->row($item)]])->assertSessionHasNoErrors();
        $this->assertSame('district', $listing->refresh()->sale_scope);
    }

    public function test_it_goes_online_only_when_complete_and_the_seller_switches_it(): void
    {
        $item = $this->item('চাল');
        $listing = Listings::save($this->business, null, $this->fields(['description' => null]), [$this->row($item, ['mode' => 'shared'])], null);
        $state = fn (string $action) => $this->post(route('panel.online_listings.state', $listing), ['action' => $action]);

        $state('submit')->assertSessionHas('error');
        $this->assertSame(OnlineListing::DRAFT, $listing->refresh()->status);
        $this->get(route('panel.online_listings.show', $listing))->assertOk()->assertSee(__('online_listings.missing_title'));

        $listing->forceFill(['description' => 'দেশি চাল, পাথর বাছা।'])->save();
        $this->post(route('panel.online_listings.photos.store', $listing), ['photos' => [UploadedFile::fake()->image('a.jpg', 900, 500)]])->assertSessionHasNoErrors();
        $state('submit')->assertSessionHas('success', __('online_listings.msg.live'));
        $this->assertNotNull(PublicListings::find((string) $listing->refresh()->slug));

        $state('pause')->assertSessionHas('success', __('online_listings.msg.paused'));
        $this->assertNull(PublicListings::find((string) $listing->slug));
        $state('pause')->assertSessionHas('error');
        $state('submit')->assertSessionHas('success');
        $this->assertTrue($listing->refresh()->isOnSale());

        // Buyers saw it: it is switched off, not deleted.
        $this->delete(route('panel.online_listings.destroy', $listing))->assertSessionHas('error');
        $this->assertSame(1, OnlineListing::query()->count());
        $this->get(route('panel.online_listings.show', $listing))->assertOk()->assertSee(route('shop.show', $listing->slug));
    }

    public function test_it_is_taken_off_and_put_back_by_itself(): void
    {
        $item = $this->item('চাল', [], 10);
        $listing = $this->live('চাল', item: $item);
        $this->assertTrue($listing->isOnSale());

        // Everything sold from the shop: no stock.
        $this->takeAll($item);
        $this->assertSame('stock', $listing->refresh()->hold_reason);
        $this->assertNull(PublicListings::find((string) $listing->slug));
        $this->get(route('panel.online_listings.index', ['held' => 1]))->assertOk()->assertSee(__('online_listings.hold.stock'));

        // New goods: shown again.
        $this->addStock($item, 5);
        $this->assertNull($listing->refresh()->hold_reason);

        // The product is switched off, then on.
        $item->forceFill(['status' => Item::ARCHIVED])->save();
        $this->assertSame('item', $listing->refresh()->hold_reason);
        $item->forceFill(['status' => Item::ACTIVE])->save();
        $this->assertNull($listing->refresh()->hold_reason);

        // Its price changes with the product's, and none means not for sale.
        $item->forceFill(['sell_price' => 125])->save();
        $this->assertSame(12500, $listing->refresh()->price_paisa);
        $item->forceFill(['sell_price' => null])->save();
        $this->assertSame('price', $listing->refresh()->hold_reason);
        $item->forceFill(['sell_price' => 130])->save();
        $this->assertTrue($listing->refresh()->isOnSale());
    }

    public function test_photos_are_added_ordered_and_removed(): void
    {
        $listing = $this->ready('চাল');
        $photos = route('panel.online_listings.photos.store', $listing);
        $this->post($photos, ['photos' => [UploadedFile::fake()->image('b.png', 2000, 1000), UploadedFile::fake()->image('c.jpg', 300, 300)]])->assertSessionHasNoErrors();
        [$first, $second] = $listing->photos()->get()->all();
        $this->assertSame(3, $listing->photos()->count());

        $this->patch(route('panel.online_listings.photos.main', [$listing, $second]))->assertSessionHas('success');
        $this->assertSame((string) $second->id, (string) $listing->photos()->first()->id);
        $this->get(route('panel.online_listings.photos.show', [$listing, $second, 'large']))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame(1200, getimagesizefromstring(Storage::disk('local')->get($second->path) ?? '')[0]);

        $this->delete(route('panel.online_listings.photos.destroy', [$listing, $first]))->assertSessionHas('success');
        Storage::disk('local')->assertMissing($first->path);
        $this->post($photos, ['photos' => [UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]])->assertSessionHasErrors('photos.0');
        $this->post($photos, [])->assertSessionHasErrors('photos');
        $this->post($photos, ['photos' => array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg", 50 + $i, 50), range(1, 9))])->assertSessionHasErrors('photos');
        $this->assertSame(2, $listing->photos()->count());

        // The last photo of a live one stays.
        ListingStatus::submit($this->business, $listing->refresh(), null);
        $this->delete(route('panel.online_listings.photos.destroy', [$listing, $second]));
        $this->delete(route('panel.online_listings.photos.destroy', [$listing, $listing->photos()->first()]))->assertSessionHas('error');
        $this->assertSame(1, $listing->photos()->count());
    }

    public function test_the_list_shows_states_and_the_form_gets_a_products_units(): void
    {
        $this->live('চালু চাল');
        $this->ready('খসড়া ডাল');

        $this->get(route('panel.online_listings.index'))->assertOk()->assertSee('চালু চাল')->assertSee('খসড়া ডাল')->assertSee('name="ids[]"', false);
        $this->get(route('panel.online_listings.index', ['status' => 'live']))->assertOk()->assertSee('চালু চাল')->assertDontSee('খসড়া ডাল');

        $item = $this->item('আটা', ['pack_unit_id' => $this->unit('bag'), 'pack_factor' => '50']);
        $answer = $this->getJson(route('panel.online_listings.product', $item))->assertOk()->json();
        $this->assertSame((string) $item->base_unit_id, $answer['base']);
        $this->assertStringContainsString('১১০', $answer['units'][$item->base_unit_id]['price']);
        $this->assertStringContainsString('৫,৫০০', $answer['units'][$this->unit('bag')]['price']);
        $this->assertStringContainsString('১০০', $answer['free']);
    }

    public function test_other_people_cannot_reach_it(): void
    {
        $listing = $this->ready('চাল');
        $this->signInStaff($this->business, 'viewer');
        $this->post(route('panel.online_listings.state', $listing), ['action' => 'submit'])->assertForbidden();
        $this->post(route('panel.online_listings.photos.store', $listing), [])->assertForbidden();
        $this->get(route('panel.online_listings.edit', $listing))->assertForbidden();

        $this->seller();
        $this->get(route('panel.online_listings.show', $listing))->assertNotFound();
        $this->get(route('panel.online_listings.photos.show', [$listing, $listing->photos()->first(), 'large']))->assertNotFound();
        $this->getJson(route('panel.online_listings.product', $listing->variants()->first()->item_id))->assertNotFound();
        $this->post(route('panel.online_listings.store'), $this->fields() + ['variants' => [['item_id' => (string) $listing->variants()->first()->item_id]]])->assertSessionHasErrors();
        $this->assertSame(OnlineListing::DRAFT, OnlineListing::query()->withoutGlobalScope('business')->sole()->status);
    }

    private function takeAll(Item $item): void
    {
        StockService::move($this->business, [['item' => $item, 'store' => Stores::ensureDefault($this->business), 'type' => 'sale_out', 'qty_base' => StockService::onHand((string) $item->id, $this->store())]],
            ['type' => 'test', 'id' => (string) Str::uuid()], now('Asia/Dhaka')->toDateString(), userId: (string) $this->owner['user']->id);
    }

    private function addStock(Item $item, int $kg): void
    {
        StockService::move($this->business, [['item' => $item, 'store' => Stores::ensureDefault($this->business), 'type' => 'purchase_in', 'qty_base' => $kg * 1000, 'total_paisa' => $kg * 8000]],
            ['type' => 'test', 'id' => (string) Str::uuid()], now('Asia/Dhaka')->toDateString(), userId: (string) $this->owner['user']->id);
    }
}
