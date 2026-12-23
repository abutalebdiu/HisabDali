<?php

namespace App\Modules\AdPackages\Tests;

use App\Models\Business;
use App\Models\User;
use App\Modules\AdPackages\Models\AdPackage;
use App\Modules\AdPackages\Models\AdPackageOrder;
use App\Modules\AdReview\Database\Seeders\AdRejectReasonSeeder;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Tests\AdTestSetup;
use App\Modules\Classifieds\Tests\LiveAds;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/** Packages are sold, the person of the ads owns a shop, and short ways to buy, pay and approve. No real company is ever called. Added by hand (batch 22). */
trait AdPackageTestSetup
{
    use AdTestSetup {
        AdTestSetup::setUp as setUpAds;
    }
    use LiveAds;

    private Business $shop;

    private int $txns = 0;

    protected function setUp(): void
    {
        $this->setUpAds();
        Carbon::setTestNow(Carbon::parse('2027-01-10 11:00', 'Asia/Dhaka'));
        $this->seed(AdRejectReasonSeeder::class);
        AdSettings::fake(['packages_on' => 1]);
        $this->shop = $this->newShop($this->person, 'রহিম ইলেকট্রনিক্স');
        $this->asOwner();
    }

    private function newShop(User $owner, string $name): Business
    {
        return BusinessSetup::create($owner, ['name' => $name, 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
    }

    private function asOwner(?User $user = null, ?Business $shop = null): static
    {
        $this->actingAs($user ?? $this->person, 'web')->withSession([CurrentBusiness::SESSION_KEY => ($shop ?? $this->shop)->getKey()]);
        $this->freshAccess();

        return $this;
    }

    /** @param array<string, mixed> $over */
    private function package(array $over = []): AdPackage
    {
        return AdPackage::create($over + ['name_bn' => 'ছোট দোকান', 'name_en' => 'Small shop', 'price_paisa' => 50000, 'ads_more' => 3, 'lift_hours' => 24, 'top_count' => 2]);
    }

    private function pick(AdPackage $package, int $months = 1, ?int $seen = null): TestResponse
    {
        return $this->asOwner()->post(route('panel.ad_package.store'), ['pick' => $package->id.':'.$months.':'.($seen ?? $package->price_paisa * $months)]);
    }

    private function buy(AdPackage $package, int $months = 1): AdPackageOrder
    {
        $this->pick($package, $months)->assertSessionHasNoErrors()->assertRedirect();

        return AdPackageOrder::query()->where('business_id', $this->shop->getKey())->orderByDesc('number')->firstOrFail();
    }

    /** @param array<string, mixed> $over */
    private function hand(string $txn, array $over = []): array
    {
        return $over + ['method' => 'bkash', 'sender_account' => '০১৭১১০০০০০১', 'txn_id' => $txn, 'paid_on' => now('Asia/Dhaka')->toDateString()];
    }

    private function sendMoney(AdPackageOrder $order, string $txn): TestResponse
    {
        return $this->asOwner()->post(route('panel.ad_package.pay', $order), $this->hand($txn));
    }

    private function approve(AdPackageOrder $order, array $over = []): TestResponse
    {
        $this->signInAdmin(['finance']);

        return $this->patch(route('admin.ad_package_orders.approve', $order), $over + ['amount_received' => (string) ($order->total_paisa / 100)]);
    }

    /** Bought, paid by hand and approved. */
    private function paid(AdPackage $package, int $months = 1): AdPackageOrder
    {
        $order = $this->buy($package, $months);
        $this->sendMoney($order, 'BKPKG'.str_pad((string) ++$this->txns, 5, '0', STR_PAD_LEFT))->assertSessionHasNoErrors();
        $this->approve($order)->assertSessionHasNoErrors()->assertRedirect();
        $this->asOwner();

        return $order->refresh();
    }

    /** A live ad in the name of the shop. @param array<string, mixed> $over */
    private function shopAd(array $over = [], string $title = 'Walton ফ্রিজ ২৫২ লিটার', string $category = 'fridges'): Ad
    {
        return $this->liveAd($title, $category, $over + ['business_id' => $this->shop->getKey()], $this->person);
    }

    /** All notices in the app of this person, newest first, as one text. */
    private function told(?User $user = null): string
    {
        return (string) json_encode(DB::table('notifications')->where('user_id', ($user ?? $this->person)->getKey())->where('channel', 'in_app')->orderByDesc('created_at')->orderByDesc('id')->get(), JSON_UNESCAPED_UNICODE);
    }

    /** Words of the language files that are missing show as their keys. */
    private function assertWordsThere(TestResponse $page, string $where): void
    {
        $page->assertOk();
        $this->assertDoesNotMatchRegularExpression('/\b(ad_package|ad_packages|ad_boosts|ad_prices|classifieds|ads_public|platform_pay|sms_payments|sms_purchases|invoice_payments|admin|panel|ui|market|billing)\.[a-z_]+(\.[a-z0-9_]+)*\b/',
            strip_tags((string) preg_replace(['/<script.*?<\/script>/s', '/<style.*?<\/style>/s'], '', (string) $page->getContent())), $where);
    }
}
