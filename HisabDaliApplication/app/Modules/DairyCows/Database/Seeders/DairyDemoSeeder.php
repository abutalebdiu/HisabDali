<?php

namespace App\Modules\DairyCows\Database\Seeders;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\DairyMilk\Support\Milkings;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Local demo for M58: "নমুনা ডেইরি খামার" of রহিম উদ্দিন with four cows (two
 * in milk, one dry, one heifer), two calves and twenty days of milk. All of
 * it is invented and marked নমুনা. Safe to run again. Added by hand (batch 35).
 */
class DairyDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা ডেইরি খামার';

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'dairy', 'district' => 'pabna', 'upazila' => 'ঈশ্বরদী', 'address' => 'নমুনা গ্রাম']);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            $by = (string) $owner->getKey();
            \App\Modules\Livestock\Models\LivestockUnit::query()->exists() || $this->fill($business, $by);

            // Vaccine plans, breeding dates, feed and treatment, daily customers for milk (batch 36, after the treatment) of the other parts.
            foreach (['App\\Modules\\CarePlans\\Database\\Seeders\\CarePlansDemo' => 'dairy', 'App\\Modules\\DairyBreeding\\Database\\Seeders\\DairyBreedingDemo' => 'fill', 'App\\Modules\\DairyCosts\\Database\\Seeders\\DairyCostsDemo' => 'fill', 'App\\Modules\\MilkBills\\Database\\Seeders\\MilkDemo' => 'fill'] as $more => $do) {
                class_exists($more) && method_exists($more, $do) && $more::$do($business, $by);
            }
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    /** The demo farm, or null before this seeder ran. */
    public static function business(): ?Business
    {
        return Business::query()->where('name', self::BUSINESS)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', '+8801711000001')->select('id'))->first();
    }

    private function fill(Business $business, string $by): void
    {
        $today = CarbonImmutable::parse(LivestockSettings::today());
        $ago = fn (int $days) => $today->subDays($days)->toDateString();
        $add = fn (string $name, string $tag, array $data) => Cows::add($business, $data + ['form_key' => (string) Str::uuid(), 'name' => $name, 'tag' => $tag, 'sex' => 'female', 'got' => 'had', 'got_on' => $ago(400), 'born_about' => true, 'notes' => 'নমুনা তথ্য'], null, $by);

        $lali = $add('নমুনা লালী', 'N-01', ['breed' => 'শংকর ফ্রিজিয়ান', 'colour' => 'লাল', 'born_on' => $ago(1900), 'stage' => 'milking', 'in_milk_since' => $ago(75), 'calvings_before' => 1]);
        $kali = $add('নমুনা কালী', 'N-02', ['breed' => 'শংকর ফ্রিজিয়ান', 'colour' => 'কালো-সাদা', 'born_on' => $ago(1500), 'stage' => 'milking', 'in_milk_since' => $ago(140), 'calvings_before' => 0]);
        $add('নমুনা ধলী', 'N-03', ['breed' => 'শাহিওয়াল', 'colour' => 'সাদা', 'born_on' => $ago(2200), 'stage' => 'dry', 'dry_since' => $ago(20), 'calvings_before' => 3]);
        $add('নমুনা রানী', 'N-04', ['breed' => 'দেশি', 'born_on' => $ago(620), 'stage' => 'heifer']);
        Cows::calf($lali, ['form_key' => (string) Str::uuid(), 'name' => 'নমুনা টুনটুনি', 'sex' => 'female', 'born_on' => $ago(75), 'birth_kg' => 27, 'father' => 'নমুনা বীজ'], $by);
        Cows::calf($kali, ['form_key' => (string) Str::uuid(), 'name' => 'নমুনা রাজা', 'sex' => 'male', 'born_on' => $ago(140), 'birth_kg' => 30], $by);

        for ($i = 20; $i >= 1; $i--) {
            foreach (['morning' => [6.5, 4.5], 'evening' => [4.0, 3.0]] as $time => [$a, $b]) {
                // A little up and down, the same at each run.
                $move = ((($i * 7) % 5) - 2) / 4;
                Milkings::write($business, $ago($i), $time, [(string) $lali->getKey() => $a + $move, (string) $kali->getKey() => $b + $move / 2], [], $time === 'evening' ? ['calf' => 2, 'home' => 1] : [], [], $by);
            }
        }
    }
}
