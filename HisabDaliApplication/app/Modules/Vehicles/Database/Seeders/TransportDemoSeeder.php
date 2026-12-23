<?php

namespace App\Modules\Vehicles\Database\Seeders;

use App\Models\Asset;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Drivers\Models\VehicleDuty;
use App\Modules\Drivers\Support\Drivers;
use App\Modules\Drivers\Support\Duties;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;

/**
 * Local demo for M37: "রহিম পরিবহন", a business of রহিম উদ্দিন with six
 * vehicles, six drivers, who drives what (day and night, a substitute) and
 * papers of which some end soon or are over. Everything is invented; the
 * NID and licence numbers belong to nobody. Runs after PortalDemoSeeder;
 * safe to run again: it stops when the business has vehicles. Added by hand
 * (batch 21).
 */
class TransportDemoSeeder extends Seeder
{
    public const BUSINESS = 'রহিম পরিবহন';

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'transport', 'district' => 'dhaka', 'upazila' => 'সাভার', 'address' => 'সাভার বাসস্ট্যান্ড']);

        if (Vehicles::query($business)->exists()) {
            CurrentBusiness::clear();

            return;
        }

        self::open($business);

        try {
            $by = (string) $owner->getKey();
            $vehicles = $this->vehicles($business);
            $drivers = $this->drivers($business, $by);
            $this->duties($business, $vehicles, $drivers, $by);
            $this->papers($business, $vehicles);
            // M38: targets and a week of deposits.
            \App\Modules\DailyDeposits\Database\Seeders\DailyDepositDemoSeeder::fill($business);
            // Batch 24 (M39.04): three trips of the pickup.
            \App\Modules\Trips\Database\Seeders\TripDemoSeeder::fill($business);
            // Batch 24 (M37.06): an accident and a fine.
            \App\Modules\VehicleIncidents\Database\Seeders\VehicleIncidentDemoSeeder::fill($business);
            // Batch 24 (M37.05): two repairs.
            \App\Modules\VehicleCosts\Database\Seeders\VehicleCostDemoSeeder::fill($business);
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

    /** Open it as its owner, with M37 and M38 on. The caller closes it again (Auth::forgetUser, CurrentBusiness::clear). */
    public static function open(Business $business): void
    {
        foreach (['M37', 'M38'] as $module) {
            BusinessModule::query()->updateOrCreate(['business_id' => $business->getKey(), 'module' => $module], ['enabled' => true]);
        }

        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $business->owner_id)->first());
        Auth::setUser(User::query()->findOrFail($business->owner_id));
    }

    /** @return list<Asset> */
    private function vehicles(Business $business): array
    {
        return array_map(fn (array $row) => Vehicles::save($business, null, [
            'vehicle_kind' => $row[0], 'reg_no' => $row[1], 'name' => $row[2], 'ownership' => 'own', 'brand' => $row[3], 'made_year' => $row[4], 'colour' => $row[5], 'fuel' => $row[6], 'stand' => $row[7], 'purchase_date' => $row[4].'-07-01',
        ]), [
            ['cng', 'ঢাকা থ ১১-২৩৪৫', 'সিএনজি ঢাকা থ ১১-২৩৪৫', 'Bajaj', 2021, 'সবুজ', 'cng', 'সাভার বাসস্ট্যান্ড'],
            ['cng', 'ঢাকা থ ১১-২৩৪৬', 'সিএনজি ঢাকা থ ১১-২৩৪৬', 'Bajaj', 2022, 'সবুজ', 'cng', 'সাভার বাসস্ট্যান্ড'],
            ['cng', 'ঢাকা থ ১২-০৭৮৯', 'সিএনজি ঢাকা থ ১২-০৭৮৯', 'TVS', 2023, 'সবুজ', 'cng', 'হেমায়েতপুর'],
            ['easybike', null, 'লাল ইজিবাইক ১', 'দেশি', 2024, 'লাল', 'battery', 'হেমায়েতপুর'],
            ['easybike', null, 'নীল ইজিবাইক ২', 'দেশি', 2024, 'নীল', 'battery', 'হেমায়েতপুর'],
            ['pickup', 'ঢাকা মেট্রো-ন ১৯-৪৫৬৭', 'মাল টানার পিকআপ', 'Tata', 2020, 'সাদা', 'diesel', 'আমিনবাজার'],
        ]);
    }

    /** @return list<Driver> */
    private function drivers(Business $business, string $by): array
    {
        $joined = CarbonImmutable::now('Asia/Dhaka')->subMonths(8)->startOfMonth()->toDateString();
        $ends = fn (int $days) => CarbonImmutable::now('Asia/Dhaka')->addDays($days)->toDateString();
        $licence = fn (int $n, int $days, string $class = 'three_wheeler') => ['licence' => 'DEMO0000'.$n.'L', 'licence_class' => $class, 'licence_pro' => true, 'licence_ends_on' => $ends($days)];

        return array_map(fn (array $row) => Drivers::create($business, $row[2] + ['name' => $row[0], 'mobile' => $row[1], 'joined_on' => $joined, 'agreed' => true], [], $by), [
            ['জসিম উদ্দিন', '+8801911000511', $licence(1, 900) + ['nid' => '0000000001', 'father_name' => 'মোসলেম উদ্দিন', 'emergency_name' => 'রহিমা বেগম', 'emergency_relation' => 'স্ত্রী', 'emergency_mobile' => '+8801911000521',
                'guarantors' => [['name' => 'কাশেম আলী', 'mobile' => '+8801911000531', 'relation' => 'চাচা', 'nid' => '0000000011']]]],
            ['মনির হোসেন', '+8801911000512', $licence(2, 20)],
            ['সেলিম রেজা', '+8801911000513', $licence(3, -12)],
            ['নুরুল ইসলাম', '+8801911000514', []],
            ['আলমগীর হোসেন', '+8801911000515', []],
            ['বাদল মিয়া', '+8801911000516', $licence(6, 400, 'light')],
        ]);
    }

    /** @param list<Asset> $vehicles @param list<Driver> $drivers */
    private function duties(Business $business, array $vehicles, array $drivers, string $by): void
    {
        $from = CarbonImmutable::now('Asia/Dhaka')->subMonths(2)->startOfMonth()->toDateString();
        $give = fn (int $v, int $d, string $shift, ?array $days = null): VehicleDuty => Duties::give($business, ['asset_id' => (string) $vehicles[$v]->getKey(), 'driver_id' => (string) $drivers[$d]->getKey(), 'shift' => $shift, 'weekdays' => $days, 'from_on' => $from], $by);
        $first = $give(0, 0, 'day');
        $give(0, 1, 'night');
        $give(1, 2, 'full');
        $give(3, 3, 'full');
        // Not on Friday.
        $give(4, 4, 'full', [0, 1, 2, 3, 4, 6]);
        $give(5, 5, 'day');

        // The driver of the second easy bike is free on Friday, so he stands in then.
        $friday = CarbonImmutable::now('Asia/Dhaka')->startOfDay()->next(CarbonImmutable::FRIDAY)->toDateString();
        Duties::substitute($first, (string) $drivers[4]->getKey(), $friday, $friday, 'নমুনা তথ্য', $by);
    }

    /** @param list<Asset> $vehicles */
    private function papers(Business $business, array $vehicles): void
    {
        $day = fn (int $days) => CarbonImmutable::now('Asia/Dhaka')->addDays($days)->toDateString();

        foreach ([
            [0, ['vehicle_registration' => null, 'fitness' => 210, 'tax_token' => 190, 'route_permit' => 500]],
            [1, ['vehicle_registration' => null, 'fitness' => -8, 'tax_token' => 18, 'route_permit' => 300]],
            [2, ['vehicle_registration' => null, 'fitness' => 25]],
            [5, ['vehicle_registration' => null, 'fitness' => 120, 'tax_token' => 5, 'route_permit' => 60, 'insurance' => 80]],
        ] as [$v, $papers]) {
            foreach ($papers as $kind => $ends) {
                DocumentStore::store(self::sheet($vehicles[$v]->code.' '.$kind), $vehicles[$v], ['kind' => $kind, 'expires_on' => $ends === null ? null : $day($ends), 'notes' => 'নমুনা তথ্য'], $business);
            }
        }
    }

    /** A white sheet with a word on it. */
    private static function sheet(string $word): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'demo');
        $picture = imagecreatetruecolor(600, 400);
        imagefill($picture, 0, 0, imagecolorallocate($picture, 255, 255, 255));
        imagestring($picture, 5, 40, 180, 'DEMO '.$word, imagecolorallocate($picture, 60, 60, 60));
        imagepng($picture, $path);

        return new UploadedFile($path, 'demo.png', 'image/png', null, true);
    }
}
