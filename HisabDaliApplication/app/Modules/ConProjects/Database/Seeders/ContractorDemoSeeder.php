<?php

namespace App\Modules\ConProjects\Database\Seeders;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\ConBills\Database\Seeders\ConBillDemo;
use App\Modules\ConLabour\Database\Seeders\ConLabourDemo;
use App\Modules\ConMaterials\Database\Seeders\ConMaterialDemo;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Progress;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Operations\Support\StatusFlow;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * Local demo for M45: "ভরসা কনস্ট্রাকশন", a contractor of রহিম উদ্দিন with
 * two projects. Names, places and sums are invented and marked নমুনা. Safe
 * to run again. The other parts of M45 add their rows in run() with a
 * fill($business) of their own. Added by hand (batch 28).
 */
class ContractorDemoSeeder extends Seeder
{
    public const BUSINESS = 'ভরসা কনস্ট্রাকশন';

    public const SCHOOL = 'নমুনা: প্রাথমিক বিদ্যালয় ভবন';

    public const HOUSE = 'নমুনা: রহমান ভিলা';

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        // Migrations before this in the same run may have read the steps while there were none.
        StatusFlow::flush();
        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'construction', 'district' => 'dhaka', 'upazila' => 'সাভার', 'address' => 'সাভার বাজার রোড']);
        self::open($business);

        try {
            BusinessBooks::setUp($business);

            if (! ConProject::query()->exists()) {
                $this->projects($business, (string) $owner->getKey());
            }

            // Batch 28: the other parts of M45 add their fill($business->fresh()) below, each safe to run again:
            // C2 materials and costs, C3 wages, C4 bills.
            ConMaterialDemo::fill($business->fresh());
            ConLabourDemo::fill($business->fresh());
            ConBillDemo::fill($business->fresh());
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

    /** One of the two projects (SCHOOL, HOUSE), or null. */
    public static function project(Business $business, string $name): ?ConProject
    {
        return ConProject::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('name', $name)->with(['operation', 'party'])->first();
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
        $school = Projects::create($business, [
            'name' => self::SCHOOL, 'client_name' => 'নমুনা উপজেলা প্রকৌশল অফিস', 'site_address' => 'নমুনা গ্রাম', 'district' => 'dhaka', 'upazila' => 'সাভার', 'base_paisa' => 4800000_00, 'starts_on' => $day(-50), 'ends_on' => $day(130), 'is_government' => true,
            'tender_no' => 'নমুনা-০১', 'work_order_no' => 'নমুনা-০২', 'retention_bp' => 500, 'defects_months' => 12, 'started' => true, 'budget_materials_paisa' => 2300000_00, 'budget_wages_paisa' => 1100000_00, 'budget_hire_paisa' => 250000_00, 'budget_other_paisa' => 100000_00,
        ], $by);
        Projects::addChange($school, ['on_day' => $day(-10), 'what' => 'নমুনা: সীমানা দেয়াল', 'amount_paisa' => 150000_00, 'paper_no' => 'নমুনা-০৩'], $by);
        Progress::record($school, ['on_day' => $day(-30), 'percent' => 10, 'note' => 'মাটি কাটা শেষ'], $by);
        Progress::record($school, ['on_day' => $day(-3), 'percent' => 25, 'note' => 'ভিত্তি ঢালাই শেষ'], $by);

        $house = Projects::create($business, ['name' => self::HOUSE, 'client_name' => 'আজিজুর রহমান (নমুনা)', 'client_mobile' => '+8801911000731', 'site_address' => 'নমুনা রোড, বাড়ি ৭', 'district' => 'dhaka', 'upazila' => 'সাভার', 'base_paisa' => 900000_00, 'starts_on' => $day(-20), 'ends_on' => $day(40), 'started' => true], $by);
        Progress::record($house, ['on_day' => $day(-2), 'percent' => 30], $by);
    }
}
