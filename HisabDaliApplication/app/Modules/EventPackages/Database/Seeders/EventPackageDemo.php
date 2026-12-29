<?php

namespace App\Modules\EventPackages\Database\Seeders;

use App\Models\Business;
use App\Modules\EventHalls\Models\EventHall;
use App\Modules\EventHalls\Support\Halls;
use App\Modules\EventHalls\Support\Shifts;
use App\Modules\EventPackages\Support\Packages;

/** M68.01, M68.02 Invented halls, shifts, menus and decorations of the caterer in the local samples; called by CateringDemoSeeder. Does nothing when halls are there. Added by hand (batch 40). */
final class EventPackageDemo
{
    public static function fill(Business $b, string $userId): void
    {
        if (EventHall::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->exists()) {
            return;
        }

        $rents = [];

        foreach ([['দুপুর', '11:00', '16:00', false, 1500000], ['রাত', '18:00', '23:30', false, 2000000], ['সারাদিন', null, null, true, 3000000]] as $i => [$name, $from, $to, $whole, $rent]) {
            $shift = Shifts::save($b, null, ['name' => $name, 'from_time' => $from, 'to_time' => $to, 'whole_day' => $whole, 'sort' => $i + 1, 'is_active' => true], $userId);
            $rents[(string) $shift->getKey()] = $rent;
        }

        Halls::save($b, null, ['name' => 'নমুনা হল নিচতলা', 'guests_fit' => 300, 'note' => 'নমুনা: গাড়ি রাখার জায়গা আছে', 'sort' => 1, 'is_active' => true, 'rents' => $rents], $userId);
        Halls::save($b, null, ['name' => 'নমুনা হল দোতলা', 'guests_fit' => 500, 'note' => 'নমুনা: লিফট আছে', 'sort' => 2, 'is_active' => true, 'rents' => array_map(fn (int $r) => $r + 500000, $rents)], $userId);

        foreach ([
            ['menu', 'নমুনা কাচ্চি মেনু', 'per_guest', 45000, 100, ['কাচ্চি বিরিয়ানি', 'চিকেন রোস্ট', 'জালি কাবাব', 'বোরহানি', 'ফিরনি']],
            ['menu', 'নমুনা সাদা ভাত মেনু', 'per_guest', 32000, 100, ['সাদা ভাত', 'গরুর মাংস', 'রুই মাছ ভাজা', 'মুগ ডাল', 'দই']],
            ['menu', 'নমুনা নাস্তার প্যাকেট', 'per_guest', 12000, null, ['সমুচা', 'মিষ্টি', 'কেক', 'পানি']],
            ['decor', 'নমুনা বিয়ের স্টেজ', 'fixed', 2500000, null, ['ফুলের স্টেজ', 'গেট', 'আলোকসজ্জা']],
            ['decor', 'নমুনা গায়ে হলুদের সাজ', 'fixed', 1500000, null, ['গাঁদা ফুলের স্টেজ', 'হলুদের ডালা', 'বসার গদি']],
        ] as [$kind, $name, $by, $paisa, $least, $items]) {
            Packages::save($b, null, ['kind' => $kind, 'name' => $name, 'price_by' => $by, 'price_paisa' => $paisa, 'least_guests' => $least, 'note' => null, 'is_active' => true, 'items' => $items], $userId);
        }
    }
}
