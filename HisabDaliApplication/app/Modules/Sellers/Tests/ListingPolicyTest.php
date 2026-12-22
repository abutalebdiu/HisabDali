<?php

namespace App\Modules\Sellers\Tests;

use App\Models\ProductCategory;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Sellers\Database\Seeders\ModerationRuleSeeder;
use App\Modules\Sellers\Models\ModerationRule;
use App\Modules\Sellers\Support\ListingPolicy;
use App\Modules\Sellers\Support\ListingVerdict;
use App\Modules\Sellers\Support\ModerationRules;
use App\Modules\Sellers\Support\WordMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** M24.05 and M15.02: which product may go online. Added by hand (batch 10). */
class ListingPolicyTest extends TestCase
{
    use RefreshDatabase;
    use SellerTestSetup;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->seed(ProductCategorySeeder::class);
        $this->seed(ModerationRuleSeeder::class);
    }

    private function category(string $key): string
    {
        return (string) ProductCategory::query()->where('key', $key)->firstOrFail()->getKey();
    }

    public function test_whole_words_match_with_bangla_endings_and_not_inside_other_words(): void
    {
        $terms = WordMatch::split("মদ, পিস্তল; gun\nদেশি মদ");

        $this->assertSame('মদ', WordMatch::find('দেশি মদের বোতল', $terms));
        $this->assertSame('পিস্তল', WordMatch::find('পিস্তলের খাপ', $terms));
        $this->assertSame('gun', WordMatch::find('Guns for sale', $terms));
        $this->assertNull(WordMatch::find('মদিনা আতর, Gunny bag', $terms));
    }

    public function test_the_starting_list_stops_bad_products_and_lets_good_ones_pass(): void
    {
        foreach (['হরিণের মাংস', 'বেনসন সিগারেট', 'জাটকা মাছ', 'ঘুমের ওষুধ'] as $name) {
            $this->assertSame(ListingVerdict::BLOCKED, ListingPolicy::check(null, ['name' => $name])->status, $name);
        }

        foreach (['গ্লু গান', 'Wine red saree', 'গুল আহমেদ লন', 'দেশি মাগুর মাছ', 'খাঁটি মধু'] as $name) {
            $this->assertTrue(ListingPolicy::check(null, ['name' => $name])->allowed(), $name);
        }

        $this->assertTrue(ListingPolicy::check(null, ['name' => 'রোলেক্স first copy'])->needsReview());
        $this->assertSame(0, ModerationRule::query()->where('lawyer_checked', true)->count());

        // Seeding again never brings back what the admin removed.
        ModerationRules::delete(ModerationRule::query()->where('title_en', 'Antiques')->firstOrFail());
        $count = ModerationRule::query()->count();
        $this->seed(ModerationRuleSeeder::class);
        $this->assertSame($count, ModerationRule::query()->count());
    }

    public function test_a_restricted_category_stays_closed_until_the_law_allows_and_then_needs_a_licence(): void
    {
        $owner = $this->seller();
        $business = $owner['business'];
        $admin = $this->signInAdmin();
        $product = ['name' => 'কীটনাশক ১০০ মিলি', 'category_id' => $this->category('pesticide')];
        $rule = ModerationRule::query()->where('category_id', $product['category_id'])->firstOrFail();

        $this->approvedLicence($business, $admin, ['licence_type' => 'pesticide', 'number' => 'P-1']);
        $this->assertSame('legal_closed', ListingPolicy::check($business, $product)->reasons[0]['code']);

        ModerationRules::setLegal($rule, true, 'অনুমতির চিঠি এসেছে', (string) $admin->getKey());
        $this->assertTrue(ListingPolicy::check($business, $product)->allowed());
        // The licence is for the main address and for retail only.
        $this->assertSame('licence_missing', ListingPolicy::check($business, $product + ['scale' => 'wholesale'])->reasons[0]['code']);
        $this->assertSame(ListingVerdict::LICENCE, ListingPolicy::check(null, $product)->status);

        // Removing the rule closes the category again, it never opens it.
        ModerationRules::delete($rule->refresh());
        $this->assertSame('category_closed', ListingPolicy::check($business, $product)->reasons[0]['code']);
    }

    public function test_a_good_product_still_waits_for_a_verified_seller(): void
    {
        $owner = $this->seller();
        $product = ['name' => 'দেশি মুরগির ডিম'];

        $this->assertTrue(ListingPolicy::check($owner['business'], $product)->allowed());
        $this->assertSame('seller_not_verified', ListingPolicy::mayGoLive($owner['business'], $product)->reasons[0]['code']);

        $this->approveSeller($owner['business'], $owner['user'], $this->signInAdmin());
        $this->assertTrue(ListingPolicy::mayGoLive($owner['business']->fresh(), $product)->allowed());
    }
}
