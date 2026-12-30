<?php

namespace App\Modules\GarageBills\Tests;

use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\GarageBills\Database\Seeders\GarageDemoSeeder;
use App\Modules\GarageReports\Support\GarageBook;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Support\Access\CurrentBusiness;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M84 The demo garage: the rows, the books, and every page a person can reach from it. Added by hand (batch 47). */
class GarageDemoTest extends TestCase
{
    use PageWalk;
    use RefreshDatabase;

    private const TABLES = ['garage_vehicles', 'garage_jobs', 'garage_bills', 'garage_outside_parts', 'garage_mechanics', 'garage_warranties', 'garage_reminders', 'vouchers', 'parties', 'items'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2027-01-30 15:00', 'Asia/Dhaka')->utc());
        User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        $this->seed(GarageDemoSeeder::class);
    }

    public function test_the_demo_garage(): void
    {
        $b = GarageDemoSeeder::business();
        $count = fn () => array_combine(self::TABLES, array_map(fn (string $t) => DB::table($t)->where('business_id', $b->id)->count(), self::TABLES));
        $n = $count();
        $this->assertSame([6, 8, 3, 1, 2, 1, 1], array_slice(array_values($n), 0, 7));
        $steps = DB::table('garage_jobs')->where('business_id', $b->id)->orderBy('step')->pluck('step')->all();
        $this->assertSame(['delivered', 'delivered', 'delivered', 'ready', 'taken', 'waiting_parts', 'waiting_yes', 'working'], $steps);
        $this->seed(GarageDemoSeeder::class);
        $this->assertSame($n, $count());

        $sums = DB::table('ledger_lines')->where('business_id', $b->id)->selectRaw('sum(debit) as d, sum(credit) as c')->first();
        $this->assertSame((string) $sums->d, (string) $sums->c);
        $this->assertSame(['here' => 5, 'ready' => 1, 'late' => 1], array_replace(['here' => 0, 'ready' => 0, 'late' => 0], GarageBook::now($b, '2027-01-30')));

        DB::statement('truncate garage_jobs cascade');
        $this->seed(GarageDemoSeeder::class);
        $this->assertSame([$n['vouchers'], 0], [$count()['vouchers'], $count()['garage_jobs']]);
    }

    public function test_every_link_and_button_of_the_pages(): void
    {
        $b = GarageDemoSeeder::business();
        $of = fn (string $table, string $column = 'name') => DB::table($table)->where('business_id', $b->id)->whereNotNull($column)->pluck($column)->all();
        $names = collect(['VAT', 'SMS', 'HisabDali', 'A5', 'নমুনা গ্যারেজ', 'রহিম উদ্দিন', 'মূল দোকান', 'মূল গুদাম', '(বাইরে থেকে)', ...$of('parties'), ...$of('items'), ...$of('garage_vehicles', 'reg_no'), ...$of('garage_vehicles'), ...$of('garage_vehicles', 'model'), ...$of('garage_mechanics'), ...$of('garage_job_lines'), ...$of('garage_job_problems', 'words'), ...$of('garage_reminders', 'work'), ...$of('garage_jobs', 'wait_words')])->unique()->sortByDesc(fn (string $n) => mb_strlen($n))->values()->all();

        foreach (['bn', 'en'] as $locale) {
            $this->actingAs($b->owner)->withSession([CurrentBusiness::SESSION_KEY => $b->id]);
            $walk = $this->walkPages([route('panel.garage_bills.index'), route('panel.garage_bills.index', ['tab' => 'owed']), route('panel.garage_bills.index', ['tab' => 'all']), route('panel.garage_outside.index'), route('panel.garage_report.index'), ...array_map(fn (string $by) => route('panel.garage_report.index', ['by' => $by]), ['job', 'kind', 'work', 'mechanic'])], '#^/panel/garage_(bills|outside|report)(?!.*/(paper|draft))#', $locale, $names, 160);
            $this->assertSame([], $walk['faults']);
            $this->assertGreaterThan(10, $walk['pages']);
        }
    }

    public function test_odd_answers_break_no_page(): void
    {
        $b = GarageDemoSeeder::business();
        $this->actingAs($b->owner)->withSession([CurrentBusiness::SESSION_KEY => $b->id]);
        $job = (string) DB::table('garage_jobs')->where('step', 'ready')->value('id');
        $bill = (string) DB::table('garage_bills')->value('id');
        $this->assertSame([], $this->sendOddForms([route('panel.garage_bills.create', $job), route('panel.garage_bills.money', $job), route('panel.garage_outside.create'), route('panel.garage_outside.edit', DB::table('garage_outside_parts')->value('id')), route('panel.garage_bills.show', $bill)]));

        foreach (['tab', 'q', 'period', 'from', 'to', 'export', 'by', 'paper', 'job', 'line', 'owed', 'page'] as $key) {
            foreach ([route('panel.garage_bills.index'), route('panel.garage_outside.index'), route('panel.garage_outside.create'), route('panel.garage_report.index'), route('panel.garage_bills.paper', $bill), route('panel.garage_bills.draft', $job)] as $url) {
                $this->assertLessThan(500, $this->get($url.'?'.$key.'[]=x')->status(), $url.' '.$key);
                $this->assertLessThan(500, $this->get($url.'?'.$key.'=%27%25')->status(), $url.' '.$key);
            }
        }
    }
}
