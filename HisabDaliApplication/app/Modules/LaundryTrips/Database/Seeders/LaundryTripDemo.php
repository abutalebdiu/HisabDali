<?php

namespace App\Modules\LaundryTrips\Database\Seeders;

use App\Models\Business;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryPrices\Support\LaundryWords;
use App\Modules\LaundryTrips\Models\LaundryArea;
use App\Modules\LaundryTrips\Models\LaundryTrip;
use App\Modules\LaundryTrips\Support\Trips;
use App\Modules\LaundryWork\Models\LaundryMove;
use App\Modules\LaundryWork\Support\Work;
use App\Modules\Parties\Models\Party;
use Illuminate\Support\Str;

/** Local demo for M43.03 and M43.04, called by LaundryDemoSeeder after the orders: two orders in the work, a man who fetches and brings, two trips of today. People and places are invented. Does nothing when there are steps or trips. Added by hand (batch 27). */
final class LaundryTripDemo
{
    public static function fill(Business $business): void
    {
        $by = (string) $business->owner_id;
        $orders = LaundryOrder::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->orderBy('serial')->limit(2)->get();

        if ($orders->count() < 2 || LaundryMove::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists() || LaundryTrip::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        Work::press($orders[0], 'wash', $by);
        Work::ready($orders[1], $by);

        $man = new Party(['name' => 'জামাল মিয়া', 'mobile' => '+8801911000634']);
        $man->forceFill(['business_id' => $business->getKey()])->save();
        $man->roles()->create(['role_key' => 'worker']);
        $area = new LaundryArea(['name' => 'বাজার পাড়া (নমুনা)', 'fee' => 40, 'free_from' => 1000, 'sort' => 1]);
        $area->forceFill(['business_id' => $business->getKey()])->save();
        $trip = ['area_id' => (string) $area->getKey(), 'day' => LaundryWords::today(), 'who' => 'p:'.$man->getKey(), 'note' => 'নমুনা তথ্য'];
        Trips::ask($business, $trip + ['kind' => LaundryTrip::BRING, 'order_id' => (string) $orders[1]->getKey(), 'address' => 'বাসা ১২, রোড ৩, বাজার পাড়া', 'from_time' => '17:00', 'to_time' => '19:00', 'key' => (string) Str::uuid()], $by);
        Trips::ask($business, $trip + ['kind' => LaundryTrip::FETCH, 'name' => 'হালিমা খাতুন', 'mobile' => '+8801911000635', 'address' => 'বাসা ৭, রোড ১, বাজার পাড়া', 'key' => (string) Str::uuid()], $by);
    }
}
