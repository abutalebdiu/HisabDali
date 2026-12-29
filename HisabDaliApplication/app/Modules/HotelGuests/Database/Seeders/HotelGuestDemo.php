<?php

namespace App\Modules\HotelGuests\Database\Seeders;

use App\Models\Business;
use App\Modules\HotelGuests\Models\HotelGuest;
use App\Modules\HotelGuests\Support\Guests;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Support\Stays;

/** Local demo for M69.03, called by the demo of the hotel (HotelBills): guests of the stay in the house and of the one that has left. Every name and place is invented and marked নমুনা; no number of a paper. Safe to run again, also after a rollback. Added by hand (batch 41). */
final class HotelGuestDemo
{
    public static function fill(Business $b, string $userId): void
    {
        if (HotelGuest::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->exists()) {
            return;
        }

        foreach (Stays::query($b)->whereIn('state', [HotelStay::IN, HotelStay::OUT])->with('party')->orderBy('arrive_on')->get() as $stay) {
            Guests::add($stay, ['name' => $stay->guest(), 'age_group' => 'adult', 'nationality' => 'bd', 'from' => 'ঢাকা (নমুনা)', 'to' => 'ঢাকা (নমুনা)', 'why' => 'travel', 'seen_kind' => 'nid', 'seen_same' => true, 'signed' => true], $userId);
            $stay->adults > 1 && Guests::add($stay, ['name' => 'নমুনা অতিথি নিপা', 'age_group' => 'adult', 'nationality' => 'bd', 'from' => 'ঢাকা (নমুনা)', 'why' => 'travel', 'relation' => 'পরিবার (নমুনা)', 'seen_kind' => 'nid', 'seen_same' => true], $userId);
            $stay->children > 0 && Guests::add($stay, ['name' => 'নমুনা শিশু তুলি', 'age_group' => 'child', 'nationality' => 'bd', 'why' => 'family', 'relation' => 'মেয়ে (নমুনা)', 'seen_kind' => 'birth'], $userId);
        }
    }
}
