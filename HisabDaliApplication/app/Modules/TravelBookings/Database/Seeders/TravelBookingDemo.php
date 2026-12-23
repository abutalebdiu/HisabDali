<?php

namespace App\Modules\TravelBookings\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Modules\Parties\Models\Party;
use App\Modules\TravelBookings\Models\TravelBooking;
use App\Modules\TravelBookings\Support\Bookings;
use App\Modules\TravelBookings\Support\Payments;
use App\Modules\Travellers\Models\Traveller;
use App\Modules\TravelPackages\Models\TravelGroup;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Local demo for M44.03, called by TravelDemoSeeder: a family with
 * instalments, a booking paid in full, and one that was cancelled with money
 * still to give back. People and sums are invented. Safe to run again.
 * Added by hand (batch 27).
 */
final class TravelBookingDemo
{
    public static function fill(Business $business): void
    {
        $id = (string) $business->getKey();
        $of = fn (string $model) => $model::query()->withoutGlobalScope('business')->where('business_id', $id);
        $umrah = $of(TravelGroup::class)->where('state', TravelGroup::ACTIVE)->whereHas('package', fn ($q) => $q->withoutGlobalScope('business')->where('kind', 'umrah'))->with('prices')->orderBy('departs_on')->first();
        $family = $of(Party::class)->whereIn('id', $of(Traveller::class)->select('party_id'))->orderBy('created_at')->first();
        $cash = $of(Account::class)->where('code', '1010')->value('id');

        if ($umrah === null || $family === null || $cash === null || $of(TravelBooking::class)->exists()) {
            return;
        }

        $by = (string) $business->owner_id;
        $today = CarbonImmutable::now('Asia/Dhaka');
        $price = fn (string $for) => (string) $umrah->prices->where('active', true)->firstWhere('for_whom', $for)->getKey();
        $make = fn (array $data) => Bookings::make($business, $data + ['group_id' => (string) $umrah->getKey(), 'key' => (string) Str::uuid(), 'note' => 'নমুনা'], $by);
        $pay = fn (TravelBooking $b, int $taka) => Payments::receive($b, $taka * 100, (string) $cash, $today->toDateString(), (string) Str::uuid(), $by);

        $first = $make(['party_id' => (string) $family->getKey(), 'counts' => [$price('adult') => 2, $price('child') => 1], 'plan' => ['kind' => 'months', 'first_paisa' => 11000000, 'times' => 2, 'from_on' => $today->addDays(5)->toDateString()]]);
        $travellers = $of(Traveller::class)->where('party_id', $family->getKey())->orderBy('created_at')->get()->values();
        Bookings::name($first, $first->lines()->get()->values()->mapWithKeys(fn ($line, int $i) => [(string) $line->getKey() => ['traveller_id' => $travellers->get($i)?->getKey()]])->all(), $by);
        $pay($first, 110000);

        $second = $make(['name' => 'নমুনা গ্রাহক সেলিনা', 'mobile' => '+8801911000722', 'same_person' => true, 'counts' => [$price('adult') => 1], 'plan' => ['kind' => 'once', 'from_on' => $today->toDateString()]]);
        $pay($second, 145000);

        $third = $make(['name' => 'নমুনা গ্রাহক মতিন', 'mobile' => '+8801911000723', 'same_person' => true, 'counts' => [$price('adult') => 1], 'plan' => ['kind' => 'months', 'first_paisa' => 2000000, 'times' => 3]]);
        $pay($third, 20000);
        Bookings::cancel($third, 'নমুনা: পারিবারিক কারণে যাবেন না', $by);
    }
}
