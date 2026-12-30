<?php

namespace App\Modules\MedReturns\Tests;

use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\MedReturns\Database\Seeders\PharmacyDemoSeeder;
use App\Modules\MedReturns\Support\ReturnList;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Support\Access\CurrentBusiness;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M83 The demo pharmacy: twice the same, also after its tables were emptied, books that agree; every link and button of its pages. Added by hand (batch 46). */
class PharmacyDemoTest extends TestCase
{
    use PageWalk;
    use RefreshDatabase;

    private const TABLES = ['med_details', 'feed_goods', 'lots', 'med_returns', 'med_return_answers', 'company_terms', 'parties', 'vouchers'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2027-01-20 11:00', 'Asia/Dhaka')->utc());
        User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed([UnitSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        $this->seed(PharmacyDemoSeeder::class);
    }

    public function test_the_demo_pharmacy(): void
    {
        $b = PharmacyDemoSeeder::business();
        $count = fn () => array_combine(self::TABLES, array_map(fn (string $t) => DB::table($t)->where('business_id', $b->id)->count(), self::TABLES));
        $n = $count();
        $this->assertSame([12, 12, 2, 1, 2], [$n['med_details'], $n['feed_goods'], $n['med_returns'], $n['med_return_answers'], $n['company_terms']]);
        $this->seed(PharmacyDemoSeeder::class);
        $this->assertSame($n, $count());
        $sums = DB::table('ledger_lines')->where('business_id', $b->id)->selectRaw('sum(debit) as d, sum(credit) as c')->first();
        $this->assertSame((string) $sums->d, (string) $sums->c);
        $net = fn (array $codes) => (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $b->id)->whereIn('a.code', $codes)->selectRaw('coalesce(sum(l.debit - l.credit), 0) as n')->value('n');
        // The stock of the books is that of the goods; what waits for the company is the one paper without an answer.
        $this->assertSame((int) DB::table('item_costs')->where('business_id', $b->id)->sum('value_paisa'), $net(['1200', '1220']));
        $this->assertSame(1, ReturnList::query($b, 'waiting')->count());
        $this->assertSame((int) ReturnList::query($b, 'waiting')->with('lines')->first()->lines->sum('cost_paisa'), $net(['1195']));
        $this->assertGreaterThan(0, DB::table('lots')->where('business_id', $b->id)->where('expires_on', '<', '2027-01-20')->where('qty_balance', '>', 0)->count());

        DB::statement('truncate med_details, med_returns cascade');
        $this->seed(PharmacyDemoSeeder::class);
        $this->assertSame([$n['vouchers'], 0], [$count()['vouchers'], $count()['med_details']]);
    }

    public function test_every_link_and_button_of_the_pages(): void
    {
        $b = PharmacyDemoSeeder::business();
        $names = collect(['নমুনা', PharmacyDemoSeeder::BUSINESS, 'রহিম উদ্দিন', 'নমুনা ল্যাব', 'নমুনা প্রতিনিধি', 'নমুনা: মেয়াদ শেষের মাল বদলে দেওয়ার কথা আছে', 'তাক ১', 'তাক ২', 'তাক ৩', 'তাক 1', 'তাক 2', 'তাক 3',
            ...DB::table('parties')->where('business_id', $b->id)->pluck('name')->all(), ...DB::table('items')->where('business_id', $b->id)->pluck('name')->all(), ...DB::table('med_details')->where('business_id', $b->id)->pluck('brand')->all(), ...DB::table('med_details')->where('business_id', $b->id)->whereNotNull('generic')->pluck('generic')->all()])
            ->unique()->sortByDesc(fn (string $n) => mb_strlen($n))->values()->all();

        foreach (['bn', 'en'] as $locale) {
            $this->actingAs($b->owner)->withSession([CurrentBusiness::SESSION_KEY => $b->id]);
            $walk = $this->walkPages([route('panel.med_returns.index'), route('panel.med_returns.index', ['tab' => 'done']), route('panel.med_report.index', ['period' => 'this_month']), route('panel.licences.index')], '#^/panel/(med_returns|med_report|expiry_watch|company_dues|licences)#', $locale, $names, 200);
            $this->assertSame([], $walk['faults']);
            $this->assertGreaterThan(10, $walk['pages']);
        }
    }

    public function test_odd_answers_break_no_page(): void
    {
        $b = PharmacyDemoSeeder::business();
        $this->actingAs($b->owner)->withSession([CurrentBusiness::SESSION_KEY => $b->id]);
        $waits = ReturnList::query($b, 'waiting')->first();
        $this->assertSame([], $this->sendOddForms([route('panel.med_returns.create'), route('panel.med_returns.answer', $waits), route('panel.med_returns.show', $waits), route('panel.expiry_watch.days')]));

        foreach (['q', 'tab', 'company', 'lot', 'by', 'period', 'from'] as $key) {
            foreach (['panel.med_returns.index', 'panel.med_returns.create', 'panel.med_report.index'] as $route) {
                $this->get(route($route).'?'.$key.'[]=x')->assertOk();
                $this->get(route($route).'?'.$key.'=%27%25')->assertOk();
            }
        }
    }
}
