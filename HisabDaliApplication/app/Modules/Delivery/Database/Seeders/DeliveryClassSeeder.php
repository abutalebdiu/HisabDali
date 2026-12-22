<?php

namespace App\Modules\Delivery\Database\Seeders;

use App\Models\ProductCategory;
use App\Modules\Delivery\Models\DeliveryClass;
use App\Modules\Delivery\Support\DeliveryClasses;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * M19.01 The starting kinds of goods, from the table "Delivery rule" of
 * Plan 02, and the shop categories that belong to them. Only what is
 * missing is added: a kind or a category the admin changed stays as it is.
 * Added by hand (batch 14).
 */
class DeliveryClassSeeder extends Seeder
{
    public function run(): void
    {
        $new = [];

        // key, name_bn, name_en, own, courier, other, pickup, courier kg, not together with, categories
        foreach ([
            ['normal', 'সাধারণ', 'Normal', 'yes', 'yes', 'yes', true, null, [], []],
            ['perishable', 'পচনশীল', 'Perishable', 'near', 'no', 'near', true, null, ['pesticide'], ['vegetables', 'fruits', 'fish_meat', 'dairy_eggs']],
            ['food', 'খাবার ও পানীয়', 'Food and drinks', 'yes', 'yes', 'yes', true, null, ['pesticide'], ['grocery', 'rice_grain', 'snacks', 'drinks']],
            ['heavy', 'ভারী', 'Heavy', 'yes', 'yes', 'yes', true, 30, [], ['hardware']],
            ['feed', 'পশু ও মাছের খাদ্য', 'Animal and fish feed', 'yes', 'yes', 'yes', true, 30, ['pesticide'], ['feed']],
            ['seed_tools', 'বীজ ও যন্ত্রপাতি', 'Seed and tools', 'yes', 'yes', 'yes', true, null, [], ['seed', 'farm_tools', 'spare_parts']],
            ['pesticide', 'কীটনাশক', 'Pesticide', 'no', 'no', 'no', true, null, ['perishable', 'food', 'feed'], ['pesticide']],
        ] as $i => [$key, $bn, $en, $own, $courier, $other, $pickup, $kg, $apart, $categories]) {
            $class = DeliveryClass::firstOrCreate(['key' => $key], [
                'name_bn' => $bn, 'name_en' => $en, 'own' => $own, 'courier' => $courier, 'other' => $other, 'agent' => $other, 'pickup' => $pickup,
                'courier_max_kg' => $kg, 'apart' => $apart, 'sort' => ($i + 1) * 10,
            ]);

            // The categories only with a kind made now: what the admin moved or took out later stays so.
            if ($class->wasRecentlyCreated) {
                foreach (ProductCategory::query()->whereIn('key', $categories)->pluck('id') as $id) {
                    $new[] = ['category_id' => $id, 'delivery_class_id' => $class->getKey()];
                }
            }
        }

        DB::table('delivery_class_categories')->insertOrIgnore($new);
        DeliveryClasses::forget();
    }
}
