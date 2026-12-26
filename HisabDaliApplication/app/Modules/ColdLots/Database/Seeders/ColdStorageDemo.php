<?php

namespace App\Modules\ColdLots\Database\Seeders;

use App\Models\Business;
use App\Modules\ColdLots\Support\LotDesk;
use App\Modules\ColdOuts\Support\OutDesk;
use App\Modules\ColdRents\Support\Rents;
use App\Modules\ColdRooms\Models\ColdRoom;
use App\Modules\ColdRooms\Support\Seasons;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M61.02, M61.03 Part of the demo of a rice mill and cold storage (RiceMillDemoSeeder): two rooms, a season, five lots of three farmers, one partly out and paid. Everything is invented. Added by hand (batch 37). */
final class ColdStorageDemo
{
    public static function fill(Business $business, string $userId): void
    {
        if (ColdRoom::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        DB::transaction(function () use ($business, $userId) {
            $today = CarbonImmutable::now('Asia/Dhaka');
            $day = fn (int $ago) => $today->subDays($ago)->toDateString();
            $rooms = [];

            foreach ([['ঘর ১', 2000, 'নিচতলা ও দোতলা'], ['ঘর ২', 1500, 'র‍্যাক ক থেকে চ']] as [$name, $fit, $places]) {
                $room = new ColdRoom(['name' => $name, 'sacks_fit' => $fit, 'places' => $places, 'note' => 'নমুনা', 'is_active' => true]);
                $room->forceFill(['business_id' => $business->getKey()])->save();
                $rooms[] = (string) $room->getKey();
            }

            $season = Seasons::save($business, null, ['name' => 'নমুনা মৌসুম '.strtr($today->format('Y'), array_combine(range(0, 9), mb_str_split('০১২৩৪৫৬৭৮৯'))), 'starts_on' => $day(60), 'ends_on' => $today->addDays(120)->toDateString(), 'note' => 'নমুনা'], $userId);
            Seasons::rate($business, $season, ['goods' => 'আলু', 'sack_kilos' => 50, 'rent_paisa' => 28000], $userId);
            $lots = [];

            foreach ([['আব্দুল মালেক (নমুনা)', 'ডায়মন্ড', 120, 0, 40], ['আব্দুল মালেক (নমুনা)', 'কার্ডিনাল', 60, 1, 38], ['জরিনা বেগম (নমুনা)', 'ডায়মন্ড', 80, 0, 35], ['জরিনা বেগম (নমুনা)', 'দেশি', 25, 1, 30], ['সুবল দাস (নমুনা)', 'কার্ডিনাল', 200, 1, 28]] as [$name, $kind, $sacks, $room, $ago]) {
                // The farmer may be there from an earlier run whose tables were rolled back.
                $known = $lots[$name][0]->party_id ?? Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('name', $name)->value('id');
                $lots[$name][] = LotDesk::take($business, ['form_key' => (string) Str::uuid(), 'season_id' => $season->getKey(), 'goods' => 'আলু', 'variety' => $kind, 'sacks' => $sacks, 'sack_kilos' => '50', 'room_id' => $rooms[$room], 'in_on' => $day($ago), 'note' => 'নমুনা'] + ($known ? ['party_id' => (string) $known] : ['party_name' => $name]), $userId);
            }

            [$first] = $lots['আব্দুল মালেক (নমুনা)'];
            $cash = SalesBook::cashAccountId($business);
            OutDesk::letGo($business, ['form_key' => (string) Str::uuid(), 'party_id' => (string) $first->party_id, 'sacks' => [(string) $first->getKey() => 40], 'out_on' => $day(5), 'note' => 'নমুনা', 'pay_all' => true, 'payment_account_id' => $cash], $userId, true);
            Rents::advance($business, (string) $lots['সুবল দাস (নমুনা)'][0]->party_id, ['form_key' => (string) Str::uuid(), 'day' => $day(20), 'amount_paisa' => 1000000, 'payment_account_id' => $cash, 'note' => 'নমুনা'], $userId);
        });
    }
}
