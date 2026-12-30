<?php

namespace App\Modules\ServiceOffices\Database\Seeders;

use App\Models\User;
use App\Modules\ServiceOffices\Models\ServiceOffice;
use App\Modules\ServiceOffices\Support\OfficePeople;
use App\Modules\ServiceOffices\Support\Offices;
use App\Support\Site\Upazilas;
use Illuminate\Database\Seeder;

/** Local demo for M81.16: "নমুনা অফিস" of the invented buyer +8801911000701 with two places, and +8801911000702, who may only ask. Runs after ServiceBookingDemoSeeder, goes the way the pages go, safe to run again. Added by hand (batch 48). */
class ServiceOfficeDemoSeeder extends Seeder
{
    public function run(): void
    {
        [$boss, $clerk] = array_map(fn (string $m) => User::query()->where('mobile', $m)->first(), ['+8801911000701', '+8801911000702']);

        if (! app()->environment('local', 'testing') || $boss === null || $clerk === null || ServiceOffice::query()->where('created_by', $boss->getKey())->exists()) {
            return;
        }

        $office = Offices::create($boss, ['name' => 'নমুনা অফিস (নমুনা)', 'kind' => 'office', 'registration_no' => null, 'bin' => null, 'approval_above_paisa' => null]);

        foreach (['প্রধান অফিস' => 0, 'দ্বিতীয় শাখা' => 1] as $label => $i) {
            Offices::savePlace($boss, $office, ['label' => $label, 'district' => 'dhaka', 'upazila' => Upazilas::names('dhaka')[$i], 'address_line' => 'নমুনা বাড়ি '.($i + 1).', নমুনা রোড', 'contact_user_id' => null]);
        }

        OfficePeople::answer($clerk, (string) OfficePeople::invite($boss, $office, $clerk->mobile, ['ask'])->getKey(), true);
    }
}
