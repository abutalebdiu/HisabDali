<?php

namespace App\Modules\EventCosts\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventCosts\Models\EventBuyRow;
use App\Modules\EventCosts\Support\BuyList;
use App\Modules\EventCosts\Support\Costs;
use App\Modules\EventCosts\Support\CostSettings;
use App\Modules\EventCosts\Support\EventSums;
use App\Modules\EventTeams\Models\EventTeam;
use App\Modules\EventTeams\Support\Teams;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Local demo for M68.04, called by EventBookings' CateringDemoSeeder inside the open business: two teams, the costs of the event that is over, and the list and a team for the next one. Names and sums are invented and marked নমুনা. Safe to run again. Added by hand (batch 40). */
final class EventCostDemo
{
    public static function fill(Business $business, string $userId): void
    {
        $events = EventBooking::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->orderByDesc('event_on')->get();
        $over = $events->firstWhere('state', EventBooking::DONE);
        $next = $events->where('state', EventBooking::BOOKED)->sortBy('event_on')->first();

        if (EventTeam::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists() || $events->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($business, $userId, $over, $next) {
            $cook = Teams::save($business, null, ['who' => 'হালিম বাবুর্চি (নমুনা)', 'trade' => 'cook', 'usual_rate' => 'হাঁড়ি হিসাবে', 'note' => 'নমুনা', 'is_active' => true]);
            $sound = Teams::save($business, null, ['who' => 'সুরমা সাউন্ড (নমুনা)', 'trade' => 'sound', 'usual_rate' => null, 'note' => 'নমুনা', 'is_active' => true]);

            // After a rollback of these tables the vouchers are still there: nothing is written twice.
            if ($over !== null && EventSums::sums((string) $business->getKey(), [(string) $over->operation_id])[(string) $over->operation_id]['cost'] === 0) {
                $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', '1010')->value('id');
                $day = min($over->event_on->toDateString(), CostSettings::today());
                $base = fn () => ['day' => $day, 'form_key' => (string) Str::uuid(), 'account_id' => $cash, 'note' => 'নমুনা'];
                Costs::write($business, $over, ['kind' => 'bazar', 'rows' => [['words' => 'চাল', 'qty' => '২৫ কেজি', 'paisa' => 2500_00], ['words' => 'মাংস', 'qty' => '৩০ কেজি', 'paisa' => 21000_00], ['words' => 'মসলা ও তেল', 'qty' => null, 'paisa' => 4200_00]]] + $base(), $userId);
                Costs::write($business, $over, ['kind' => 'people', 'words' => 'পরিষ্কার ও সাজানো', 'paisa' => 1500_00] + $base(), $userId);
                Costs::write($business, $over, ['kind' => 'hire', 'words' => 'চেয়ার', 'paisa' => 2000_00, 'paid_paisa' => 0, 'who' => 'নমুনা ডেকোরেটর', 'qty' => 200, 'days' => 1, 'back_on' => $day] + $base(), $userId);
                $job = Teams::job($over, null, ['team_id' => (string) $cook->getKey(), 'words' => 'রান্না', 'agreed_paisa' => 8000_00, 'state' => 'sure'], $userId);
                Teams::bill($job, ['paisa' => 8000_00, 'paid_paisa' => 5000_00] + $base(), $userId);
            }

            if ($next !== null) {
                Teams::job($next, null, ['team_id' => (string) $cook->getKey(), 'words' => 'রান্না', 'agreed_paisa' => 9000_00, 'state' => 'sure'], $userId);
                Teams::job($next, null, ['team_id' => (string) $sound->getKey(), 'words' => null, 'agreed_paisa' => null, 'state' => 'asked'], $userId);
                EventBuyRow::query()->withoutGlobalScope('business')->where('operation_id', $next->operation_id)->exists() || BuyList::save($next, [], [['words' => 'পোলাওয়ের চাল', 'qty' => '৩০ কেজি'], ['words' => 'ঘি', 'qty' => '৪ কেজি'], ['words' => 'দই', 'qty' => '২০ কেজি']], $userId);
            }
        });
    }
}
