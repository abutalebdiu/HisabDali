<?php

namespace App\Modules\ServiceBookings\Database\Seeders;

use App\Models\User;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Support\Catalog;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Support\Availability;
use App\Support\Access\CurrentBusiness;
use App\Support\Site\Upazilas;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Local demo for M81.04: one booking in each state from an invented buyer
 * (+8801911000701, password hisab1234) at "রহিম এসি সার্ভিস". Runs after
 * ServiceProviderDemoSeeder and goes the way the pages go; safe to run again.
 * Added by hand (batch 22).
 */
class ServiceBookingDemoSeeder extends Seeder
{
    public function run(): void
    {
        $item = Catalog::find('ac-basic-service');
        $provider = Provider::query()->bookable()->whereHas('offers', fn ($q) => $q->where('is_on', true)->where('service_item_id', $item?->getKey()))->where('district', 'dhaka')->with('business.owner')->orderBy('number')->first();

        if (! app()->environment('local', 'testing') || $item === null || $provider === null) {
            return;
        }

        $buyer = User::query()->firstOrCreate(['mobile' => '+8801911000701'], ['name' => 'নাদিয়া ইসলাম', 'password' => 'hisab1234', 'district' => 'dhaka', 'upazila' => Upazilas::names('dhaka')[0]]);
        $buyer->forceFill(['mobile_verified_at' => $buyer->mobile_verified_at ?? now()])->save();

        if (ServiceBooking::query()->where('user_id', $buyer->getKey())->exists()) {
            return;
        }

        CurrentBusiness::clear();
        $owner = $provider->business->owner;
        $id = (string) $provider->business_id;
        $book = fn (int $n, string $problem) => $this->book($buyer, $item, $provider, $n, $problem);

        // Some days ago: one that nobody confirmed and whose time has passed, one that was confirmed.
        $now = Carbon::now();
        Carbon::setTestNow($now->copy()->subDays(6)->setTimezone('Asia/Dhaka')->setTime(10, 0)->utc());
        try {
            $done = $book(1, 'দুইটা এসি, অনেকদিন সার্ভিস হয়নি');
            $done === null || Bookings::confirm($id, $done->number, $owner);
            $lapsed = $book(1, 'এসি থেকে শব্দ হয়');
        } finally {
            Carbon::setTestNow();
        }
        $lapsed === null || Bookings::settle((string) $lapsed->getKey());

        if (($confirmed = $book(1, 'ঠান্ডা কম হয়')) !== null) {
            Bookings::confirm($id, $confirmed->number, $owner);
        }
        if (($pick = $book(2, 'পানি পড়ে')) !== null) {
            Bookings::decline($id, $pick->number, $owner, 'busy');
        }
        if (($cancelled = $book(3, 'রিমোট কাজ করে না')) !== null) {
            Bookings::cancel($buyer, $cancelled->number, 'solved');
        }
        $book(2, 'দেয়ালের এসি, ৪ তলায়');
    }

    /** At the first free time from so many days on; null when there is none. */
    private function book(User $buyer, ServiceItem $item, Provider $provider, int $days, string $problem): ?ServiceBooking
    {
        for ($i = $days; $i < $days + 5; $i++) {
            $day = Carbon::now('Asia/Dhaka')->addDays($i)->toDateString();

            if (($slot = Availability::free($provider, $day)[0] ?? null) !== null) {
                return Bookings::place($buyer, $item, [
                    'option' => (string) $item->options->first()?->getKey(), 'quantity' => 1, 'district' => 'dhaka', 'upazila' => Upazilas::names('dhaka')[0], 'address' => 'বাড়ি ২৪, রোড ৭, ৪ তলা', 'day' => $day, 'slot' => $slot,
                    'provider' => $provider->slug, 'seen' => null, 'problem' => $problem, 'name' => 'নাদিয়া ইসলাম', 'mobile' => '01911000701', 'payment' => 'cash', 'form_key' => (string) Str::uuid(),
                ]);
            }
        }

        return null;
    }
}
