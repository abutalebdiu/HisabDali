<?php

namespace App\Modules\BigListings\Tests;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\User;
use App\Modules\BigListings\Models\BigBrand;
use App\Modules\BigListings\Models\BigKind;
use App\Modules\BigListings\Models\BigListing;
use App\Modules\BigListings\Support\BigListings;
use App\Modules\BigListings\Support\BigSettings;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\ListingPhotos;
use App\Modules\Listings\Support\ListingStatus;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Settings\ShopRules;
use App\Modules\Storefront\Tests\ShopTestSetup;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/** A verified seller in Dhaka who sells vehicles, and short ways to one in the shop. Added by hand (batch 17). */
trait BigTestSetup
{
    use ShopTestSetup;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        // A Tuesday, 12:00 in Dhaka.
        Carbon::setTestNow(Carbon::parse('2026-12-22 06:00:00'));
        ShopRules::fake(['review_first' => 0]);
        BigSettings::fake([]);
        $this->openShop();
        $this->business = $this->owner['business'];
    }

    protected function tearDown(): void
    {
        ShopRules::fake(null);
        BigSettings::fake(null);
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function vehicles(): string
    {
        return (string) ProductCategory::query()->where('key', 'vehicles')->value('id');
    }

    private function kind(string $key = 'pickup'): string
    {
        return (string) BigKind::query()->where('key', $key)->value('id');
    }

    private function brand(string $name = 'Tata'): string
    {
        return (string) BigBrand::query()->where('name_en', $name)->value('id');
    }

    /** The form as a seller sends it. */
    private function form(array $over = []): array
    {
        return array_replace([
            'name' => 'টাটা পিকআপ ১ টন', 'name_en' => 'Tata pickup 1 ton', 'category_id' => $this->vehicles(), 'description' => 'এক মালিকের গাড়ি, নিয়মিত সার্ভিস করা।',
            'big_kind_id' => $this->kind(), 'big_brand_id' => $this->brand(), 'model' => 'Ace', 'made_year' => '২০১৯', 'km' => '৮৪,০০০', 'fuel' => 'diesel', 'condition' => 'used',
            'registration' => 'yes', 'registration_no' => 'ঢাকা মেট্রো-ন ৭৯-৯১৭৩', 'fitness' => 'yes', 'fitness_until' => '2027-03-12', 'tax_token' => 'no',
            'price_kind' => 'talk', 'price' => '১১,৫০,০০০', 'call_mobile' => '০১৭১১-২২৩৩৪৪', 'view_from' => '10:00', 'view_to' => '18:00', 'view_place' => 'সাভার বাসস্ট্যান্ড',
        ], $over);
    }

    /** Saved with a photo, still a draft. */
    private function draft(array $over = [], ?array $owner = null): OnlineListing
    {
        $owner ??= $this->owner;
        $this->backAs($owner);
        $this->post(route('panel.big_listings.store'), $this->form($over))->assertSessionHasNoErrors();
        $listing = OnlineListing::query()->withoutGlobalScope('business')->where('kind', 'big')->latest('created_at')->orderByDesc('id')->firstOrFail();
        ListingPhotos::add($owner['business'], $listing, [UploadedFile::fake()->image('v.jpg', 800, 600)]);

        return $listing->refresh();
    }

    /** In the shop, looked at by a visitor. */
    private function inShop(array $over = [], ?array $owner = null): OnlineListing
    {
        $owner ??= $this->owner;
        $listing = $this->draft($over, $owner);
        ListingStatus::submit($owner['business'], $listing, (string) $owner['user']->id);
        $this->visitor();

        return $listing->refresh();
    }

    private function big(OnlineListing $listing): BigListing
    {
        return BigListings::of($listing);
    }

    private function asAdmin(array $roles = ['super']): User
    {
        return $this->signInAdmin($roles);
    }

    private function buyer(string $mobile = '+8801811223344'): User
    {
        $user = User::factory()->create(['name' => 'করিম মিয়া', 'mobile' => $mobile]);
        $this->visitor();
        $this->actingAs($user, 'web');

        return $user;
    }

    private function heard(string $userId, string $type): int
    {
        return Notification::query()->where('user_id', $userId)->where('type', $type)->where('channel', 'in_app')->count();
    }

    /** Both languages, no word missing. */
    private function reads(string $url): TestResponse
    {
        foreach (['en', 'bn'] as $locale) {
            $page = $this->withSession(['locale' => $locale])->get($url)->assertOk();
            $this->assertDoesNotMatchRegularExpression('/\b(big_listings|listing_viewings|big_kinds|big_brands|online_listings|site|categories)\.[a-z_]+(\.[a-z_]+)*\b(?!\.(jpg|png|js|css))/', strip_tags((string) preg_replace('/<script.*?<\/script>/s', '', $page->getContent())), $url);
        }

        return $page;
    }
}
