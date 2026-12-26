<?php

namespace App\Modules\Repairs\Database\Seeders;

use App\Models\Business;
use App\Modules\Repairs\Models\RepairTicket;
use App\Modules\Repairs\Support\Faults;
use App\Modules\Repairs\Support\Parts;
use App\Modules\Repairs\Support\RepairMoney;
use App\Modules\Repairs\Support\Steps;
use App\Modules\Repairs\Support\Tickets;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Local demo for M63.03, called by PhoneGoods' PhoneShopDemoSeeder inside the open shop: four tickets in different steps. People, things and sums are invented. Does nothing when there are tickets. Added by hand (batch 38). */
final class RepairDemo
{
    public static function fill(Business $business, string $userId): void
    {
        if (RepairTicket::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        DB::transaction(function () use ($business, $userId) {
            $faults = Faults::ready($business)->keyBy('name_bn');
            $day = fn (int $ahead) => CarbonImmutable::now('Asia/Dhaka')->addDays($ahead)->toDateString();
            $take = fn (string $name, string $mobile, string $kind, string $model, string $fault, array $more = []) => Tickets::create($business, $more + ['name' => $name, 'mobile' => $mobile, 'kind' => $kind, 'model' => $model, 'fault_id' => (string) $faults->get($fault)?->getKey(), 'fault' => 'নমুনা তথ্য', 'form_key' => (string) Str::uuid()], $userId);
            $steps = function (RepairTicket $ticket, int $times) use ($userId) {
                for ($i = 0; $i < $times; $i++) {
                    Steps::step($ticket, $ticket->step, $userId);
                }
            };

            // Taken in, the price comes after a look.
            $take('হাসান আলী (নমুনা)', '+8801911000681', 'phone', 'নমুনা A১২', 'চার্জ হয় না', ['colour' => 'কালো', 'marks' => ['scratch'], 'on' => 'yes', 'came' => ['sim' => 'given', 'cover' => 'kept'], 'due_on' => $day(2)]);
            // The price was told, the customer has not said yes.
            $told = $take('মিতু রানী (নমুনা)', '+8801911000682', 'laptop', 'নমুনা ১৪ ইঞ্চি', 'ব্যাটারি', ['on' => 'no', 'came' => ['charger' => 'kept'], 'due_on' => $day(4)]);
            $steps($told, 1);
            Steps::tell($told, 250000, $userId);
            // Being repaired, with an advance and a part from outside.
            $fixing = $take('সেলিম মিয়া (নমুনা)', '+8801911000683', 'phone', 'নমুনা নোট ৯', 'ডিসপ্লে', ['price_paisa' => 220000, 'amount' => '500', 'marks' => ['glass'], 'due_on' => $day(0), 'worker' => 'কামাল (নমুনা)']);
            $steps($fixing, 2);
            Parts::add($fixing, ['name' => 'ডিসপ্লে (নমুনা)', 'qty' => '1', 'rate_paisa' => 160000], $userId);
            // Handed back, a part of the money is left.
            $given = $take('রহিমা খাতুন (নমুনা)', '+8801911000684', 'fan', 'নমুনা সিলিং ৫৬', 'অন্য', ['price_paisa' => 40000, 'due_on' => $day(0), 'warranty_days' => 30]);
            $steps($given, 3);
            RepairMoney::handBack($given, ['form_key' => (string) Str::uuid(), 'work_paisa' => 40000, 'amount' => '300'], $userId);
        });
    }
}
