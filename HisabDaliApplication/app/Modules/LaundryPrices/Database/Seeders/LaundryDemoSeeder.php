<?php

namespace App\Modules\LaundryPrices\Database\Seeders;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\LaundryOrders\Database\Seeders\LaundryOrderDemo;
use App\Modules\LaundryPrices\Models\LaundryGarment;
use App\Modules\LaundryPrices\Models\LaundryWork;
use App\Modules\LaundryPrices\Support\Catalog;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\LaundryPrices\Support\Prices;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Local demo for M43: "পরিষ্কার লন্ড্রি", a business of রহিম উদ্দিন with
 * clothes, kinds of work and prices. Prices are invented. Safe to run again:
 * it stops when the business has clothes. The other parts of the laundry add
 * their rows in run() with a fill($business) of their own. Added by hand
 * (batch 27).
 */
class LaundryDemoSeeder extends Seeder
{
    public const BUSINESS = 'পরিষ্কার লন্ড্রি';

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'laundry', 'district' => 'dhaka', 'upazila' => 'সাভার', 'address' => 'সাভার বাজার রোড']);
        self::open($business);

        try {
            LaundryGarment::query()->exists() || $this->prices($business, (string) $owner->getKey());
            // Batch 27: the other parts of the laundry add their fill($business) here, each safe to run again.
            LaundryOrderDemo::fill($business->fresh());
            // M43.03, M43.04: before the bills, which can take the order that is ready.
            \App\Modules\LaundryTrips\Database\Seeders\LaundryTripDemo::fill($business->fresh());
            // M43.05: an advance, a bill, a claim.
            \App\Modules\LaundryBills\Database\Seeders\LaundryBillDemo::fill($business->fresh());
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    /** The demo business, or null before this seeder ran. */
    public static function business(): ?Business
    {
        return Business::query()->where('name', self::BUSINESS)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', '+8801711000001')->select('id'))->first();
    }

    /** Open it as its owner. The caller closes it again (Auth::forgetUser, CurrentBusiness::clear). */
    public static function open(Business $business): void
    {
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $business->owner_id)->first());
        Auth::setUser(User::query()->findOrFail($business->owner_id));
    }

    private function prices(Business $business, string $by): void
    {
        // Garment => taka for iron, wash and iron, dry wash; null = not offered.
        $list = [
            'shirt' => [10, 30, 80], 'pant' => [10, 35, 100], 'panjabi' => [15, 40, 100], 'saree' => [40, 80, 150], 'salwar_kameez' => [25, 60, 150], 'suit' => [60, null, 350], 'bedsheet' => [20, 60, null], 'blanket' => [null, null, 300], 'curtain' => [null, 80, 200],
        ];
        Catalog::fromSamples($business, array_keys($list), ['iron', 'wash_iron', 'dry_wash', 'wash_kilo'], $by);
        $garments = Catalog::garments($business)->keyBy('key');
        $works = Catalog::works($business)->keyBy('key');
        $prices = [(string) $works['wash_kilo']->getKey() => ['' => 8000]];

        foreach (['iron', 'wash_iron', 'dry_wash'] as $i => $key) {
            foreach ($list as $garment => $taka) {
                $prices[(string) $works[$key]->getKey()][(string) $garments[$garment]->getKey()] = $taka[$i] === null ? null : $taka[$i] * 100;
            }
        }

        Prices::save($business, $prices);
        LaundrySettings::save($business, ['express_rules' => [['id' => (string) Str::uuid(), 'hours' => 24, 'type' => 'percent', 'value' => 5000]], 'closed_days' => [5]]);
    }

    /** Garment and kind of work by the key of the sample, for the rows of the other parts. @return array{garments: \Illuminate\Support\Collection<string, LaundryGarment>, works: \Illuminate\Support\Collection<string, LaundryWork>} */
    public static function lists(Business $business): array
    {
        return ['garments' => Catalog::garments($business)->keyBy('key'), 'works' => Catalog::works($business)->keyBy('key')];
    }
}
