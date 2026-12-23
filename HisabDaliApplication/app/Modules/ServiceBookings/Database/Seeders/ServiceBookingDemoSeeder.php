<?php

namespace App\Modules\ServiceBookings\Database\Seeders;

use App\Models\User;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\ServiceBills\Support\Bills;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Support\Catalog;
use App\Modules\ServiceChanges\Support\Moves;
use App\Modules\ServiceJobs\Models\JobCode;
use App\Modules\ServiceJobs\Support\JobCodes;
use App\Modules\ServiceJobs\Support\Jobs;
use App\Modules\ServiceJobs\Support\Quotes;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Support\Availability;
use App\Modules\ServiceRatings\Models\ServiceRating;
use App\Modules\ServiceRatings\Support\RatingDesk;
use App\Modules\ServiceRatings\Support\Ratings;
use App\Support\Access\CurrentBusiness;
use App\Support\Site\Upazilas;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Local demo for M81.04: one booking in each state from an invented buyer
 * (+8801911000701, password hisab1234) at "রহিম এসি সার্ভিস". Runs after
 * ServiceProviderDemoSeeder and goes the way the pages go; safe to run again.
 * Batch 23: a second buyer (+8801911000702, the same password) whose jobs went
 * on: on the way, begun with a quote that waits, done with bills, one with a
 * complaint, and one whose time shall change. Batch 24: stars of both for the
 * paid one. Added by hand (batch 22).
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

        $this->jobs($item, $provider);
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

    /** What came after the yes (M81.06 to M81.09, M81.15), with the clock set back to the hour of each step. */
    private function jobs(ServiceItem $item, Provider $provider): void
    {
        $buyer = User::query()->firstOrCreate(['mobile' => '+8801911000702'], ['name' => 'কামরুল হাসান', 'password' => 'hisab1234', 'district' => 'dhaka', 'upazila' => Upazilas::names('dhaka')[0]]);
        $buyer->forceFill(['mobile_verified_at' => $buyer->mobile_verified_at ?? now()])->save();

        if (ServiceBooking::query()->where('user_id', $buyer->getKey())->exists()) {
            return;
        }

        CurrentBusiness::clear();
        $owner = $provider->business->owner;
        $id = (string) $provider->business_id;
        $real = Carbon::getTestNow();
        $now = Carbon::now();
        $at = function (Carbon $time, Closure $do) use ($real): mixed {
            Carbon::setTestNow($time);
            try {
                return $do();
            } finally {
                Carbon::setTestNow($real);
            }
        };
        // Booked and confirmed two days before; the work is so many days ago.
        $job = fn (int $ago, string $problem) => $at($now->copy()->subDays($ago + 2)->setTimezone('Asia/Dhaka')->setTime(10, 0)->utc(), function () use ($buyer, $item, $provider, $owner, $id, $problem) {
            $b = $this->book($buyer, $item, $provider, 2, $problem, 'কামরুল হাসান');

            return $b === null ? null : Bookings::confirm($id, $b->number, $owner);
        });
        $code = fn (ServiceBooking $b, string $kind) => ['code' => JobCodes::forBuyer($b->refresh(), $kind)];
        $go = fn (ServiceBooking $b, int $minutes, Closure $do) => $at($b->starts_at->copy()->addMinutes($minutes), $do);
        $begin = function (ServiceBooking $b) use ($go, $code, $id, $owner): void {
            $go($b, -30, fn () => Jobs::depart($id, $b->number, $owner));
            $go($b, 5, fn () => Jobs::start($id, $b->number, $owner, $code($b, JobCode::START)));
        };
        $quote = fn (ServiceBooking $b, string $part, int $taka) => Quotes::send($id, $b->number, $owner, [['kind' => 'part', 'name' => $part, 'qty' => '1', 'unit_paisa' => $taka * 100], ['kind' => 'labour', 'name' => 'লাগানোর মজুরি', 'qty' => '1', 'unit_paisa' => 30000]], null, (string) Str::uuid());

        // Done, with a part more, and paid.
        if (($paid = $job(4, 'ঠান্ডা হয় না, ফ্যান ঘোরে')) !== null) {
            $begin($paid);
            $go($paid, 30, fn () => Quotes::approve($buyer, $paid->number, (string) $quote($paid, 'ক্যাপাসিটর', 450)->getKey()));
            $go($paid, 80, fn () => Jobs::finish($id, $paid->number, $owner, $code($paid, JobCode::FINISH)));
            $go($paid, 85, fn () => ($bill = $paid->bills()->firstOrFail())->left() > 0 && Bills::take($bill, 'cash', $bill->left(), null, (string) Str::uuid(), (string) $owner->getKey()));
            // Batch 24 (M81.12): both gave stars, so both can read them, and the provider answered.
            $go($paid, 90, fn () => Ratings::write($paid->refresh(), ServiceRating::BUYER, 5, ['on_time', 'good_work', 'agreed_price'], 'দাম আগে বলেছেন, কাজ শেষে ঘর মুছে গেছেন।', $buyer));
            $go($paid, 300, fn () => Ratings::write($paid->refresh(), ServiceRating::PROVIDER, 5, ['at_home', 'paid'], null, $owner));
            $go($paid, 320, fn () => RatingDesk::answer(Ratings::on($paid, ServiceRating::BUYER) ?? throw new \LogicException('no rating'), 'ধন্যবাদ। ছয় মাস পরে আবার সার্ভিস করাবেন।', $owner));
        }
        // Done, half of it paid, and the buyer is not content.
        if (($sad = $job(2, 'পানি পড়ে')) !== null) {
            $begin($sad);
            $go($sad, 70, fn () => Jobs::finish($id, $sad->number, $owner, $code($sad, JobCode::FINISH)));
            $go($sad, 75, fn () => ($half = intdiv(($bill = $sad->bills()->firstOrFail())->left(), 2)) > 0 && Bills::take($bill, 'bkash', $half, 'DEMO123', (string) Str::uuid(), (string) $owner->getKey()));
            $go($sad, 600, fn () => Complaints::openForService($sad->refresh(), 'bad_work', 'রাত থেকে আবার পানি পড়ছে।', [], (string) $buyer->getKey()));
        }
        // Begun yesterday: a quote waits for the buyer.
        if (($begun = $job(1, 'এসি চালু হয় না')) !== null) {
            $begin($begun);
            $go($begun, 40, fn () => $quote($begun, 'কন্ট্রোল বোর্ড', 3200));
        }
        // Set off yesterday, and nobody wrote anything since.
        if (($away = $job(1, 'গ্যাস শেষ মনে হয়')) !== null) {
            $go($away, -20, fn () => Jobs::depart($id, $away->number, $owner));
        }
        // The buyer asks for another day.
        if (($moved = $this->book($buyer, $item, $provider, 3, 'বছরের সার্ভিস', 'কামরুল হাসান')) !== null) {
            Bookings::confirm($id, $moved->number, $owner);
            $day = Carbon::now('Asia/Dhaka')->addDays(9)->toDateString();
            ($slot = Availability::free($provider, $day)[0] ?? null) === null || Moves::ask($buyer, $moved->number, $day, $slot);
        }
    }

    /** At the first free time from so many days on; null when there is none. */
    private function book(User $buyer, ServiceItem $item, Provider $provider, int $days, string $problem, string $name = 'নাদিয়া ইসলাম'): ?ServiceBooking
    {
        for ($i = $days; $i < $days + 5; $i++) {
            $day = Carbon::now('Asia/Dhaka')->addDays($i)->toDateString();

            if (($slot = Availability::free($provider, $day)[0] ?? null) !== null) {
                return Bookings::place($buyer, $item, [
                    'option' => (string) $item->options->first()?->getKey(), 'quantity' => 1, 'district' => 'dhaka', 'upazila' => Upazilas::names('dhaka')[0], 'address' => 'বাড়ি ২৪, রোড ৭, ৪ তলা', 'day' => $day, 'slot' => $slot,
                    'provider' => $provider->slug, 'seen' => null, 'problem' => $problem, 'name' => $name, 'mobile' => $buyer->localMobile(), 'payment' => 'cash', 'form_key' => (string) Str::uuid(),
                ]);
            }
        }

        return null;
    }
}
