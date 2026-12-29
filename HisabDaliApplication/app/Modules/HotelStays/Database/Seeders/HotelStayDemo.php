<?php

namespace App\Modules\HotelStays\Database\Seeders;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\HotelRooms\Models\HotelRoom;
use App\Modules\HotelRooms\Support\Rates;
use App\Modules\HotelRooms\Support\Rooms;
use App\Modules\HotelRooms\Support\RoomTypes;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Support\Stays;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M69.01 and M69.02, called by the demo of the hotel
 * (HotelBills): three kinds of room, nine rooms, a dearer weekend, one room
 * under repair, five bookings (two are coming, one with two rooms; one is in
 * the house; one has left; one was called off). Every name and price is
 * invented and marked নমুনা; no mobile number. Safe to run again. Added by
 * hand (batch 41).
 */
final class HotelStayDemo
{
    public static function fill(Business $b, string $userId): void
    {
        if (Rooms::query($b)->exists()) {
            return;
        }

        DB::transaction(function () use ($b, $userId) {
            $type = fn (string $name, string $beds, int $fit, int $taka, int $sort) => RoomTypes::save($b, null, ['name' => $name, 'beds' => $beds, 'guests_fit' => $fit, 'price_paisa' => $taka * 100, 'has' => 'নমুনা', 'sort' => $sort], $userId);
            [$double, $single, $family] = [$type('ডাবল এসি (নমুনা)', 'ডাবল বেড ১টা', 3, 3000, 1), $type('সিঙ্গেল (নমুনা)', 'সিঙ্গেল বেড ১টা', 1, 1200, 2), $type('ফ্যামিলি (নমুনা)', 'ডাবল বেড ২টা', 5, 4500, 3)];

            foreach ([['101', '104', $double, '১ম তলা'], ['201', '203', $single, '২য় তলা'], ['301', '302', $family, '৩য় তলা']] as [$from, $to, $kind, $floor]) {
                Rooms::many($b, ['from' => $from, 'to' => $to, 'type_id' => (string) $kind->getKey(), 'floor' => $floor], $userId);
            }

            Rates::save($b, null, ['name' => 'শুক্র-শনি (নমুনা)', 'weekdays' => ['fri', 'sat'], 'prices' => [(string) $double->getKey() => 350000, (string) $family->getKey() => 550000]], $userId);
            $room = Rooms::all($b)->keyBy(fn (HotelRoom $r) => (string) $r->number);
            $today = CarbonImmutable::parse(HotelStay::today());
            Rooms::shut($room['203'], $today->toDateString(), $today->addDays(3)->toDateString(), 'মেরামত (নমুনা)', $userId);

            // Its bookings may be there from an earlier run whose tables were rolled back: their operations are still in the books, so nothing is written a second time.
            if (Operation::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('operation_type', Operation::HOTEL_STAY)->exists()) {
                return;
            }

            $make = fn (string $who, int $in, int $nights, array $rooms, int $adults, int $children, string $by) => Stays::create($b, ['form_key' => (string) Str::uuid7(), 'name' => $who, 'arrive_on' => $today->addDays($in)->toDateString(), 'nights' => $nights, 'rooms' => array_map(fn (string $n) => (string) $room[$n]->getKey(), $rooms),
                'adults' => $adults, 'children' => $children, 'asked_by' => $by, 'note' => 'নমুনা', 'sees' => true, 'own_price' => true], $userId);

            $left = $make('নমুনা অতিথি কামাল', -4, 2, ['101'], 2, 0, 'phone');
            Stays::checkIn($left, $userId, $today->subDays(4)->toDateString());
            Stays::checkOut($left, $today->subDays(2)->toDateString(), $userId);
            $in = $make('নমুনা অতিথি সুমনা', -1, 3, ['102'], 2, 1, 'desk');
            Stays::checkIn($in, $userId, $today->subDay()->toDateString());
            $make('নমুনা অতিথি হাসান', 0, 2, ['103'], 2, 0, 'phone');
            $make('নমুনা অতিথি রিনা', 6, 3, ['301', '302'], 7, 2, 'office');
            $off = $make('নমুনা অতিথি জামাল', 9, 1, ['201'], 1, 0, 'phone');
            Stays::cancel($off, HotelStay::CANCELLED, 'নমুনা: আসা হবে না', $userId);
            Rooms::dirty($b, [$room['101']], $userId);
        });
    }
}
