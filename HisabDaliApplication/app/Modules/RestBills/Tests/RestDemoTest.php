<?php

namespace App\Modules\RestBills\Tests;

use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\RestBills\Database\Seeders\RestDemoSeeder;
use App\Modules\RestDays\Support\DayBook;
use App\Modules\RestSettings\Support\RestSettings;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Support\Access\CurrentBusiness;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M82 The demo restaurant: twice the same, also after its tables were emptied, books that agree; every link and button of the pages of bills, settings and the day. Added by hand (batch 46). */
class RestDemoTest extends TestCase
{
    use PageWalk;
    use RefreshDatabase;

    private const TABLES = ['rest_dishes', 'rest_dish_sizes', 'rest_tables', 'rest_waiters', 'rest_orders', 'rest_bills', 'vouchers', 'parties'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2027-01-20 15:00', 'Asia/Dhaka')->utc());
        User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        $this->seed(RestDemoSeeder::class);
    }

    public function test_the_demo_restaurant(): void
    {
        $b = RestDemoSeeder::business();
        $count = fn () => array_combine(self::TABLES, array_map(fn (string $t) => DB::table($t)->where('business_id', $b->id)->count(), self::TABLES));
        $n = $count();
        // Twelve orders of the week, a parcel, one called off, two of today; one bill split.
        $this->assertSame([12, 6, 2, 16, 15], [$n['rest_dishes'], $n['rest_tables'], $n['rest_waiters'], $n['rest_orders'], $n['rest_bills']]);
        $this->assertSame([1, 1], [DB::table('rest_orders')->where('state', 'open')->count(), DB::table('rest_orders')->where('state', 'cancelled')->count()]);
        $this->assertSame([false, 0, 0], [RestSettings::answered($b), (int) DB::table('rest_bills')->sum('service_paisa'), (int) DB::table('rest_bills')->sum('vat_paisa')]);
        $this->seed(RestDemoSeeder::class);
        $this->assertSame($n, $count());

        $sums = DB::table('ledger_lines')->where('business_id', $b->id)->selectRaw('sum(debit) as d, sum(credit) as c')->first();
        $this->assertSame((string) $sums->d, (string) $sums->c);
        $this->assertSame(0, DB::table('item_costs')->where('business_id', $b->id)->where('qty_on_hand', '<', 0)->count());
        $left = (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $b->id)->whereIn('a.account_type', ['income', 'expense'])->selectRaw('sum(l.credit) - sum(l.debit) as n')->value('n');
        $this->assertSame($left, DayBook::total(DayBook::days($b, '2027-01-01', '2027-01-20'))['left']);

        DB::statement('truncate rest_sections cascade');
        $this->seed(RestDemoSeeder::class);
        $this->assertSame([$n['vouchers'], 0], [$count()['vouchers'], $count()['rest_dishes']]);
    }

    public function test_every_link_and_button_of_the_pages(): void
    {
        $b = RestDemoSeeder::business();
        $of = fn (string $table) => DB::table($table)->where('business_id', $b->id)->pluck('name')->all();
        $names = collect(['VAT', 'HisabDali', 'নমুনা ভাতের হোটেল', 'রহিম উদ্দিন', 'নিচতলা', 'দোতলা', 'গেস্ট চলে গেছেন (নমুনা)', 'মূল দোকান', '(হাফ)', ...$of('parties'), ...$of('items'), ...$of('rest_waiters'), ...$of('rest_sections'), ...$of('rest_dishes')])->unique()->sortByDesc(fn (string $n) => mb_strlen($n))->values()->all();

        foreach (['bn', 'en'] as $locale) {
            $this->actingAs($b->owner)->withSession([CurrentBusiness::SESSION_KEY => $b->id]);
            $walk = $this->walkPages([route('panel.rest_bills.index'), route('panel.rest_bills.index', ['day' => '2027-01-17']), route('panel.rest_day.index'), route('panel.rest_settings.edit')], '#^/panel/rest_(bills|day|settings)(?!.*/receipt)#', $locale, $names, 260);
            $this->assertSame([], $walk['faults']);
            $this->assertGreaterThan(8, $walk['pages']);
        }
    }

    public function test_odd_answers_break_no_page(): void
    {
        $b = RestDemoSeeder::business();
        $this->actingAs($b->owner)->withSession([CurrentBusiness::SESSION_KEY => $b->id]);
        $open = (string) DB::table('rest_orders')->where('state', 'open')->value('id');
        $this->assertSame([], $this->sendOddForms([route('panel.rest_bills.create', $open), route('panel.rest_bills.create', [$open, 'split' => 1]), route('panel.rest_settings.edit'), route('panel.rest_bills.show', DB::table('rest_bills')->value('id')), route('panel.rest_orders.create', ['kind' => 'parcel'])]));

        foreach (['day', 'q', 'period', 'from', 'to', 'export', 'split', 'paper', 'print'] as $key) {
            foreach ([route('panel.rest_bills.index'), route('panel.rest_bills.create', $open), route('panel.rest_day.index'), route('panel.rest_bills.receipt', DB::table('rest_bills')->value('id'))] as $url) {
                $this->get($url.'?'.$key.'[]=x')->assertOk();
                $this->assertLessThan(500, $this->get($url.'?'.$key.'=%27%25')->status());
            }
        }
    }
}
