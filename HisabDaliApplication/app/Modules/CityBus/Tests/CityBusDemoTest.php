<?php

namespace App\Modules\CityBus\Tests;

use App\Models\Business;
use App\Modules\CityBus\Database\Seeders\CityBusDemoSeeder;
use App\Modules\CityBus\Models\BusShare;
use App\Modules\CityBus\Models\BusSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M40.03 The demo rows, and the tables going and coming back with rows in them. Added by hand (batch 26). */
class CityBusDemoTest extends TestCase
{
    use BusSetup, RefreshDatabase;

    public function test_the_demo_rows_are_written_once(): void
    {
        CityBusDemoSeeder::fill($this->business);
        CityBusDemoSeeder::fill(Business::query()->findOrFail($this->business->id));
        $this->assertSame([8, 1, 1], [BusSheet::query()->where('state', 'closed')->count(), BusSheet::query()->where('state', 'stood')->count(), BusSheet::query()->where('state', 'draft')->count()]);
        $this->assertSame(1, BusShare::query()->count());
        $this->assertLessThan(0, $this->balance('2150'));
        $this->assertBalanced();
        $this->get(route('panel.bus_sheets.index'))->assertOk();
    }

    public function test_the_tables_go_with_rows_in_place(): void
    {
        CityBusDemoSeeder::fill($this->business);

        foreach (['102200_create_bus_share_tables', '102100_create_bus_sheets_tables', '102000_create_bus_routes_table'] as $file) {
            (require base_path('app/Modules/CityBus/Database/Migrations/2026_12_31_'.$file.'.php'))->down();
        }

        $this->assertFalse(DB::getSchemaBuilder()->hasTable('bus_sheets'));
        $this->assertFalse(DB::getSchemaBuilder()->hasTable('bus_routes'));
    }
}
