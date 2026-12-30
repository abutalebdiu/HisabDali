<?php

namespace App\Modules\ServiceWarranty\Database\Seeders;

use App\Models\User;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceProviders\Support\Availability;
use App\Modules\ServiceWarranty\Models\GoodsList;
use App\Modules\ServiceWarranty\Models\WarrantyClaim;
use App\Modules\ServiceWarranty\Support\Claims;
use App\Modules\ServiceWarranty\Support\Goods;
use App\Support\Access\CurrentBusiness;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Local demo for M81.13, on the bookings of ServiceBookingDemoSeeder: a paid job whose buyer asked to come again and got a free visit, and a list of goods the buyer has agreed to. Safe to run again. Added by hand (batch 24). */
class ServiceWarrantyDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        CurrentBusiness::clear();
        $buyer = User::query()->where('mobile', '+8801911000702')->first();
        $jobs = $buyer === null ? collect() : ServiceBooking::query()->where('user_id', $buyer->getKey())->whereNull('parent_id')->where('state', ServiceBooking::DONE)->orderBy('done_at')->with('provider.business.owner')->get();
        // The oldest job may have run out of its warranty an hour ago: the first one that still has it.
        $done = WarrantyClaim::query()->whereIn('service_booking_id', $jobs->modelKeys())->exists() ? null : $jobs->first(fn (ServiceBooking $b) => Claims::whyNot($b) === null);

        if ($done?->provider?->business !== null && ($free = Availability::next($done->provider)) !== null) {
            $claim = Claims::ask($buyer, $done->number, 'দুই দিন ভালো ছিল, এখন আবার ঠান্ডা হয় না।', [], (string) Str::uuid());
            Claims::accept((string) $done->business_id, (string) $claim->getKey(), $done->provider->business->owner, $free['day'], $free['slot']);
        }

        $other = User::query()->where('mobile', '+8801911000701')->first();
        $ahead = $other === null ? null : ServiceBooking::query()->where('user_id', $other->getKey())->where('state', ServiceBooking::CONFIRMED)->orderByDesc('starts_at')->first();

        if ($ahead !== null && GoodsList::query()->where('service_booking_id', $ahead->getKey())->doesntExist()) {
            $list = Goods::add($other, $ahead->number, [['name' => 'এসি, ১.৫ টন', 'quantity' => 1, 'state' => 'used', 'value_paisa' => 4500000], ['name' => 'রিমোট', 'quantity' => 1], ['name' => 'স্ট্যাবিলাইজার', 'quantity' => 1, 'state' => 'marked', 'note' => 'সামনে আঁচড়']]);
            Goods::agree($other, $ahead->number, $list->version);
        }
    }
}
