<?php

namespace App\Modules\ServiceCatalog\Tests;

use App\Modules\ServiceCatalog\Database\Seeders\ServiceCatalogSeeder;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Models\ServiceClosedArea;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Support\Areas;
use App\Modules\ServiceCatalog\Support\Catalog;
use App\Modules\ServiceCatalog\Support\PriceLimits;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceCatalog\Support\Slots;
use App\Modules\ServiceProviders\Tests\ProviderTestSetup;
use App\Support\Site\MarketCategories;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M81.01 to M81.04 The list of services as others read it: what is open, times, limits, closed places, the starting list. Added by hand (batch 22). */
class ServiceCatalogTest extends TestCase
{
    use ProviderTestSetup, RefreshDatabase;

    protected function tearDown(): void
    {
        ServiceSettings::fake(null);
        parent::tearDown();
    }

    public function test_the_starting_list_comes_once_and_keeps_what_the_admin_did(): void
    {
        $this->withoutVite();
        $this->seed(ServiceCatalogSeeder::class);
        $all = ServiceItem::query()->with(['options', 'category'])->get();
        $this->assertSame([44, 10], [$all->count(), ServiceCategory::query()->count()]);
        // Everything has both languages; what is not quoted has an option to price; the first pages' addresses still work.
        foreach ($all as $item) {
            $this->assertNotSame('', trim($item->name_bn.$item->name_en), $item->slug);
            $this->assertSame(count($item->lines('includes', 'bn')), count($item->lines('includes', 'en')), $item->slug);
            $this->assertSame(count($item->lines('excludes', 'bn')), count($item->lines('excludes', 'en')), $item->slug);
            $this->assertNotSame([], $item->lines('includes'), $item->slug);
            $this->assertTrue($item->isQuoted() || $item->options->isNotEmpty(), $item->slug);
            $this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', $item->slug);
        }
        $this->assertSame(44, Catalog::items()->count());
        $this->assertSame(0, $all->pluck('options')->flatten()->filter(fn ($o) => $o->suggest_paisa || $o->min_paisa || $o->max_paisa)->count());

        // The admin renames one, switches one off and deletes one: a new run leaves all three.
        $this->signInAdmin(['super']);
        ServiceItem::query()->where('slug', 'mehendi')->update(['name_bn' => 'মেহেদির নকশা']);
        ServiceItem::query()->where('slug', 'facial')->update(['is_active' => false]);
        $this->delete(route('admin.service_items.destroy', ServiceItem::query()->where('slug', 'painting')->value('id')))->assertRedirect(route('admin.service_items.index'));
        $this->seed(ServiceCatalogSeeder::class);
        $this->assertSame(43, ServiceItem::query()->count());
        $this->assertSame('মেহেদির নকশা', ServiceItem::query()->where('slug', 'mehendi')->value('name_bn'));
        $this->assertNull(Catalog::find('facial'));
        $this->assertNull(Catalog::find('painting'));
    }

    public function test_only_what_is_on_and_can_have_a_price_is_open(): void
    {
        $fixed = $this->serviceItem('one');
        $quoted = $this->serviceItem('two', ServiceItem::VISIT_QUOTE, []);
        $bare = $this->serviceItem('three', ServiceItem::HOURLY, []);
        $this->assertEqualsCanonicalizing(['one', 'two'], Catalog::items()->pluck('slug')->all());
        $this->assertNull(Catalog::find('three'));
        $fixed->options->first()->update(['is_active' => false]);
        $this->assertSame(1, Catalog::find('one')->options->count());
        $fixed->options()->update(['is_active' => false]);
        $this->assertNull(Catalog::find('one'));
        $quoted->category->update(['is_active' => false]);
        $this->assertSame([0, 0, null], [Catalog::items()->count(), Catalog::categories()->count(), Catalog::category('test-ac')]);
        $this->assertSame('three', $bare->slug);
    }

    public function test_words_are_found_in_both_languages_and_in_the_kind(): void
    {
        $this->seed(ServiceCatalogSeeder::class);
        $this->assertContains('ac-jet-wash', Catalog::items(null, 'এসি ওয়াশ')->pluck('slug')->all());
        $this->assertContains('fridge-repair', Catalog::items(null, 'FRIDGE repair')->pluck('slug')->all());
        // "Plumbing" stands only in the name of the kind.
        $this->assertContains('tap-basin', Catalog::items(null, 'plumbing')->pluck('slug')->all());
        $this->assertCount(0, Catalog::items(null, '%'));
        $this->assertCount(5, Catalog::items(Catalog::category('cleaning')));
    }

    public function test_warranty_goes_from_the_service_to_its_kind_to_the_setting(): void
    {
        ServiceSettings::fake(['warranty_days' => 9]);
        $item = $this->serviceItem();
        $this->assertSame(9, Catalog::warranty($item));
        $item->category->update(['warranty_days' => 3]);
        $this->assertSame(3, Catalog::warranty($item));
        $item->update(['warranty_days' => 0]);
        $this->assertSame(0, Catalog::warranty($item));
    }

    public function test_slots_have_words_and_their_hours_are_those_of_bangladesh(): void
    {
        ServiceSettings::fake(['slots' => ['09-11', 'x', '11-13', '18-20']]);
        $this->assertSame(['09-11', '11-13', '18-20'], Slots::all());
        app()->setLocale('bn');
        $this->assertSame('সকাল ৯টা – ১১টা', Slots::label('09-11'));
        $this->assertSame('সন্ধ্যা ৬টা – ৮টা', Slots::label('18-20'));
        app()->setLocale('en');
        $this->assertSame(['9 to 11 am', '11 am to 1 pm', '2 to 4 pm', '10 pm to 12 am'], array_map(Slots::label(...), ['09-11', '11-13', '14-16', '22-24']));
        $this->assertSame('2026-12-27 03:00', Slots::starts('2026-12-27', '09-11')->utc()->format('Y-m-d H:i'));
        $this->assertSame('2026-12-28 00:00', Slots::ends('2026-12-27', '22-24')->format('Y-m-d H:i'));
        $this->assertFalse(Slots::isSlot('11-09'));
    }

    public function test_a_closed_place_shuts_what_it_names_and_no_more(): void
    {
        $ac = $this->serviceItem('one');
        $other = $this->serviceItem('two', kind: 'test-other');
        $close = fn (string $district, ?string $upazila, ?ServiceItem $of) => ServiceClosedArea::create(['district' => $district, 'upazila' => $upazila, 'service_category_id' => $of?->service_category_id, 'reason' => 'x']);
        $this->assertTrue(Areas::isOpen('dhaka', 'সাভার', $ac));
        $close('dhaka', 'সাভার', $ac);
        $this->assertSame([false, true, true, true], [Areas::isOpen('dhaka', 'সাভার', $ac), Areas::isOpen('dhaka', 'ধামরাই', $ac), Areas::isOpen('dhaka', null, $ac), Areas::isOpen('dhaka', 'সাভার', $other)]);
        $close('gazipur', null, null);
        $this->assertSame([false, false, true], [Areas::isOpen('gazipur', 'শ্রীপুর', $other), Areas::isOpen('gazipur'), Areas::isOpen('dhaka')]);
        $close('dhaka', null, $other);
        $this->assertSame([false, true], [Areas::isOpen('dhaka', 'সাভার', $other->category), Areas::isOpen('dhaka', 'ধামরাই', $ac->category)]);
    }

    public function test_price_limits_count_only_while_they_are_on(): void
    {
        $item = $this->serviceItem();
        [$one, $two] = $item->options->all();
        $item->category->update(['min_paisa' => 50000, 'max_paisa' => 200000, 'visit_max_paisa' => null]);
        $two->update(['min_paisa' => 90000, 'suggest_paisa' => 120000]);
        $item->load('category', 'options');
        ServiceSettings::fake(['visit_max_paisa' => 30000]);
        $this->assertNull(PriceLimits::refuse($item, $one, 100));
        $this->assertNull(PriceLimits::refuse($item, null, 9999900, true));
        $this->assertNull(PriceLimits::hint($two));

        ServiceSettings::fake(['limits_on' => 1, 'suggest_on' => 1, 'visit_limit_on' => 1, 'visit_max_paisa' => 30000]);
        $this->assertStringContainsString('৳৫০০', (string) PriceLimits::refuse($item, $one, 49999));
        $this->assertNull(PriceLimits::refuse($item, $one, 50000));
        $this->assertStringContainsString('৳২,০০০', (string) PriceLimits::refuse($item, $one, 200001));
        // The option goes by its own numbers: no upper limit there.
        $this->assertNotNull(PriceLimits::refuse($item, $two, 89999));
        $this->assertNull(PriceLimits::refuse($item, $two, 900000));
        $this->assertSame([120000, null], [PriceLimits::hint($two), PriceLimits::hint($one)]);
        $this->assertStringContainsString('৳৩০০', (string) PriceLimits::refuse($item, null, 30001, true));
        $item->category->update(['visit_max_paisa' => 50000]);
        $this->assertNull(PriceLimits::refuse($item, null, 50000, true));
    }

    public function test_the_one_category_list_takes_the_kinds_of_service_from_the_admin(): void
    {
        // Nothing there yet: the first names stand, so that the short form works.
        $this->assertContains('ac', array_column(MarketCategories::in('services'), 'slug'));
        $ads = array_column(MarketCategories::in('ads'), 'slug');
        $this->seed(ServiceCatalogSeeder::class);
        ServiceCategory::query()->where('slug', 'ac')->update(['name_bn' => 'এসির সব কাজ']);
        ServiceCategory::query()->where('slug', 'tv')->update(['is_active' => false]);
        ServiceCategory::query()->where('slug', 'plumbing')->update(['is_active' => false]);
        request()->attributes->remove(MarketCategories::class);

        $this->assertSame(['ac', 'appliance', 'mobile-computer', 'electric', 'cleaning', 'shifting', 'parlour', 'home-repair'], array_column(MarketCategories::in('services'), 'slug'));
        $this->assertSame('এসির সব কাজ', MarketCategories::find('ac')['bn']);
        // Ads go on in every category that had them, also where booking is off.
        $this->assertEqualsCanonicalizing($ads, array_column(MarketCategories::in('ads'), 'slug'));
        $this->assertSame(['ads'], MarketCategories::find('plumbing')['in']);
    }
}
