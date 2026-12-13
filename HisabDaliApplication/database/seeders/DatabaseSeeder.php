<?php

namespace Database\Seeders;

use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        $this->call(UnitSeeder::class);
        $this->call(UnitConversionSeeder::class);
        $this->call(ProductCategorySeeder::class);

        // Sample owner, staff and admins for trying the panels (password "hisab1234").
        if (app()->environment('local')) {
            $this->call(PortalDemoSeeder::class);
        }
    }
}
