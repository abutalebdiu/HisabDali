<?php

namespace App\Modules\MedReturns\Tests;

use App\Models\BusinessModule;
use App\Modules\Featured\Support\FeaturedRules;
use App\Modules\FeedGoods\Models\FeedGood;
use App\Modules\FeedGoods\Support\Goods;
use App\Modules\Items\Models\Item;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\ListingException;
use App\Modules\Listings\Support\ListingRefresh;
use App\Modules\Listings\Support\ListingStatus;
use App\Modules\Listings\Tests\ListingTestSetup;
use App\Modules\MedGoods\Support\Medicines;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Sellers\Database\Seeders\ModerationRuleSeeder;
use App\Modules\Sellers\Models\ModerationRule;
use App\Modules\Sellers\Support\ClosedGoods;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M83.05, M60, M78 Medicine never slips online under another name or category; only the legal permission and a checked drug licence together open it. Added by hand (batch 46). */
class MedicineOnlineTest extends TestCase
{
    use ListingTestSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSeller();
    }

    private function pharmacy(bool $on = true): void
    {
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $this->business->id, 'module' => 'M83'], ['enabled' => $on]);
        ModuleSwitch::flush();
        $this->business->refresh();
    }

    /** An ordinary product told to be medicine; its name and category stay harmless. */
    private function tell(Item $item, string $kind = 'medicine'): void
    {
        Goods::adopt($this->business, (string) $item->id, ['kind' => $kind], (string) $this->owner['user']->id);
        // The category of the list is left again, as somebody would who wants to get round it.
        Item::query()->withoutGlobalScope('business')->whereKey($item->id)->update(['category_id' => $this->category()]);
    }

    /** @return list<string> */
    private function codes(OnlineListing $listing): array
    {
        return array_values(array_unique(array_column(ListingStatus::verdict($this->business, $listing->fresh())->reasons, 'code')));
    }

    public function test_another_name_and_category_do_not_open_it(): void
    {
        $this->seed(ModerationRuleSeeder::class);
        $this->pharmacy();
        $item = $this->item('সবুজ দানা');
        $this->tell($item);
        $listing = $this->ready('সবুজ দানা', [], [], $item->fresh());
        $this->assertContains('legal_closed', $this->codes($listing));
        $this->assertNotTrue(rescue(fn () => ListingStatus::submit($this->business, $listing, (string) $this->owner['user']->id)->isLive(), fn ($e) => $e instanceof ListingException ? false : throw $e, false));
        $this->assertFalse($listing->fresh()->isLive());
        $this->assertSame('category', FeaturedRules::whyNot($this->business, $listing));
        $this->assertSame(['legal' => false, 'licence' => false, 'open' => false], ClosedGoods::state($this->business));

        // The permission alone is not enough, nor the licence of another kind.
        ModerationRule::query()->where('category_id', ClosedGoods::categoryId())->firstOrFail()->forceFill(['legal_open' => true])->save();
        $this->approvedLicence($this->business, $this->admin, ['licence_type' => 'trade']);
        $this->assertSame(['licence_missing'], $this->codes($listing));
        $this->assertSame(['legal' => true, 'licence' => false, 'open' => false], ClosedGoods::state($this->business));

        // Both: it may go, still looked at by the admin first, and never shown forward.
        $this->approvedLicence($this->business, $this->admin, ['licence_type' => 'drug']);
        $this->assertSame([], $this->codes($listing));
        $this->assertSame(['legal' => true, 'licence' => true, 'open' => true], ClosedGoods::state($this->business));
        $this->assertSame('category', ListingStatus::whyReview($this->business, $listing, ListingStatus::verdict($this->business, $listing)));
        $this->assertSame('category', FeaturedRules::whyNot($this->business, $listing));

        // A tool of the shop, a thermometer, is no medicine.
        $tool = $this->item('সাদা ঘড়ি');
        $this->tell($tool, 'tool');
        $this->assertSame([], $this->codes($this->ready('সাদা ঘড়ি', [], [], $tool->fresh())));
    }

    public function test_a_listing_made_before_is_held_when_the_product_is_told_to_be_medicine(): void
    {
        $this->seed(ModerationRuleSeeder::class);
        $item = $this->item('সবুজ দানা');
        $listing = $this->live('সবুজ দানা', [], [], $item);
        $this->assertTrue($listing->isLive());
        $this->assertNull($listing->hold_reason);
        $this->pharmacy();
        $this->tell($item);
        $this->assertSame('rule', $listing->fresh()->hold_reason);
    }

    /** Batch 47: medicine and vaccine for animals are held as a pharmacy's are; feed, supplements, tools and what was never listed stay as they were. */
    public function test_medicine_of_a_feed_shop_or_a_vet_clinic_is_held_too_and_feed_is_not(): void
    {
        $this->seed(ModerationRuleSeeder::class);

        foreach (['M60', 'M78'] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->where('business_id', $this->business->id)->whereIn('module', ['M60', 'M78'])->delete();
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $this->business->id, 'module' => $module], ['enabled' => true]);
            ModuleSwitch::flush();
            $this->business->refresh();

            foreach (['medicine' => true, 'vaccine' => true, 'feed' => false, 'supplement' => false, 'tool' => false] as $kind => $closed) {
                $item = $this->item($name = 'সবুজ দানা '.$module.' '.$kind);
                $live = $this->live($name, [], [], $item);
                $this->assertNull($live->hold_reason, $name);
                $this->tell($item, $kind);
                $this->assertSame($closed ? [(string) $item->id] : [], ClosedGoods::among($this->business, [(string) $item->id]), $name);
                // Live before: held at once, or left alone.
                $this->assertSame($closed ? 'rule' : null, $live->fresh()->hold_reason, $name);
                $this->assertSame($closed, in_array('legal_closed', $this->codes($live), true), $name);
                $this->assertSame($closed ? 'category' : null, FeaturedRules::whyNot($this->business, $live), $name);
            }
        }

        // Never put on the list of such a shop: as it was.
        $this->assertSame([], ClosedGoods::among($this->business, [(string) $this->item('সাদা দানা')->id]));
    }

    /** A listing from before this rule: nobody touches its product, the round of the night finds it. */
    public function test_a_listing_of_a_feed_shop_from_before_is_found_by_the_round(): void
    {
        $this->seed(ModerationRuleSeeder::class);
        $item = $this->item('সবুজ দানা');
        $listing = $this->live('সবুজ দানা', [], [], $item);
        $this->tell($item);
        OnlineListing::query()->withoutGlobalScope('business')->whereKey($listing->id)->update(['hold_reason' => null]);
        ListingRefresh::run();
        $this->assertSame('rule', $listing->fresh()->hold_reason);
    }

    /** Told to be a thing that is no medicine, though the list has its generic or it is a tablet. */
    public function test_a_kind_changed_to_tool_does_not_open_a_medicine(): void
    {
        $this->seed(ModerationRuleSeeder::class);
        $this->pharmacy();
        $by = (string) $this->owner['user']->id;

        foreach ([['সবুজ দানা', ['generic' => 'নমুনাজল']], ['সাদা দানা', ['form' => 'tablet']]] as [$name, $more]) {
            $item = $this->item($name, ['base_unit_id' => $this->unit('piece')], 0);
            $med = Medicines::adopt($this->business, (string) $item->id, ['brand' => $name, 'kind' => 'medicine'] + $more, $by);
            $this->assertSame([(string) $item->id], ClosedGoods::among($this->business, [(string) $item->id]));
            Medicines::change($this->business, $med, ['brand' => $name, 'kind' => 'tool'] + $more, $by);
            $this->assertSame([(string) $item->id], ClosedGoods::among($this->business, [(string) $item->id]), $name);
            $this->pharmacy(false);
            $this->assertSame([(string) $item->id], ClosedGoods::among($this->business, [(string) $item->id]), $name);
            $this->pharmacy();
        }

        // With neither it is a thing of the shop.
        Medicines::change($this->business, $med->fresh(), ['brand' => 'সাদা দানা', 'kind' => 'tool'], $by);
        $this->assertSame([], ClosedGoods::among($this->business, [(string) $item->id]));
    }

    /** Batch 48: taken off the list it is still what it was, until somebody says there that it is something else. */
    public function test_a_medicine_taken_off_the_list_stays_closed_until_it_is_told_to_be_something_else(): void
    {
        $this->seed(ModerationRuleSeeder::class);
        $by = (string) $this->owner['user']->id;

        foreach (['medicine', 'vaccine'] as $kind) {
            $item = $this->item($name = 'সবুজ দানা '.$kind);
            $live = $this->live($name, [], [], $item);
            $this->tell($item, $kind);
            $this->assertSame('rule', $live->fresh()->hold_reason);
            Goods::remove($this->business, FeedGood::query()->where('item_id', $item->id)->with('item')->firstOrFail());
            $this->assertSame([[(string) $item->id], 'rule'], [ClosedGoods::among($this->business, [(string) $item->id]), $live->fresh()->hold_reason], $kind);
            $this->assertContains('legal_closed', $this->codes($live));
            // The round of the night does not open it either; the list does.
            ListingRefresh::run();
            $this->assertSame('rule', $live->fresh()->hold_reason);
            $this->tell($item, 'tool');
            $this->assertSame([[], null], [ClosedGoods::among($this->business, [(string) $item->id]), $live->fresh()->hold_reason], $kind);
            // A tool taken off the list was never a medicine.
            Goods::remove($this->business, FeedGood::query()->where('item_id', $item->id)->with('item')->firstOrFail());
            $this->assertSame([], ClosedGoods::among($this->business, [(string) $item->id]), $kind);
        }

        // Of a pharmacy whose module is switched off afterwards: a vitamin with a generic was closed there and stays so.
        $this->pharmacy();
        $item = $this->item('সাদা দানা', ['base_unit_id' => $this->unit('piece')], 0);
        $med = Medicines::adopt($this->business, (string) $item->id, ['brand' => 'সাদা দানা', 'kind' => 'supplement', 'generic' => 'নমুনাজল'], $by);
        Medicines::remove($this->business, $med->load('item'));
        $this->pharmacy(false);
        $this->assertSame([(string) $item->id], ClosedGoods::among($this->business, [(string) $item->id]));
        // One typed in a feed shop and never listed stays as it was.
        $this->assertSame([], ClosedGoods::among($this->business, [(string) $this->item('কালো দানা')->id]));
    }

    /** Typed or imported among the products and never put on the list, or taken off it again: nobody said yet that it is no medicine. */
    public function test_a_product_of_a_pharmacy_that_is_not_on_the_list_does_not_go_online(): void
    {
        $this->seed(ModerationRuleSeeder::class);
        $this->pharmacy();
        $by = (string) $this->owner['user']->id;
        $item = $this->item('সবুজ দানা');
        $listing = $this->ready('সবুজ দানা', [], [], $item);
        $this->assertContains('legal_closed', $this->codes($listing));

        $clock = $this->item('সাদা ঘড়ি');
        $this->tell($clock, 'tool');
        $live = $this->live('সাদা ঘড়ি', [], [], $clock->fresh());
        $this->assertNull($live->hold_reason);
        Goods::remove($this->business, FeedGood::query()->where('item_id', $clock->id)->with('item')->firstOrFail());
        $this->assertSame('rule', $live->fresh()->hold_reason);
    }
}
