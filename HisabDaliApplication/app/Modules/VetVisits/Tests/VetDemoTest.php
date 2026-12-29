<?php

namespace App\Modules\VetVisits\Tests;

use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\VetVisits\Database\Seeders\VetDemoSeeder;
use App\Modules\VetVisits\Support\Visits;
use App\Support\Access\CurrentBusiness;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M78 The demo clinic: twice the same, also after its tables were emptied, books that agree; every link and button of its pages; the words go when the owner deletes the account. Added by hand (batch 45). */
class VetDemoTest extends TestCase
{
    use PageWalk;
    use RefreshDatabase;

    private const TABLES = ['vet_animals', 'vet_visits', 'vet_visit_animals', 'vet_fees', 'vet_bills', 'parties', 'vouchers'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2027-01-20 11:00', 'Asia/Dhaka')->utc());
        User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed([UnitSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        $this->seed(VetDemoSeeder::class);
    }

    public function test_the_demo_clinic(): void
    {
        $b = VetDemoSeeder::business();
        $count = fn () => array_combine(self::TABLES, array_map(fn (string $t) => DB::table($t)->where('business_id', $b->id)->count(), self::TABLES));
        $n = $count();
        $this->assertSame([10, 11, 7, 7], [$n['vet_animals'], $n['vet_visits'], $n['vet_fees'], $n['vet_bills']]);
        $this->seed(VetDemoSeeder::class);
        $this->assertSame($n, $count());
        $sums = DB::table('ledger_lines')->where('business_id', $b->id)->selectRaw('sum(debit) as d, sum(credit) as c')->first();
        $this->assertSame((string) $sums->d, (string) $sums->c);
        // The same cow within seven days: the fee for coming again.
        $this->assertSame(1, DB::table('vet_bill_lines')->where('business_id', $b->id)->where('kind', 'again')->count());

        DB::statement('truncate vet_animals, vet_fees cascade');
        $this->seed(VetDemoSeeder::class);
        $this->assertSame([$n['vouchers'], 0], [$count()['vouchers'], $count()['vet_animals']]);
    }

    public function test_every_link_and_button_of_the_pages(): void
    {
        $b = VetDemoSeeder::business();
        // The longest first, or a part of a name would be left over.
        $names = collect(['নমুনা', 'নমুনা পশু চিকিৎসালয়', 'রহিম উদ্দিন', 'লালি', 'কালু', 'টমি', 'মিনি', 'রাজা', 'সাদা গাই', 'ডা. নমুনা চিকিৎসক', 'নমুনা লেখা', 'ড্রেসিং (নমুনা)', 'ড্রেসিং', 'নমুনা-১২', ...DB::table('parties')->where('business_id', $b->id)->pluck('name')->all(), ...DB::table('items')->where('business_id', $b->id)->pluck('name')->all()])->sortByDesc(fn (string $n) => mb_strlen($n))->values()->all();

        foreach (['bn', 'en'] as $locale) {
            $this->actingAs($b->owner)->withSession([CurrentBusiness::SESSION_KEY => $b->id]);
            $walk = $this->walkPages([route('panel.vet_visits.index'), route('panel.vet_visits.bills', ['tab' => 'owed']), route('panel.vet_animals.index')], '#^/panel/vet_(animals|visits|fees)#', $locale, $names, 260);
            $this->assertSame([], $walk['faults']);
            $this->assertGreaterThan(10, $walk['pages']);
        }
    }

    public function test_odd_answers_break_no_page(): void
    {
        $b = VetDemoSeeder::business();
        $this->actingAs($b->owner)->withSession([CurrentBusiness::SESSION_KEY => $b->id]);
        [$here, $waits] = [DB::table('vet_visits')->where('state', 'here')->first(), DB::table('vet_visits')->where('state', 'done')->where('free', false)->whereNotIn('id', DB::table('vet_bills')->select('visit_id'))->value('id')];
        $this->assertSame([], $this->sendOddForms([route('panel.vet_animals.create'), route('panel.vet_animals.show', DB::table('vet_animals')->value('id')), route('panel.vet_fees.create'), route('panel.vet_visits.create', ['owner' => $here->party_id]), route('panel.vet_visits.edit', $here->id), route('panel.vet_visits.bill', $waits), route('panel.vet_visits.settings')]));

        foreach (['q', 'species', 'state', 'day', 'tab', 'owner', 'animal', 'party', 'after', 'kind'] as $key) {
            foreach (['panel.vet_animals.index', 'panel.vet_animals.create', 'panel.vet_visits.index', 'panel.vet_visits.create', 'panel.vet_visits.bills', 'panel.vet_fees.create'] as $route) {
                $this->get(route($route).'?'.$key.'[]=x')->assertOk();
                $this->get(route($route).'?'.$key.'=%27%25')->assertOk();
            }
        }
    }

    public function test_the_words_go_with_the_account_of_the_owner(): void
    {
        $b = VetDemoSeeder::business();
        Visits::forget((string) $b->owner_id);
        $this->assertGreaterThan(0, DB::table('vet_visits')->whereNotNull('found')->count());
        $b->forceFill(['status' => 'closed'])->save();
        Visits::forget((string) $b->owner_id);
        $this->assertSame([0, 0, 0, 0], [DB::table('vet_visits')->whereNotNull('found')->count(), DB::table('vet_animals')->whereNotNull('name')->count(), DB::table('vet_animals')->whereNotNull('note')->count(), DB::table('vet_visit_medicines')->count()]);
        $this->assertSame(7, DB::table('vet_bills')->count());
    }
}
