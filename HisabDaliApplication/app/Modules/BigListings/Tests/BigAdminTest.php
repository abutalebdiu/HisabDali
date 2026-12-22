<?php

namespace App\Modules\BigListings\Tests;

use App\Models\ProductCategory;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\BigListings\Models\BigKind;
use App\Modules\BigListings\Models\BigListing;
use App\Modules\BigListings\Support\BigListings;
use App\Modules\BigListings\Support\BigSettings;
use App\Modules\BigListings\Support\Registration;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Listings\Models\OnlineListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M15.14 The admin's lists, rules and the tick on a category; what an export holds. Added by hand (batch 17). */
class BigAdminTest extends TestCase
{
    use BigTestSetup;
    use RefreshDatabase;

    public function test_the_pages_and_the_rules(): void
    {
        $this->asAdmin();
        foreach (['admin.big_listing_fees.index', 'admin.big_kinds.index', 'admin.big_kinds.create', 'admin.big_brands.index', 'admin.big_brands.create', 'admin.big_listings.settings'] as $name) {
            $this->reads(route($name));
        }
        $values = ['free_days' => '৩০', 'end_notice_days' => '৫', 'call_per_day' => '10', 'days_ahead' => '14', 'notice_hours' => '2', 'slot_minutes' => '45', 'max_open' => '3', 'remind_hours' => '6', 'guest_viewings' => '1'];
        $this->put(route('admin.big_listings.settings.save'), $values)->assertSessionHasNoErrors();
        $this->assertSame([30, 45, 0, 1], [BigSettings::get('free_days'), BigSettings::get('slot_minutes'), BigSettings::get('call_login'), BigSettings::get('guest_viewings')]);
        BigSettings::fake(null);
        $this->assertSame(30, BigSettings::get('free_days'));
        $this->put(route('admin.big_listings.settings.save'), ['slot_minutes' => '5', 'days_ahead' => 'x'] + $values)->assertSessionHasErrors(['slot_minutes', 'days_ahead']);

        // Finance looks at the rules but does not change them.
        $this->asAdmin(['finance']);
        $this->get(route('admin.big_listings.settings'))->assertOk();
        $this->put(route('admin.big_listings.settings.save'), $values)->assertForbidden();
        $this->post(route('admin.big_kinds.store'), [])->assertForbidden();
        $this->asAdmin(['support']);
        $this->get(route('admin.big_kinds.index'))->assertForbidden();
    }

    public function test_a_kind_that_is_used_stays_and_one_switched_off_is_not_offered(): void
    {
        $listing = $this->draft();
        $kind = BigKind::query()->where('key', 'pickup')->sole();
        $this->asAdmin();
        $this->from(route('admin.big_kinds.show', $kind))->delete(route('admin.big_kinds.destroy', $kind))->assertSessionHas('error');
        $kind->update(['is_active' => false]);
        $this->assertArrayNotHasKey((string) $kind->id, BigKind::options());
        // The listing that has it can still be changed.
        $this->backAs($this->owner);
        $this->put(route('panel.big_listings.update', $listing), $this->form())->assertSessionHasNoErrors();
        $this->post(route('panel.big_listings.store'), $this->form(['registration_no' => '']))->assertSessionHasErrors('big_kind_id');
    }

    public function test_a_ticked_category_takes_its_goods_out_of_the_bag(): void
    {
        $listing = $this->onSale('ধান কাটার মেশিন', 'farm_tools', '2500000');
        $this->assertFalse($listing->isBig());
        $category = ProductCategory::query()->where('key', 'farm_tools')->sole();
        $this->asAdmin();
        $this->reads(route('admin.categories.edit', $category))->assertSee(__('categories.fields.is_big'));
        $form = ['name_bn' => $category->name_bn, 'name_en' => $category->name_en, 'vertical_key' => 'agri', 'sections' => ['shop'], 'sort' => '135'];
        $this->put(route('admin.categories.update', $category), $form + ['is_big' => '1'])->assertSessionHasNoErrors();

        $listing->refresh();
        $big = BigListing::query()->where('online_listing_id', $listing->id)->sole();
        $this->assertTrue($listing->isBig());
        $this->assertSame([250000000, 'other', true], [$big->price_paisa, $big->bigKind->key, $listing->isOnSale()]);
        $this->assertNotNull($big->item_id);
        $this->visitor();
        $this->reads(route('shop.show', $listing->slug))->assertSee('ধান কাটার মেশিন')->assertDontSee(__('site.shop.add_to_cart'));

        // While something is listed there the tick stays.
        $this->asAdmin();
        $this->put(route('admin.categories.update', $category), $form)->assertSessionHasErrors('is_big');
        $empty = ProductCategory::query()->where('key', 'crafts')->sole();
        $crafts = ['name_bn' => 'হস্তশিল্প', 'name_en' => 'Handicrafts', 'vertical_key' => 'core', 'sections' => ['shop'], 'sort' => '75'];
        $this->put(route('admin.categories.update', $empty), $crafts + ['is_big' => '1'])->assertSessionHasNoErrors();
        $this->put(route('admin.categories.update', $empty), $crafts)->assertSessionHasNoErrors();
        $this->assertFalse($empty->refresh()->is_big);

        // A category under it follows.
        $child = ProductCategory::create(['key' => 'harvesters', 'name_bn' => 'হারভেস্টার', 'name_en' => 'Harvesters', 'parent_id' => $category->id, 'sections' => ['shop'], 'sort' => 1]);
        $this->assertTrue(BigListings::isBig($child));
        $this->assertArrayHasKey((string) $child->id, BigListings::categoryOptions());
        $this->assertArrayNotHasKey((string) $child->id, BigListings::otherCategoryOptions());
    }

    public function test_the_export_and_a_closed_account(): void
    {
        $listing = $this->inShop();
        $user = $this->buyer();
        $this->post(route('shop.big.viewing', $listing->slug), ['day' => '2026-12-24', 'time' => '11:00', 'name' => 'করিম মিয়া', 'mobile' => '01811223344'])->assertSessionHasNoErrors();
        $sets = collect(ExportSets::business($this->business)['sets'])->keyBy('key');
        $this->assertContains('registration_no', $sets['big_listings']['drop']);
        $this->assertContains('sender_account', $sets['big_listing_fees']['drop']);
        $this->assertContains('view_key', $sets['listing_viewings']['drop']);
        $this->assertContains('listing_viewings', collect(ExportSets::personal($user))->pluck('key')->all());
        $this->assertTrue(class_exists(AccountDeletion::class));
        $this->assertSame(1, OnlineListing::query()->withoutGlobalScope('business')->count());
    }

    public function test_the_cover_of_a_number(): void
    {
        foreach (['ঢাকা মেট্রো-গ ৭৯-৯১৭৩' => 'ঢাকা মেট্রো-গ ••-••••', 'Dhaka Metro-Ga 79-9173' => 'Dhaka Metro-Ga ••-••••', '799173' => '••-••••', 'বগুড়া ট-11-0022' => 'বগুড়া ট ••-••••'] as $number => $shown) {
            $this->assertSame($shown, Registration::shown((string) $number));
        }
        $this->assertTrue(Registration::isIn('ঢাকা মেট্রো-গ ৭৯-৯১৭৩', 'নম্বর 79.9173 দেখুন'));
        $this->assertFalse(Registration::isIn('ঢাকা মেট্রো-গ ৭৯-৯১৭৩', '২০১৯ সালের, ৮৪,০০০ কিমি'));
        $this->assertFalse(Registration::isIn('ABC', 'ABC'));
        $this->assertFalse(Registration::isIn(null, 'যা খুশি'));
    }
}
