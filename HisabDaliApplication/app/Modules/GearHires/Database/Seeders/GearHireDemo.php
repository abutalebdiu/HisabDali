<?php

namespace App\Modules\GearHires\Database\Seeders;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventBookings\Support\Bookings;
use App\Modules\EventGears\Support\Gears;
use App\Modules\EventGears\Support\GearSettings;
use App\Modules\EventGears\Support\GearUses;
use App\Modules\GearHires\Support\HireMoney;
use App\Modules\GearHires\Support\Hires;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M68.05, called by CateringDemoSeeder: things of the
 * decorator, what goes along to the next event, and four hires (going out,
 * out, billed with something broken, called off). Names and prices are
 * invented and marked নমুনা; no mobile. Safe to run again. Added by hand
 * (batch 41).
 */
final class GearHireDemo
{
    public static function fill(Business $b, string $userId): void
    {
        // Its operations stay in the books when the tables were rolled back: nothing is written a second time.
        if (Operation::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('operation_type', Operation::GEAR_HIRE)->exists() || Gears::query($b)->exists()) {
            return;
        }

        DB::transaction(function () use ($b, $userId) {
            $gear = fn (string $name, string $kind, string $unit, int $have, ?int $day, ?int $event, ?int $worth, int $sort) => (string) Gears::save($b, null, ['name' => $name.' (নমুনা)', 'kind' => $kind, 'unit' => $unit, 'have' => $have, 'day_paisa' => $day, 'event_paisa' => $event, 'worth_paisa' => $worth, 'sort' => $sort], $userId)->getKey();
            $chair = $gear('প্লাস্টিকের চেয়ার', 'chair', 'piece', 600, 700, null, 45000, 1);
            $table = $gear('গোল টেবিল', 'table', 'piece', 40, 6000, null, 250000, 2);
            $pandal = $gear('প্যান্ডেল', 'pandal', 'set', 3, null, 1200000, null, 3);
            $light = $gear('ঝাড়বাতি', 'light', 'set', 12, null, 80000, null, 4);
            $today = CarbonImmutable::parse(GearSettings::today());
            $on = fn (int $in) => $today->addDays($in)->toDateString();
            $make = fn (string $who, int $out, int $back, array $lines, array $more = []) => Hires::create($b, $more + ['form_key' => (string) Str::uuid7(), 'name' => $who, 'out_on' => $on($out), 'back_on' => $on($back), 'note' => 'নমুনা', 'own_price' => true, 'lines' => array_map(fn (array $l) => ['qty' => $l[0], 'rent_by' => $l[1] ?? 'day'], $lines)], $userId);

            $make('নমুনা গ্রাহক জামাল', 2, 4, [$chair => [150], $table => [15]], ['carry_words' => 'ভ্যানে আনা-নেওয়া (নমুনা)', 'carry_paisa' => 60000, 'deposit_asked_paisa' => 300000, 'amount' => '1000']);
            $out = $make('নমুনা গ্রাহক শিউলি', -1, 1, [$chair => [100], $light => [4, 'hire']], ['deposit' => '2000']);
            Hires::giveOut($out, [], $on(-1), $userId);
            $done = $make('নমুনা গ্রাহক মতিন', -9, -7, [$chair => [200], $table => [20]], ['amount' => '2000', 'deposit' => '3000']);
            Hires::giveOut($done, [], $on(-9), $userId);
            $line = $done->lines()->where('gear_id', $chair)->firstOrFail();
            Hires::comeBack($done, [(string) $line->getKey() => ['whole' => 197, 'broken' => 2, 'missing' => 1]], false, $on(-7), null, (string) Str::uuid7(), $userId);
            Hires::comeBack($done, [], true, $on(-7), null, (string) Str::uuid7(), $userId);
            Hires::charge($done, 0, [(string) $line->getKey() => 135000], $userId);
            HireMoney::bill($done, ['form_key' => (string) Str::uuid7(), 'billed_on' => $on(-7), 'override_reason' => 'নমুনা'], $userId);
            $off = $make('নমুনা গ্রাহক রেখা', 15, 16, [$pandal => [1, 'hire']], ['amount' => '3000']);
            HireMoney::callOff($off, ['form_key' => (string) Str::uuid7(), 'reason' => 'নমুনা: অনুষ্ঠান হচ্ছে না', 'back_paisa' => 300000], $userId);

            $event = Bookings::query($b)->where('state', EventBooking::BOOKED)->where('event_on', '>=', $on(0))->orderBy('event_on')->first();
            $event === null || GearUses::plan($event, [$chair => ['qty' => 250], $table => ['qty' => 25], $pandal => ['qty' => 1]], false, null, $userId);
        });
    }
}
