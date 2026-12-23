<?php

namespace App\Modules\ServiceProviders\Database\Seeders;

use App\Models\Business;
use App\Models\User;
use App\Modules\IdentityChecks\Models\IdentityPaper;
use App\Modules\IdentityChecks\Support\IdentityChecks;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Support\Catalog;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Models\ProviderPaper;
use App\Modules\ServiceProviders\Support\Offers;
use App\Modules\ServiceProviders\Support\ProviderChecks;
use App\Modules\ServiceProviders\Support\Providers;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use App\Support\Site\Upazilas;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;

/**
 * Local demo for M81: five providers in Dhaka, Gazipur and Chattogram with
 * prices, areas, times and checks (M81.10), the first of them a business of রহিম উদ্দিন, and a
 * sixth that waits for the admin. Everything is invented, also the numbers.
 * Runs after ServiceCatalogSeeder and PortalDemoSeeder; safe to run again.
 * Added by hand (batch 22).
 */
class ServiceProviderDemoSeeder extends Seeder
{
    private const DAILY = ['09-11', '11-13', '14-16', '16-18', '18-20'];

    public function run(): void
    {
        $items = Catalog::items()->keyBy('slug');

        if ($items->isEmpty()) {
            return;
        }

        $admin = User::query()->where('mobile', '+8801711000009')->value('id');

        foreach (self::rows() as $row) {
            $owner = User::query()->firstOrCreate(['mobile' => $row['mobile']], ['name' => $row['owner'], 'password' => 'hisab1234', 'district' => $row['district'], 'upazila' => $row['upazila']]);
            $business = Business::query()->where('owner_id', $owner->getKey())->where('name', $row['name'])->first()
                ?? BusinessSetup::create($owner, ['name' => $row['name'], 'type' => 'repair', 'district' => $row['district'], 'upazila' => $row['upazila']]);

            if (Providers::of($business) !== null) {
                continue;
            }

            CurrentBusiness::clear();
            $p = Providers::save($business, [
                'name' => $row['name'], 'kind' => $row['kind'], 'experience_years' => $row['years'], 'about' => $row['about'], 'district' => $row['district'], 'upazila' => $row['upazila'],
                'visit_paisa' => $row['visit'] * 100, 'at_once' => $row['at_once'],
            ], $row['areas']);
            $this->prices($p, $items->all(), $row['prices']);
            Offers::saveRates($p, array_map(fn (array $r) => ['id' => null, 'kind' => $r[0], 'name' => $r[1], 'unit' => $r[2], 'price_paisa' => $r[3] * 100, 'category_id' => null], $row['rates']));
            Providers::setWeek($p, $row['week']);
            // M81.10 (batch 23): drawn pictures and a made up NID; the last one waits with its papers.
            $this->identity($owner, $row['nid'], $admin === null || ! $row['let_in'] ? null : (string) $admin);
            ProviderChecks::send($p, ProviderChecks::photoKind($p), $this->picture($row['name']), null, null, (string) $owner->getKey());
            empty($row['police']) || ProviderChecks::send($p, ProviderPaper::POLICE, $this->picture('police'), 'DEMO-'.$p->number, now('Asia/Dhaka')->subMonths(2)->toDateString(), (string) $owner->getKey());
            $p = Providers::send($p, (string) $owner->getKey(), true);

            if ($admin !== null && $row['let_in']) {
                foreach ($p->papers()->where('state', ProviderPaper::WAITING)->get() as $paper) {
                    ProviderChecks::pass($paper, (string) $admin);
                }
                foreach (ProviderChecks::kinds($p)->keys() as $kind) {
                    ProviderChecks::skill($p, (string) $kind, true, 'phone', null, (string) $admin);
                }

                Providers::decide($p, 'let_in', null, (string) $admin);
            }
        }

        CurrentBusiness::clear();
    }

    /** The verified mark of the owner, or a check that waits when there is no admin. */
    private function identity(User $owner, string $nid, ?string $admin): void
    {
        if (IdentityChecks::open($owner) !== null) {
            return;
        }

        $owner->mobile_verified_at ?? $owner->forceFill(['mobile_verified_at' => now()])->save();
        $check = IdentityChecks::send($owner, ['name' => $owner->name, 'nid' => $nid, 'birth_date' => '1988-05-12'], array_map(fn (string $k) => $this->picture($k), array_combine(IdentityPaper::KINDS, IdentityPaper::KINDS)));
        $admin === null || ! $check->isWaiting() || IdentityChecks::verify($check, $nid, $admin);
    }

    /** A drawn picture, another one for every word. */
    private function picture(string $word): UploadedFile
    {
        $image = imagecreatetruecolor(800, 800);
        $n = crc32($word);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 225, 220));
        imagefilledellipse($image, 400, 330, 260, 320, imagecolorallocate($image, 60 + $n % 120, 80 + ($n >> 8) % 120, 70 + ($n >> 16) % 120));
        imagefilledellipse($image, 400, 760, 620, 480, imagecolorallocate($image, 40 + ($n >> 4) % 120, 90, 120));
        $path = (string) tempnam(sys_get_temp_dir(), 'demo');
        imagejpeg($image, $path, 85);

        return new UploadedFile($path, 'demo.jpg', 'image/jpeg', null, true);
    }

    /** @param array<string, ServiceItem> $items @param array<string, list<int>|null> $prices slug => taka for each option in order; null = the general visit charge */
    private function prices(Provider $p, array $items, array $prices): void
    {
        $rows = [];

        foreach (array_intersect_key($prices, $items) as $slug => $taka) {
            $options = $items[$slug]->options->values();
            $paisa = [];

            foreach ($items[$slug]->isQuoted() ? [] : (array) $taka as $i => $one) {
                if (isset($options[$i])) {
                    $paisa[(string) $options[$i]->getKey()] = $one * 100;
                }
            }

            $rows[(string) $items[$slug]->getKey()] = ['on' => true, 'visit_paisa' => null, 'note' => null, 'prices' => $paisa];
        }

        Offers::save($p, collect(array_values(array_intersect_key($items, $prices))), $rows);
    }

    /** @return list<array<string, mixed>> */
    public static function rows(): array
    {
        [$north, $south] = Upazilas::names('dhaka');
        $gazipur = Upazilas::names('gazipur')[0];
        $chattogram = Upazilas::names('chattogram')[0];
        $some = fn (string $district, array $upazilas) => array_map(fn ($u) => ['district' => $district, 'upazila' => $u], $upazilas);
        $whole = fn (string $district) => [['district' => $district, 'upazila' => null]];
        $noFriday = array_replace(array_fill(0, 7, self::DAILY), [5 => []]);

        return [
            ['mobile' => '+8801711000001', 'owner' => 'রহিম উদ্দিন', 'name' => 'রহিম এসি সার্ভিস', 'kind' => 'shop', 'years' => 9, 'about' => 'এসি আর ফ্রিজের দোকান, চারজন মিলে কাজ করি।', 'district' => 'dhaka', 'upazila' => $north, 'visit' => 300, 'at_once' => 2,
                'areas' => $whole('dhaka'), 'week' => $noFriday, 'let_in' => true, 'nid' => '9900000001', 'police' => true, 'prices' => ['ac-basic-service' => [800, 1000], 'ac-master-service' => [1800, 2200], 'ac-gas-charge' => [3500, 4200], 'ac-repair' => null, 'fridge-repair' => null],
                'rates' => [['labour', 'ক্যাপাসিটর বদলানো', 'প্রতিটা', 300], ['part', 'ক্যাপাসিটর (ভালো মানের)', 'প্রতিটা', 650], ['part', 'কপার পাইপ', 'ফুট', 220]]],
            ['mobile' => '+8801911000601', 'owner' => 'রাহাত হোসেন', 'name' => 'রাহাত ইলেকট্রিক ও এসি', 'kind' => 'solo', 'years' => 8, 'about' => 'একা কাজ করি, সময়মতো যাই।', 'district' => 'dhaka', 'upazila' => $south, 'visit' => 200, 'at_once' => 1,
                'areas' => $some('dhaka', [$north, $south]), 'week' => array_fill(0, 7, ['09-11', '11-13', '16-18']), 'let_in' => true, 'nid' => '9900000002', 'prices' => ['ac-basic-service' => [700, 900], 'ac-repair' => null, 'fan-light-fitting' => [250, 120], 'switch-socket' => [100, 250], 'wiring' => null, 'electrician-hourly' => [300]],
                'rates' => [['labour', 'নতুন লাইন টানা', 'ফুট', 12]]],
            ['mobile' => '+8801911000602', 'owner' => 'শিউলি আক্তার', 'name' => 'ঝকঝকে ক্লিনিং', 'kind' => 'shop', 'years' => 4, 'about' => 'বাসা, বাথরুম আর সোফা পরিষ্কার করি। নিজেদের যন্ত্র নিয়ে যাই।', 'district' => 'dhaka', 'upazila' => $north, 'visit' => 0, 'at_once' => 3,
                'areas' => [...$whole('dhaka'), ...$some('gazipur', [$gazipur])], 'week' => array_fill(0, 7, ['09-11', '11-13', '14-16']), 'let_in' => true, 'nid' => '9900000003', 'prices' => ['bathroom-cleaning' => [600, 1100], 'kitchen-cleaning' => [1200, 1800], 'home-cleaning' => [3500, 5000], 'sofa-carpet-cleaning' => [250, 25], 'water-tank-cleaning' => [900, 1400]],
                'rates' => []],
            ['mobile' => '+8801911000603', 'owner' => 'কামাল হোসেন', 'name' => 'কামাল প্লাম্বিং', 'kind' => 'solo', 'years' => 12, 'about' => 'কল, কমোড, পানির লাইন আর মোটরের কাজ।', 'district' => 'gazipur', 'upazila' => $gazipur, 'visit' => 250, 'at_once' => 1,
                'areas' => $whole('gazipur'), 'week' => $noFriday, 'let_in' => true, 'nid' => '9900000004', 'prices' => ['tap-basin' => [200, 600], 'toilet-fitting' => [1200, 400], 'water-line-repair' => null, 'water-pump' => null, 'fan-light-fitting' => [220, 100]],
                'rates' => [['labour', 'পাইপ বদলানো', 'ফুট', 40], ['part', 'পিতলের কল', 'প্রতিটা', 550]]],
            ['mobile' => '+8801911000604', 'owner' => 'নাসির উদ্দিন', 'name' => 'চট্টলা হোম সার্ভিস', 'kind' => 'shop', 'years' => 6, 'about' => 'এসি, টিভি, ফ্রিজ আর বাসা বদলের কাজ করি।', 'district' => 'chattogram', 'upazila' => $chattogram, 'visit' => 350, 'at_once' => 2,
                'areas' => $whole('chattogram'), 'week' => array_fill(0, 7, self::DAILY), 'let_in' => true, 'nid' => '9900000005', 'prices' => ['ac-basic-service' => [900, 1100], 'ac-jet-wash' => [1200, 1500], 'tv-wall-mount' => [500, 800], 'tv-repair' => null, 'fridge-repair' => null, 'house-shifting' => null],
                'rates' => [['labour', 'টিভির স্ট্যান্ড লাগানো', 'প্রতিটা', 300]]],
            ['mobile' => '+8801911000605', 'owner' => 'জাহিদ হাসান', 'name' => 'জাহিদ মোবাইল কেয়ার', 'kind' => 'solo', 'years' => 3, 'about' => 'মোবাইল আর ল্যাপটপ বাসায় গিয়ে ঠিক করি।', 'district' => 'dhaka', 'upazila' => $south, 'visit' => 150, 'at_once' => 1,
                'areas' => $some('dhaka', [$south]), 'week' => array_fill(0, 7, ['16-18', '18-20']), 'let_in' => false, 'nid' => '9900000006', 'prices' => ['mobile-screen' => null, 'mobile-battery' => null, 'laptop-service' => [800, 500]], 'rates' => []],
        ];
    }
}
