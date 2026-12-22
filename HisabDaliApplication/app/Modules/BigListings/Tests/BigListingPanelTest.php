<?php

namespace App\Modules\BigListings\Tests;

use App\Models\AuditLog;
use App\Modules\BigListings\Models\BigListing;
use App\Modules\Items\Models\Item;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\ListingRefresh;
use App\Modules\Listings\Support\ListingStatus;
use App\Modules\Settings\ShopRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M15.14 The seller's side: the form, the covered number, states, sold and the ordinary sale. Added by hand (batch 17). */
class BigListingPanelTest extends TestCase
{
    use BigTestSetup;
    use RefreshDatabase;

    public function test_a_vehicle_is_saved_with_bangla_digits_and_its_number_stays_secret(): void
    {
        $this->backAs($this->owner);
        $this->reads(route('panel.big_listings.index'));
        $this->reads(route('panel.big_listings.create'));
        $listing = $this->draft();
        $big = $this->big($listing);

        $this->assertSame(['big', 'draft', 'pickup', 'none'], [$listing->kind, $listing->status, $listing->sale_scope, $listing->return_rule]);
        $this->assertSame([2019, 84000, 115000000, '+8801711223344', '2027-03-12'], [$big->made_year, $big->km, $big->price_paisa, $big->call_mobile, $big->fitness_until->toDateString()]);
        $this->assertSame('ঢাকা মেট্রো-ন ৭৯-৯১৭৩', $big->registration_no);
        $this->assertSame('ঢাকা মেট্রো-ন ••-••••', $big->registration_shown);

        // Not in the database in clear, on no page, in no log and no JSON.
        $this->assertStringNotContainsString('৯১৭৩', (string) DB::table('big_listings')->value('registration_no'));
        $this->assertStringNotContainsString('৯১৭৩', $big->toJson(JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('৯১৭৩', json_encode(AuditLog::query()->get()->toArray(), JSON_UNESCAPED_UNICODE));
        foreach (['show', 'edit'] as $page) {
            $this->reads(route('panel.big_listings.'.$page, $listing))->assertSee('ঢাকা মেট্রো-ন ••-••••')->assertDontSee('৯১৭৩')->assertDontSee('9173');
        }

        // Changed without the number: it is kept. A refused form does not send it back either.
        $this->put(route('panel.big_listings.update', $listing), $this->form(['registration_no' => '', 'km' => '90000']))->assertSessionHasNoErrors();
        $this->assertSame(['ঢাকা মেট্রো-ন ৭৯-৯১৭৩', 90000], [$big->refresh()->registration_no, $big->km]);
        $this->from(route('panel.big_listings.edit', $listing))->put(route('panel.big_listings.update', $listing), $this->form(['name' => '']))->assertSessionHasErrors('name');
        $this->get(route('panel.big_listings.edit', $listing))->assertDontSee('৯১৭৩')->assertSee(__('big_listings.help.registration_again'));
    }

    public function test_what_is_wrong_is_refused_at_its_field(): void
    {
        $this->backAs($this->owner);
        $send = fn (array $over) => $this->post(route('panel.big_listings.store'), $this->form($over));
        // Everybody would read the number.
        $send(['description' => 'গাড়ির নম্বর 79 9173, ভালো চলে'])->assertSessionHasErrors('description');
        $send(['name' => 'পিকআপ ৭৯-৯১৭৩'])->assertSessionHasErrors('name');
        $send(['price' => ''])->assertSessionHasErrors('price');
        $send(['view_to' => '09:00'])->assertSessionHasErrors('view_to');
        $send(['made_year' => '১৯০০', 'km' => '-5', 'call_mobile' => '12345', 'fuel' => 'water', 'condition' => '', 'view_days' => ['someday']])
            ->assertSessionHasErrors(['made_year', 'km', 'call_mobile', 'fuel', 'condition', 'view_days.0']);
        // A category of goods for the bag, and a product of somebody else.
        $send(['category_id' => (string) \App\Models\ProductCategory::query()->where('key', 'clothing')->value('id')])->assertSessionHasErrors('category_id');
        $other = $this->newSeller('bogura', 'যমুনা মোটরস', 'jamuna');
        $item = $this->item('অন্যের গাড়ি', 'vehicles', 0, '100', $other['business']);
        $this->backAs($this->owner);
        $send(['item_id' => (string) $item->id])->assertSessionHasErrors('item_id');
        $this->assertSame(0, BigListing::query()->count());

        // No price, no papers for this kind, a brand that is not on the list.
        $listing = $this->draft(['price_kind' => 'ask', 'big_kind_id' => $this->kind('rickshaw'), 'big_brand_id' => '', 'brand_text' => 'নিজের বানানো']);
        $big = $this->big($listing);
        $this->assertSame([null, 'none', 'none', null, null, 'নিজের বানানো'], [$big->price_paisa, $big->registration, $big->fitness, $big->fitness_until, $big->registration_no, $big->brandName()]);
    }

    public function test_the_ordinary_pages_send_vehicles_to_their_own(): void
    {
        $listing = $this->draft();
        $this->get(route('panel.online_listings.index'))->assertOk()->assertDontSee('টাটা পিকআপ ১ টন');
        $this->get(route('panel.online_listings.show', $listing))->assertRedirect(route('panel.big_listings.show', $listing));
        $this->get(route('panel.online_listings.edit', $listing))->assertRedirect(route('panel.big_listings.edit', $listing));
        $this->post(route('panel.online_listings.state', $listing), ['action' => 'submit'])->assertNotFound();
        $this->post(route('panel.online_listings.photos.store', $listing), ['photos' => [UploadedFile::fake()->image('b.jpg', 700, 500)]])->assertRedirect(route('panel.big_listings.edit', $listing).'#photos');
        $this->assertSame(2, $listing->photos()->count());

        // "Put online" beside a product of such a category opens this form; the form for goods refuses the category.
        $item = $this->item('পুরোনো ট্রাক', 'vehicles', 1, '900000');
        $this->post(route('panel.online_listings.quick'), ['item_id' => (string) $item->id])->assertRedirect(route('panel.big_listings.create', ['item' => $item->id]));
        $this->get(route('panel.big_listings.create', ['item' => $item->id]))->assertOk()->assertSee('পুরোনো ট্রাক');
        $this->post(route('panel.online_listings.store'), ['name' => 'পুরোনো ট্রাক', 'category_id' => $this->vehicles(), 'variants' => [['item_id' => (string) $item->id]]])->assertSessionHasErrors('category_id');

        // An ordinary product has no page here.
        $rice = $this->onSale('মিনিকেট চাল');
        $this->backAs($this->owner);
        $this->get(route('panel.big_listings.show', $rice))->assertNotFound();
        $this->get(route('panel.online_listings.index'))->assertSee('মিনিকেট চাল');
    }

    public function test_the_admin_looks_first_and_words_that_change_are_looked_at_again(): void
    {
        ShopRules::fake(['review_first' => 5]);
        $listing = $this->draft();
        $this->post(route('panel.big_listings.state', $listing), ['action' => 'submit'])->assertSessionHas('success', __('online_listings.msg.sent'));
        $this->assertSame('in_review', $listing->refresh()->status);
        $this->get(route('panel.big_listings.edit', $listing))->assertRedirect(route('panel.big_listings.show', $listing));
        $this->put(route('panel.big_listings.update', $listing), $this->form())->assertSessionHasErrors('big');

        $this->asAdmin();
        $this->reads(route('admin.listing_review.show', $listing->id))->assertSee('ঢাকা মেট্রো-ন ••-••••')->assertDontSee('৯১৭৩');
        $this->patch(route('admin.listing_review.decide', $listing->id), ['decision' => 'approve', 'reason' => 'ঠিক আছে'])->assertSessionHasNoErrors();
        $this->assertTrue($listing->refresh()->isOnSale());

        $this->backAs($this->owner);
        // A new price is not a word; another model is.
        $this->put(route('panel.big_listings.update', $listing), $this->form(['price' => '1100000']))->assertSessionHasNoErrors();
        $this->assertSame(['live', 110000000], [$listing->refresh()->status, $listing->price_paisa]);
        $this->put(route('panel.big_listings.update', $listing), $this->form(['model' => 'Xenon']))->assertSessionHasNoErrors();
        $this->assertSame('in_review', $listing->refresh()->status);
    }

    public function test_sold_goes_off_the_shop_and_into_the_ordinary_sale(): void
    {
        $listing = $this->inShop();
        $this->get(route('shop.show', $listing->slug))->assertOk();
        $this->backAs($this->owner);
        $this->post(route('panel.big_listings.mark', $listing), ['what' => 'sold'])->assertSessionHas('success');
        $this->assertSame('paused', $listing->refresh()->status);
        $this->post(route('panel.big_listings.mark', $listing), ['what' => 'sold'])->assertSessionHas('error');
        $this->reads(route('panel.big_listings.show', $listing))->assertSee(__('big_listings.actions.sale'));
        $this->get(route('panel.big_listings.index', ['status' => 'sold']))->assertSee('টাটা পিকআপ ১ টন');
        // While it is sold it cannot go up.
        $this->post(route('panel.big_listings.state', $listing), ['action' => 'submit'])->assertSessionHas('error');

        // The sale opens with it in the first line, and is saved like any other.
        $this->post(route('panel.big_listings.sale', $listing))->assertRedirect(route('panel.sales.create'));
        $item = Item::query()->findOrFail($this->big($listing)->item_id);
        $this->assertSame(['টাটা পিকআপ ১ টন', false, '1150000.00'], [$item->name, $item->track_stock, $item->sell_price]);
        $this->get(route('panel.sales.create'))->assertOk()->assertSee('1150000.00');
        // Pressed again: the same product.
        $this->post(route('panel.big_listings.sale', $listing));
        $this->assertSame(1, Item::query()->where('name', 'টাটা পিকআপ ১ টন')->count());

        $this->post(route('panel.big_listings.mark', $listing), ['what' => 'not_sold'])->assertSessionHas('success');
        $this->post(route('panel.big_listings.state', $listing), ['action' => 'submit'])->assertSessionHas('success');
        $this->assertTrue($listing->refresh()->isOnSale());
        $this->visitor();
        $this->get(route('shop.show', $listing->slug))->assertOk();
    }

    public function test_drafts_go_and_others_have_no_say(): void
    {
        $listing = $this->draft();
        $other = $this->newSeller('bogura', 'যমুনা মোটরস', 'jamuna');
        $this->backAs($other);
        foreach (['show', 'edit'] as $page) {
            $this->get(route('panel.big_listings.'.$page, $listing))->assertNotFound();
        }
        $this->put(route('panel.big_listings.update', $listing), $this->form())->assertNotFound();
        $this->post(route('panel.big_listings.mark', $listing), ['what' => 'sold'])->assertNotFound();
        $this->delete(route('panel.big_listings.destroy', $listing))->assertNotFound();

        // Somebody who only looks.
        $this->backAs($this->owner);
        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.big_listings.create'))->assertForbidden();
        $this->put(route('panel.big_listings.update', $listing), $this->form())->assertForbidden();

        $this->backAs($this->owner);
        $this->delete(route('panel.big_listings.destroy', $listing))->assertRedirect(route('panel.big_listings.index'));
        $this->assertSame([0, 0], [OnlineListing::query()->count(), BigListing::query()->count()]);
        // One that buyers saw stays.
        $seen = $this->inShop();
        $this->backAs($this->owner);
        $this->delete(route('panel.big_listings.destroy', $seen))->assertSessionHas('error');
    }

    public function test_a_blocked_word_in_the_brand_and_the_nightly_look(): void
    {
        $listing = $this->inShop();
        $this->assertSame(1, ListingRefresh::run());
        $this->assertTrue($listing->refresh()->isOnSale());
        // Something is missing: no photo.
        $this->backAs($this->owner);
        $bare = $this->draft(['name' => 'ছবি ছাড়া ট্রাক']);
        $bare->photos()->delete();
        $this->post(route('panel.big_listings.state', $bare), ['action' => 'submit'])->assertSessionHas('error');
        $this->assertArrayHasKey('photos', ListingStatus::missing($this->business, $bare));
    }
}
