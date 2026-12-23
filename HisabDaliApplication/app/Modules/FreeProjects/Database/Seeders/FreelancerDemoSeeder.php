<?php

namespace App\Modules\FreeProjects\Database\Seeders;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\FreeInvoices\Database\Seeders\FreeInvoiceDemo;
use App\Modules\FreeMoney\Database\Seeders\FreeMoneyDemo;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Support\Milestones;
use App\Modules\FreeProjects\Support\Projects;
use App\Modules\FreeRenewals\Database\Seeders\FreeRenewalDemo;
use App\Modules\FreeTeam\Database\Seeders\FreeTeamDemo;
use App\Modules\FreeTime\Support\Time;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Operations\Support\StatusFlow;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * Local demo for M47: "নকশা আইটি", an IT agency of রহিম উদ্দিন with two
 * clients and three projects. Names, addresses and sums are invented and
 * marked নমুনা. Safe to run again. The other parts of M47 add their rows in
 * run() with a fill($business) of their own. Added by hand (batch 29).
 */
class FreelancerDemoSeeder extends Seeder
{
    public const BUSINESS = 'নকশা আইটি';

    public const SHOP = 'নমুনা: Online shop';

    public const SUPPORT = 'নমুনা: Monthly support';

    public const SCHOOL = 'নমুনা: স্কুলের ওয়েবসাইট';

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        // Migrations before this in the same run may have read the steps while there were none.
        StatusFlow::flush();
        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'freelancer', 'district' => 'dhaka', 'upazila' => 'সাভার', 'address' => 'সাভার বাজার রোড']);
        self::open($business);

        try {
            BusinessBooks::setUp($business);

            if (! FreeProject::query()->exists()) {
                $this->projects($business, (string) $owner->getKey());
            }

            // Batch 29: the other parts of M47, each safe to run again: W wallets, then I invoices and money, then T team and renewals.
            FreeMoneyDemo::fill($business->fresh());
            FreeInvoiceDemo::fill($business->fresh());
            FreeTeamDemo::fill($business->fresh());
            FreeRenewalDemo::fill($business->fresh());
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

    /** One of the three projects (SHOP, SUPPORT, SCHOOL), or null. */
    public static function project(Business $business, string $name): ?FreeProject
    {
        return FreeProject::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('name', $name)->with(['operation', 'party'])->first();
    }

    /** Open it as its owner. The caller closes it again (Auth::forgetUser, CurrentBusiness::clear). */
    public static function open(Business $business): void
    {
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $business->owner_id)->first());
        Auth::setUser(User::query()->findOrFail($business->owner_id));
    }

    private function projects(Business $business, string $by): void
    {
        $today = CarbonImmutable::now('Asia/Dhaka');
        $day = fn (int $days) => $today->addDays($days)->toDateString();
        $abroad = ['same_person' => true, 'client_name' => 'Sample Pixel LLC (নমুনা)', 'country' => 'United States', 'email' => 'accounts@sample-pixel.example', 'phone' => '+1 555 0100', 'bill_address' => '1 Sample Street, Austin'];

        $shop = Projects::create($business, $abroad + ['name' => self::SHOP, 'kind' => 'fixed', 'currency' => 'USD', 'price_minor' => 1200_00, 'source' => 'upwork', 'starts_on' => $day(-35), 'ends_on' => $day(20), 'started' => true, 'notes' => 'নমুনা তথ্য'], $by);
        $design = Milestones::add($shop, ['name' => 'Design', 'due_on' => $day(-15), 'price_minor' => 400_00], $by);
        Milestones::done($design, true, $day(-16), $by);
        Milestones::add($shop, ['name' => 'Build', 'due_on' => $day(5), 'price_minor' => 600_00], $by);
        Milestones::add($shop, ['name' => 'Launch', 'due_on' => $day(20), 'price_minor' => 200_00], $by);

        $support = Projects::create($business, ['name' => self::SUPPORT, 'party_id' => (string) $shop->party_id, 'kind' => 'hourly', 'currency' => 'USD', 'hour_minor' => 18_00, 'cap_minutes' => 2400, 'source' => 'direct', 'starts_on' => $day(-20), 'started' => true, 'notes' => 'নমুনা তথ্য'], $by);
        $school = Projects::create($business, ['name' => self::SCHOOL, 'client_name' => 'নমুনা: শাপলা কিন্ডারগার্টেন', 'client_mobile' => '+8801911000751', 'same_person' => true, 'kind' => 'fixed', 'currency' => 'BDT', 'price_minor' => 30000_00, 'source' => 'direct', 'starts_on' => $day(-10), 'ends_on' => $day(-1), 'started' => true, 'notes' => 'নমুনা তথ্য'], $by);

        $me = (string) CurrentBusiness::membership()?->getKey();

        foreach ([[$shop, -18, 240, 'Home page'], [$shop, -4, 300, 'Cart'], [$support, -6, 95, 'Bug fixes'], [$support, -2, 150, 'Speed'], [$school, -3, 180, 'ভর্তি ফর্ম']] as [$project, $ago, $minutes, $words]) {
            Time::add($project, ['membership_id' => $me, 'on_day' => $day($ago), 'minutes' => $minutes, 'words' => 'নমুনা: '.$words, 'billable' => $project !== $school], $by);
        }
    }
}
