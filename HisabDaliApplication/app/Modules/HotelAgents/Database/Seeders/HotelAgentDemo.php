<?php

namespace App\Modules\HotelAgents\Database\Seeders;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\HotelAgents\Support\Agents;
use App\Modules\HotelBills\Support\StayMoney;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Support\Availability;
use App\Modules\HotelStays\Support\Stays;
use App\Modules\Ledger\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Local demo for M69.05, called by HotelBills' HotelDemoSeeder last: one agent with an invented percent, a guest it sent who has left and paid the agent, and one who is coming. All invented and marked নমুনা, no mobile number. Safe to run again. Added by hand (batch 41). */
final class HotelAgentDemo
{
    public static function fill(Business $business, string $userId): void
    {
        if (Agents::query($business)->exists()) {
            return;
        }

        DB::transaction(function () use ($business, $userId) {
            $agent = Agents::save($business, null, ['party_name' => 'নমুনা অনলাইন এজেন্ট', 'percent' => '10', 'base' => 'rooms', 'taker' => 'agent', 'state' => 'open', 'note' => 'নমুনা'], $userId);

            // After a rollback of these tables the papers are still there: nothing is written twice.
            if (Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('voucher_type', 'hotel_agent_due')->exists()) {
                return;
            }

            $today = CarbonImmutable::parse(HotelStay::today());
            $make = function (string $who, int $in, int $nights) use ($business, $agent, $today, $userId): ?HotelStay {
                [$from, $to] = [$today->addDays($in)->toDateString(), $today->addDays($in + $nights)->toDateString()];
                $room = Availability::rooms($business, $from, $to)->first(fn ($r) => $r->type?->price_paisa !== null);

                return $room === null ? null : Stays::create($business, ['form_key' => (string) Str::uuid7(), 'name' => $who, 'arrive_on' => $from, 'nights' => $nights, 'rooms' => [(string) $room->getKey()], 'adults' => 1, 'children' => 0, 'asked_by' => 'agent', 'agent_id' => (string) $agent->getKey(), 'agent_ref' => 'নমুনা-১', 'note' => 'নমুনা', 'sees' => true, 'own_price' => true], $userId);
            };

            if (($left = $make('নমুনা অতিথি বাবুল', -7, 2)) !== null) {
                $left = Stays::checkIn($left, $userId, $today->subDays(7)->toDateString());
                StayMoney::checkOut($left, ['form_key' => (string) Str::uuid7(), 'day' => $today->subDays(5)->toDateString(), 'agent' => Money::toTaka(StayMoney::figures($left)['due'])], $userId);
            }

            $make('নমুনা অতিথি শিউলি', 12, 2);
        });
    }
}
