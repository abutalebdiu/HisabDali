<?php

namespace App\Modules\VetVaccines\Tests;

use App\Models\User;
use App\Modules\VetVaccines\Database\Seeders\VetStoreDemo;
use App\Modules\VetVaccines\Support\Sells;
use App\Modules\VetVaccines\Support\SmsRules;
use App\Modules\VetVaccines\Support\Vaccines;
use App\Modules\VetVisits\Database\Seeders\VetDemoSeeder;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M78.03, M78.04 The medicine and vaccines of the demo clinic, once; and its pages with rows on them. Added by hand (batch 45). */
class StoreDemoTest extends TestCase
{
    use RefreshDatabase;
    use VetSetup;

    public function test_the_store_of_the_demo_clinic(): void
    {
        $this->setUpClinic();
        User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed(VetDemoSeeder::class);
        $b = VetDemoSeeder::business();
        $count = fn () => array_map(fn (string $t) => DB::table($t)->where('business_id', $b->id)->count(), ['feed_goods', 'vet_vaccines', 'vet_vaccine_kinds', 'vet_consents', 'lots', 'vouchers']);
        $n = $count();
        $this->assertSame([4, 8, 1, 1, 4], array_slice($n, 0, 5));
        VetStoreDemo::fill($b, (string) $b->owner_id);
        $this->assertSame($n, $count());
        $this->assertSame(['over' => 1, 'today' => 1, 'week' => 2], Vaccines::counts($b));
        $this->assertCount(1, Sells::waiting($b));
        $this->assertSame(0, SmsRules::of($b)['sms']);
        // One lot soon out of date.
        $this->assertSame(1, DB::table('lots')->where('business_id', $b->id)->whereBetween('expires_on', ['2027-01-20', '2027-02-20'])->count());

        $this->actingAs($b->owner)->withSession([CurrentBusiness::SESSION_KEY => $b->id]);
        foreach (['/panel', '/panel/vet_vaccines', '/panel/vet_vaccine_kinds', '/panel/feed_goods', '/panel/expiry_watch', '/panel/vet_report?period=this_month', '/panel/vet_report/farm?day=2027-01-14&week=1'] as $url) {
            $this->get($url)->assertOk();
        }
    }
}
