<?php

namespace App\Modules\SalonCommission\Database\Seeders;

use App\Models\Business;
use App\Modules\SalonCommission\Models\CommissionRule;
use App\Modules\SalonCommission\Support\Rules;
use App\Modules\SalonServices\Support\Staff;
use Illuminate\Support\Carbon;

/** Local demo for M42.04, called by SalonDemoSeeder: a percent for all, more for make-up, and one agreed with a person. The figures are invented. Does nothing when there are rules. Added by hand (batch 26). */
final class SalonCommissionDemo
{
    public static function fill(Business $business): void
    {
        if (CommissionRule::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $by = (string) $business->owner_id;
        $from = Carbon::now('Asia/Dhaka')->startOfMonth()->toDateString();
        Rules::add($business, ['scope' => 'all', 'way' => 'percent', 'value' => 1000, 'starts_on' => $from], $by);
        Rules::add($business, ['scope' => 'kind', 'kind' => 'makeup', 'way' => 'percent', 'value' => 1500, 'starts_on' => $from], $by);

        if (($one = Staff::active($business)->last()) !== null) {
            Rules::add($business, ['scope' => 'kind', 'kind' => 'face', 'staff_id' => (string) $one->getKey(), 'way' => 'fixed', 'value' => 15000, 'starts_on' => $from], $by);
        }
    }
}
