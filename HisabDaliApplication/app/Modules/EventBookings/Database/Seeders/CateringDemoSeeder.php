<?php

namespace App\Modules\EventBookings\Database\Seeders;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\Operation;
use App\Models\User;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventBookings\Support\Bookings;
use App\Modules\EventHalls\Support\Halls;
use App\Modules\EventHalls\Support\Shifts;
use App\Modules\EventMoney\Support\EventMoney;
use App\Modules\EventMoney\Support\EventRules;
use App\Modules\EventPackages\Database\Seeders\EventPackageDemo;
use App\Modules\EventPackages\Support\Packages;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M68: "নমুনা কমিউনিটি সেন্টার ও ক্যাটারিং" of রহিম উদ্দিন: the
 * halls, shifts and packages of EventPackageDemo, then four bookings (a date
 * that is held, one booked with an advance, one that is over and billed, one
 * called off), then their costs when that demo is there. Every name, price
 * and rule is invented and marked নমুনা; no mobile number. Safe to run again.
 * Added by hand (batch 40).
 */
class CateringDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা কমিউনিটি সেন্টার ও ক্যাটারিং';

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'catering', 'district' => 'gazipur', 'upazila' => 'শ্রীপুর', 'address' => 'মাওনা বাজার']);
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M68'], ['enabled' => true]);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            $by = (string) $owner->getKey();
            BusinessBooks::setUp($business);
            class_exists(EventPackageDemo::class) && EventPackageDemo::fill($business, $by);
            // Its bookings may be there from an earlier run whose tables were rolled back: their operations and papers are still in the books, so nothing is written a second time.
            Operation::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('operation_type', Operation::EVENT_BOOKING)->exists() || DB::transaction(fn () => self::fill($business, $by));

            $costs = 'App\\Modules\\EventCosts\\Database\\Seeders\\EventCostDemo';
            class_exists($costs) && $costs::fill($business, $by);
            \App\Modules\GearHires\Database\Seeders\GearHireDemo::fill($business, $by); // batch 41 (M68.05)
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

    private static function fill(Business $b, string $by): void
    {
        $halls = Halls::all($b)->values();
        $shifts = Shifts::all($b)->values();
        $packages = Packages::options($b);

        if ($halls->isEmpty() || $shifts->count() < 2 || $packages->isEmpty()) {
            return;
        }

        EventRules::isEmpty(EventRules::of($b)) && EventRules::save($b, ['advance_type' => 'percent', 'advance_value' => '30', 'rest' => 'day', 'rest_days' => null, 'cancel' => [['days' => 30, 'percent' => '20', 'words' => '(নমুনা)'], ['days' => 0, 'percent' => '50', 'words' => '(নমুনা)']], 'move' => 'একবার তারিখ বদলানো যায়, হল খালি থাকলে। (নমুনা)']);
        $today = CarbonImmutable::parse(EventBooking::today());
        $menu = $packages->where('kind', 'menu')->values();
        $decor = $packages->firstWhere('kind', 'decor');
        $make = fn (string $title, string $who, string $occasion, int $in, ?int $hall, int $shift, int $guests, array $chosen, array $more = []) => Bookings::create($b, $more + [
            'form_key' => (string) Str::uuid7(), 'name' => $who, 'title' => $title, 'occasion' => $occasion, 'wants' => $hall === null ? ['food'] : ['hall', 'food'], 'hall_id' => $hall === null ? null : (string) $halls[min($hall, $halls->count() - 1)]->getKey(), 'event_on' => $today->addDays($in)->toDateString(),
            'shift_id' => (string) $shifts[min($shift, $shifts->count() - 1)]->getKey(), 'guests' => $guests, 'fits' => true, 'note' => 'নমুনা', 'packages' => array_map(fn ($p) => ['package_id' => (string) $p->getKey()], array_values(array_filter($chosen))), 'own_price' => true, 'sees' => true,
        ], $by);

        $make('নমুনা: জন্মদিন', 'নমুনা গ্রাহক সুমনা', 'birthday', 20, 0, 0, 80, [$menu->last()], ['hold' => true, 'held_until' => $today->addDays(5)->toDateString()]);
        $wedding = $make('নমুনা: মেয়ের বিয়ে', 'নমুনা গ্রাহক হাসান', 'wedding', 12, 1, 1, 250, [$menu->first(), $decor], ['extras' => [['name' => 'জেনারেটর (নমুনা)', 'unit' => 'fixed', 'qty' => 1, 'rate_paisa' => 500000]]]);
        $pay = fn (EventBooking $booking, int $percent) => ($taka = intdiv($booking->total_paisa * $percent, 10000)) > 0 ? EventMoney::take($booking, ['form_key' => (string) Str::uuid7(), 'amount' => (string) $taka], $by) : null;
        $pay($wedding, 30);
        $over = $make('নমুনা: আকিকা', 'নমুনা গ্রাহক কামাল', 'aqiqah', -6, null, 0, 120, [$menu->first()], ['place' => 'নমুনা গ্রাম, মসজিদের পাশে']);
        $pay($over, 40);
        EventMoney::bill($over, ['form_key' => (string) Str::uuid7(), 'override_reason' => 'নমুনা'], $by);
        $off = $make('নমুনা: বৌভাত', 'নমুনা গ্রাহক রিনা', 'boubhat', 40, 0, 1, 150, [$menu->first()]);
        $pay($off, 30);
        $paid = EventMoney::figures($off)['paid'];
        $kept = (int) EventRules::kept(EventRules::ofBooking($off, $b), $off->event_on->toDateString(), EventBooking::today(), $paid);
        EventMoney::callOff($off, ['form_key' => (string) Str::uuid7(), 'reason' => 'নমুনা: তারিখ মেলেনি', 'keep_paisa' => $kept, 'back_paisa' => $paid - $kept], $by);
    }
}
