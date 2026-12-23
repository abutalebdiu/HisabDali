<?php

namespace App\Modules\LaundryOrders\Database\Seeders;

use App\Models\Business;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryOrders\Support\Orders;
use App\Modules\LaundryPrices\Database\Seeders\LaundryDemoSeeder;
use Illuminate\Support\Str;

/** Local demo for M43.01, called by LaundryDemoSeeder: a few orders of today. People are invented. Does nothing when there are orders. Added by hand (batch 27). */
final class LaundryOrderDemo
{
    public static function fill(Business $business): void
    {
        if (LaundryOrder::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        ['garments' => $garments, 'works' => $works] = LaundryDemoSeeder::lists($business);
        $line = fn (?string $garment, string $work, string $qty, array $more = []) => $more + ['garment_id' => $garment === null ? null : (string) $garments[$garment]->getKey(), 'work_id' => (string) $works[$work]->getKey(), 'qty' => $qty];

        foreach ([
            [['name' => 'রাশেদা বেগম', 'mobile' => '+8801911000631'], [$line('saree', 'dry_wash', '2', ['note' => 'আঁচলে দাগ']), $line('shirt', 'wash_iron', '3')]],
            [['name' => 'কামরুল হাসান', 'mobile' => '+8801911000632'], [$line('suit', 'dry_wash', '1'), $line('shirt', 'iron', '5')]],
            [['name' => 'সুমন মিয়া'], [$line('blanket', 'wash_kilo', '3.5', ['pieces' => 2])]],
            [['name' => 'নাজমা আক্তার', 'mobile' => '+8801911000633'], [$line('salwar_kameez', 'wash_iron', '4'), $line('bedsheet', 'wash_iron', '2')]],
        ] as [$who, $lines]) {
            Orders::create($business, $who + ['lines' => $lines, 'notes' => 'নমুনা তথ্য', 'key' => (string) Str::uuid()], (string) $business->owner_id);
        }
    }
}
