<?php

namespace App\Modules\Listings\Tests;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\ListingStatus;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\Settings\Requests\ShopRulesRequest;
use App\Modules\Settings\ShopRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M15.12 The admin's look at online products, and when it is needed. Added by hand (batch 12). */
class ListingReviewTest extends TestCase
{
    use ListingTestSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSeller();
    }

    private function decide(OnlineListing $listing, string $decision, string $reason = 'ছবি ও দাম ঠিক আছে')
    {
        return $this->patch(route('admin.listing_review.decide', $listing->id), ['decision' => $decision, 'reason' => $reason]);
    }

    public function test_the_first_products_of_a_new_seller_wait_for_the_admin(): void
    {
        ShopRules::fake(['review_first' => 1]);
        $first = $this->ready('চাল এক');
        $this->post(route('panel.online_listings.state', $first), ['action' => 'submit'])->assertSessionHas('success', __('online_listings.msg.sent'));
        $this->assertSame(OnlineListing::IN_REVIEW, $first->refresh()->status);
        $this->assertNull(PublicListings::find((string) $first->slug));
        // Locked meanwhile.
        $this->get(route('panel.online_listings.edit', $first))->assertRedirect(route('panel.online_listings.show', $first));
        $this->get(route('panel.online_listings.show', $first))->assertOk()->assertSee(__('online_listings.actions.withdraw'));

        $this->asAdmin();
        $this->get(route('admin.listing_review.index'))->assertOk()->assertSee('চাল এক');
        $this->get(route('admin.listing_review.index', ['q' => 'নেই এমন']))->assertOk()->assertDontSee('চাল এক');
        $this->get(route('admin.listing_review.show', $first->id))->assertOk()->assertSee('চাল এক')->assertSee(__('online_listings.review.rules_ok'));
        $this->get(route('admin.listing_review.photo', [$first->id, $first->photos()->first()->id, 'small']))->assertOk();
        $this->decide($first, 'approve', '')->assertSessionHasErrors('reason');
        $this->decide($first, 'stop')->assertSessionHasErrors('reason');
        $this->decide($first, 'approve')->assertSessionHasNoErrors();

        $this->assertTrue($first->refresh()->isOnSale());
        $this->assertNotNull(PublicListings::find((string) $first->slug));
        $this->assertDatabaseHas('notifications', ['business_id' => $this->business->id, 'type' => 'listing.decision']);

        // One was looked at, so the next goes online at once.
        $this->backAs($this->owner);
        $second = $this->live('চাল দুই');
        $this->assertSame(OnlineListing::LIVE, $second->status);
    }

    public function test_a_limited_category_is_always_looked_at(): void
    {
        ProductCategory::query()->where('key', 'other')->update(['requires_registration' => true]);
        $listing = $this->ready('বিশেষ পণ্য');
        $this->post(route('panel.online_listings.state', $listing), ['action' => 'submit'])->assertSessionHas('success', __('online_listings.msg.sent'));
        $this->assertSame(OnlineListing::IN_REVIEW, $listing->refresh()->status);

        // Closed for everybody until it is legal: not even sent.
        ProductCategory::query()->where('key', 'other')->update(['is_restricted' => true]);
        $closed = $this->ready('বন্ধ ক্যাটাগরির পণ্য');
        $this->post(route('panel.online_listings.state', $closed), ['action' => 'submit'])->assertSessionHas('error');
        $this->assertSame(OnlineListing::DRAFT, $closed->refresh()->status);
    }

    public function test_the_admin_sends_back_stops_and_opens_again(): void
    {
        $listing = $this->live('চাল');
        $this->asAdmin();
        $this->decide($listing, 'stop', 'ভুল ছবি দেওয়া হয়েছে')->assertSessionHasNoErrors();
        $listing->refresh();
        $this->assertSame([OnlineListing::REJECTED, true, 'ভুল ছবি দেওয়া হয়েছে'], [$listing->status, $listing->stopped_by_admin, $listing->status_reason]);
        $this->assertNull(PublicListings::find((string) $listing->slug));
        $this->decide($listing, 'restore', 'ঠিক করা হয়েছে')->assertSessionHasNoErrors();
        $this->assertTrue($listing->refresh()->isOnSale());

        $this->decide($listing, 'stop', 'আবার ভুল ছবি')->assertSessionHasNoErrors();
        $this->backAs($this->owner);
        $this->get(route('panel.online_listings.show', $listing))->assertOk()->assertSee('আবার ভুল ছবি')->assertSee(__('online_listings.state_text.stopped'));
        // Sent again by the seller: the admin looks first.
        $this->post(route('panel.online_listings.state', $listing), ['action' => 'submit']);
        $this->assertSame(OnlineListing::IN_REVIEW, $listing->refresh()->status);

        $this->asAdmin();
        $this->decide($listing, 'reject', 'ছবি এখনো ভুল')->assertSessionHasNoErrors();
        $this->assertSame([OnlineListing::REJECTED, false], [$listing->refresh()->status, $listing->stopped_by_admin]);
        $this->decide($listing, 'restore', 'ঠিক করা হয়েছে')->assertSessionHasErrors('reason');
        $this->assertGreaterThanOrEqual(5, $listing->decisions()->count());
    }

    public function test_new_words_on_a_live_product_are_looked_at_again_only_where_needed(): void
    {
        $listing = $this->live('চাল');
        $row = fn () => ['variants' => [['item_id' => (string) $listing->variants()->first()->item_id, 'price' => '115', 'mode' => 'shared']]];
        $this->put(route('panel.online_listings.update', $listing), $this->fields(['name' => 'নতুন নামের চাল']) + $row())->assertSessionHasNoErrors();
        $this->assertSame([OnlineListing::LIVE, 11500], [$listing->refresh()->status, $listing->price_paisa]);

        ShopRules::fake(['review_first' => 3]);
        // A price is not words.
        $this->put(route('panel.online_listings.update', $listing), $this->fields(['name' => 'নতুন নামের চাল']) + ['variants' => [['price' => '118'] + $row()['variants'][0]]])->assertSessionHasNoErrors();
        $this->assertSame([OnlineListing::LIVE, 11800], [$listing->refresh()->status, $listing->price_paisa]);
        $this->put(route('panel.online_listings.update', $listing), $this->fields(['name' => 'আবার নতুন নাম']) + $row())->assertSessionHas('success', __('online_listings.msg.saved_review'));
        $this->assertSame(OnlineListing::IN_REVIEW, $listing->refresh()->status);

        $this->post(route('panel.online_listings.state', $listing), ['action' => 'pause'])->assertSessionHas('success', __('online_listings.msg.withdrawn'));
        $this->assertSame(OnlineListing::DRAFT, $listing->refresh()->status);
    }

    public function test_only_the_right_admin_and_never_on_their_own_business(): void
    {
        ShopRules::fake(['review_first' => 5]);
        $listing = $this->ready('চাল');
        ListingStatus::submit($this->business, $listing, null);

        // The seller's own panel never opens the admin's pages.
        auth('admin')->logout();
        $this->get(route('admin.listing_review.show', $listing->id))->assertRedirect();

        $this->signInAdmin(['finance']);
        $this->decide($listing, 'approve')->assertForbidden();

        $this->asAdmin();
        DB::table('businesses')->where('id', $this->business->id)->update(['owner_id' => $this->admin->id]);
        $this->decide($listing, 'approve')->assertSessionHasErrors('reason');
        $this->assertSame(OnlineListing::IN_REVIEW, $listing->refresh()->status);
        $this->assertNotNull(Business::query()->find($this->business->id));
    }

    public function test_the_admin_sets_how_many_first_products_are_looked_at(): void
    {
        $this->asAdmin();
        ShopRules::fake(null);
        $this->get(route('admin.settings.shop'))->assertOk()->assertSee('name="review_first"', false);
        $scope = collect(ShopRulesRequest::editableCategories())->mapWithKeys(fn ($c) => [$c['slug'] => $c['scope']])->all();
        $this->put(route('admin.settings.shop.update'), [
            'charge_upazila' => '30', 'charge_district' => '50', 'charge_division' => '100', 'charge_country' => '150', 'basis' => 'order', 'free_min' => '1000',
            'scope' => $scope, 'vehicle_fee' => '0', 'vehicle_days' => '30', 'review_first' => '২',
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, ShopRules::get('review_first'));
    }
}
