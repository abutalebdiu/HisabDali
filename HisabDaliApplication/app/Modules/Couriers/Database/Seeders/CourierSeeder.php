<?php

namespace App\Modules\Couriers\Database\Seeders;

use App\Modules\Couriers\Models\Courier;
use Illuminate\Database\Seeder;

/**
 * M19.04 The couriers most shops use. Prices, weight limits, areas and
 * tracking addresses are left empty: the admin writes them from each
 * company's own list. What the admin changed stays. Added by hand (batch 17).
 */
class CourierSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['pathao', 'Pathao Courier', 'Pathao Courier', 'pathao'],
            ['steadfast', 'Steadfast Courier', 'Steadfast Courier', 'steadfast'],
            ['redx', 'RedX', 'RedX', 'none'],
            ['sundarban', 'সুন্দরবন কুরিয়ার', 'Sundarban Courier', 'none'],
            ['sa_paribahan', 'এস এ পরিবহন', 'SA Paribahan', 'none'],
        ] as $i => [$key, $bn, $en, $driver]) {
            Courier::firstOrCreate(['key' => $key], ['name_bn' => $bn, 'name_en' => $en, 'driver' => $driver, 'sort' => ($i + 1) * 10]);
        }
    }
}
