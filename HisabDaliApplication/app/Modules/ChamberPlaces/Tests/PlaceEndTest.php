<?php

namespace App\Modules\ChamberPlaces\Tests;

use App\Models\User;
use App\Modules\ChamberPlaces\Database\Seeders\PlaceDemoSeeder;
use App\Modules\ChamberPlaces\Models\ChamberPlace;
use App\Modules\ChamberPlaces\Support\PlaceBook;
use App\Modules\ChamberPlaces\Support\Places;
use App\Modules\ChamberSerials\Support\Serials;
use App\Modules\DataExports\Support\ExportSets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M76.04 The export, the end of a closed chamber, and the demo. Added by hand (batch 45). */
class PlaceEndTest extends TestCase
{
    use PlaceSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpChamber();
    }

    public function test_the_export_and_a_deleted_account(): void
    {
        $this->split();
        Places::change($this->road, ['name' => 'রোড', 'sms_name' => 'রোডের চেম্বার']);
        $sets = collect(ExportSets::business($this->chamber)['sets'])->keyBy('key');
        $this->assertSame('ডাক্তারের চেম্বার', $sets['chamber_places']['bn']);
        $this->assertContains('place_id', $sets['chamber_serials']['columns']);
        Serials::forget($this->by());
        $this->assertSame('রোড', $this->road->refresh()->name);
        DB::table('businesses')->where('id', $this->chamber->getKey())->update(['status' => 'closed']);
        Serials::forget($this->by());
        $this->assertSame([['চেম্বার ১', null], ['চেম্বার ২', null]], ChamberPlace::query()->withoutGlobalScope('business')->orderBy('sort')->get()->map(fn (ChamberPlace $p) => [$p->name, $p->sms_name])->all());
        $this->assertSame(0, DB::table('operations')->where('title', 'like', '%রোড%')->count());
    }

    public function test_the_demo_is_there_once_and_its_books_agree(): void
    {
        User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed(PlaceDemoSeeder::class);
        $b = PlaceDemoSeeder::business();
        $count = fn () => array_map(fn (string $t) => DB::table($t)->where('business_id', $b->id)->count(), ['chamber_places', 'chamber_serials', 'chamber_fees', 'vouchers', 'chamber_patients']);
        $n = $count();
        $this->assertSame([2, 0], [$n[0], $n[4]]);
        $this->assertGreaterThan(30, $n[1]);
        $this->seed(PlaceDemoSeeder::class);
        $this->assertSame($n, $count());
        $fees = collect(PlaceBook::of($b, '2027-01-01', '2027-01-31')['lines'])->firstWhere('key', 'fees');
        $this->assertSame((int) DB::table('chamber_fees')->where('business_id', $b->id)->sum('paid_paisa'), $fees['total']);
        $this->assertGreaterThan(0, min($fees['values']));
    }
}
