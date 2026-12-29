<?php

namespace App\Modules\HotelBills\Database\Seeders;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\HotelBills\Support\StayMoney;
use App\Modules\HotelBills\Support\StayRules;
use App\Modules\HotelRooms\Models\HotelRoom;
use App\Modules\HotelRooms\Support\Rooms;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Support\Stays;
use App\Modules\Items\Models\Item;
use App\Modules\Items\Support\ItemBook;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M69: "নমুনা গেস্ট হাউস" of রহিম উদ্দিন: rules, the rooms and
 * bookings of HotelStayDemo, the guest book of HotelGuestDemo, then their
 * money (an advance, dinner on a room, a guest who left and paid, one who
 * left with dues), then the online agent of HotelAgentDemo. Every name, price
 * and rule is invented and marked নমুনা; no mobile number, no paper number.
 * Safe to run again. Added by hand (batch 41).
 */
class HotelDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা গেস্ট হাউস';

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'hotel', 'district' => 'coxsbazar', 'upazila' => 'কক্সবাজার সদর', 'address' => 'কলাতলী রোড']);
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M69'], ['enabled' => true]);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            $by = (string) $owner->getKey();
            BusinessBooks::setUp($business);
            StayRules::words(StayRules::of($business)) === [] && StayRules::save($business, ['check_in' => 'দুপুর ২টা (নমুনা)', 'check_out' => 'বেলা ১১টা (নমুনা)', 'advance_type' => 'percent', 'advance_value' => '30', 'cancel' => [['days' => 7, 'percent' => '10', 'words' => '(নমুনা)'], ['days' => 0, 'percent' => '50', 'words' => '(নমুনা)']], 'no_show' => '100', 'words' => null]);

            foreach (['App\\Modules\\HotelStays\\Database\\Seeders\\HotelStayDemo', 'App\\Modules\\HotelGuests\\Database\\Seeders\\HotelGuestDemo', self::class, 'App\\Modules\\HotelAgents\\Database\\Seeders\\HotelAgentDemo'] as $part) {
                class_exists($part) && $part::fill($business, $by);
            }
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

    /** The money of the stays. */
    public static function fill(Business $b, string $by): void
    {
        // Also after a rollback: the papers are still in the books, so nothing is written a second time.
        if (Voucher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereRaw("meta->>'hotel_stay_id' IS NOT NULL")->exists() || ! Stays::query($b)->exists()) {
            return;
        }

        DB::transaction(function () use ($b, $by) {
            $key = fn () => (string) Str::uuid7();
            $good = fn (string $name, string $taka) => (string) (Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('name', $name)->first()
                ?? ItemBook::create(['item_type' => 'goods', 'name' => $name, 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'), 'base_unit_id' => Unit::query()->where('key', 'piece')->value('id'), 'track_stock' => false, 'sell_price' => $taka]))->getKey();
            [$tea, $dinner] = [$good('চা (নমুনা)', '20'), $good('রাতের খাবার (নমুনা)', '250')];
            $today = CarbonImmutable::parse(HotelStay::today());

            // Whoever comes next pays the advance that is asked.
            foreach (Stays::query($b)->where('state', HotelStay::BOOKED)->orderByDesc('arrive_on')->limit(1)->get() as $stay) {
                $asked = StayRules::advance(StayRules::ofStay($stay, $b), StayMoney::figures($stay)['total']);
                $asked > 0 && StayMoney::take($stay, ['form_key' => $key(), 'amount' => Money::toTaka($asked)], $by);
            }

            // In the house: tea and dinner on the room, some money already.
            foreach (Stays::query($b)->where('state', HotelStay::IN)->get() as $stay) {
                StayMoney::charge($stay, ['form_key' => $key(), 'goods' => [['item_id' => $dinner, 'qty' => '2'], ['item_id' => $tea, 'qty' => '3']]], $by);
                StayMoney::charge($stay, ['form_key' => $key(), 'services' => [['kind' => 'laundry', 'name' => 'লন্ড্রি (নমুনা)', 'qty' => '1', 'rate' => '120']]], $by);
                StayMoney::take($stay, ['form_key' => $key(), 'amount' => '2000'], $by);
            }

            // The stay of the demo of bookings left without a bill: once more with one, and part of it is still owed.
            foreach (Stays::query($b)->where('state', HotelStay::OUT)->get() as $stay) {
                $day = $stay->left_on->toDateString();
                Stays::undoCheckOut($stay, 'নমুনা', $by);
                StayMoney::checkOut($stay, ['form_key' => $key(), 'day' => $day, 'amount' => '4000', 'override_reason' => 'নমুনা'], $by);
            }

            // One who paid everything before he left.
            $room = Rooms::all($b)->first(fn (HotelRoom $r) => (string) $r->number === '104');

            if ($room !== null) {
                $stay = Stays::create($b, ['form_key' => $key(), 'name' => 'নমুনা অতিথি শিলা', 'arrive_on' => $today->subDays(3)->toDateString(), 'nights' => 2, 'rooms' => [(string) $room->getKey()], 'adults' => 1, 'children' => 0, 'asked_by' => 'desk', 'note' => 'নমুনা', 'sees' => true, 'own_price' => true], $by);
                $stay = Stays::checkIn($stay, $by, $today->subDays(3)->toDateString());
                StayMoney::charge($stay, ['form_key' => $key(), 'day' => $today->subDays(2)->toDateString(), 'goods' => [['item_id' => $dinner, 'qty' => '1']]], $by);
                StayMoney::checkOut($stay, ['form_key' => $key(), 'day' => $today->subDay()->toDateString(), 'amount' => Money::toTaka(StayMoney::figures($stay)['due'])], $by);
            }
        });
    }
}
