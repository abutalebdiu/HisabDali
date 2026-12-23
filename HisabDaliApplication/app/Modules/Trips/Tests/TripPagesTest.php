<?php

namespace App\Modules\Trips\Tests;

use App\Models\AuditLog;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Trips\Database\Seeders\TripDemoSeeder;
use App\Modules\Trips\Models\Trip;
use App\Modules\Trips\Support\Cards\TripsCard;
use App\Modules\Trips\Support\TripDues;
use App\Modules\Trips\Support\TripList;
use App\Modules\Trips\Support\TripLook;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M39.04 The pages of trips: customers who owe, one bill, the report with its files, papers, words in both languages. Added by hand (batch 24). */
class TripPagesTest extends TestCase
{
    use RefreshDatabase, TripTestSetup;

    public function test_one_sum_pays_the_oldest_trips_first(): void
    {
        $this->ready();
        $karim = $this->customer('করিম ট্রেডার্স');
        $trips = [];
        foreach (['2026-12-01' => '1000', '2026-12-10' => '2000.50', '2026-12-20' => '3000'] as $day => $rate) {
            $trip = $this->trip(['from_on' => $day, 'load' => $this->loadForm(['party_id' => (string) $karim->getKey(), 'name' => '', 'rate' => $rate])]);
            $this->finish($trip, ['day' => $day]);
            $trips[] = $trip;
        }
        $this->get(route('panel.trips.customers'))->assertOk()->assertSee('করিম ট্রেডার্স')->assertSee('৳৬,০০০.৫০')->assertSee('২২ দিন');
        $page = $this->get(route('panel.trips.customer', $karim))->assertOk()->assertSee('৬০০০.৫০');
        $loads = fn () => TripDues::loads((string) $this->business->getKey(), (string) $karim->getKey(), true);
        $this->assertCount(3, $loads());

        $form = $this->moneyForm('২,৫০০');
        $this->post(route('panel.trips.take', $karim), $this->moneyForm('6000.51'))->assertSessionHasErrors('amount');
        $this->post(route('panel.trips.take', $karim), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.trips.take', $karim), $form)->assertSessionHasNoErrors();
        $this->assertSame([0, 50050, 300000], array_map(fn ($t) => $this->money($t)['owed'], $trips));
        $this->assertSame([250000, 350050], [$this->book('1010'), $this->book('1100', null, (string) $karim->getKey())]);

        // Only the one that is ticked.
        $last = (string) $trips[2]->loads()->value('id');
        $this->post(route('panel.trips.take', $karim), $this->moneyForm('3000.01', ['loads' => [$last]]))->assertSessionHasErrors('amount');
        $this->post(route('panel.trips.take', $karim), $this->moneyForm('3000', ['loads' => [$last]]))->assertSessionHasNoErrors();
        $this->assertSame([0, 50050, 0], array_map(fn ($t) => $this->money($t)['owed'], $trips));
        $this->assertCount(1, $loads());

        // One bill: what is open, or what is ticked.
        $this->get(route('panel.trips.bill', $karim))->assertOk()->assertSee('৳২,০০০.৫০')->assertSee('৳৫০০.৫০')->assertDontSee('৳৩,০০০.০০');
        $this->post(route('panel.trips.bill.pick', $karim), ['loads' => [$last]])->assertRedirect(route('panel.trips.bill', [$karim, 'loads' => [$last]]));
        $this->get(route('panel.trips.bill', [$karim, 'loads' => [$last], 'paper' => 'thermal80']))->assertOk()->assertSee('৳৩,০০০.০০')->assertDontSee('৳২,০০০.৫০');
        $this->get(route('panel.trips.customer', [$karim, 'show' => 'all']))->assertOk()->assertSee('সব টাকা পাওয়া গেছে');

        // Loads of somebody else are not paid by this.
        $salam = $this->customer('সালাম');
        $this->post(route('panel.trips.take', $salam), $this->moneyForm('10', ['loads' => [(string) $trips[1]->loads()->value('id')]]))->assertSessionHasErrors('amount');
        $this->get(route('panel.trips.bill', $salam))->assertRedirect(route('panel.trips.customer', $salam));
        // Everything else he owes is said next to it.
        CategoryVouchers::record($this->business, 'income', ['voucher_date' => self::DAY, 'party_id' => (string) $karim->getKey(), 'lines' => [['account_id' => $this->account('4090'), 'amount_paisa' => 10000]]], (string) $this->user->getKey());
        $this->get(route('panel.trips.customer', $karim))->assertSee('৳৬০০.৫০');
    }

    public function test_the_report_adds_up_and_goes_to_paper_and_excel(): void
    {
        $this->ready();
        $second = $this->vehicle('ঢাকা মেট্রো-ট ১১-১১১২');
        foreach ([['from_on' => '2026-12-02', 'odometer_out' => '100'], ['from_on' => '2026-12-05', 'odometer_out' => '300'], ['from_on' => '2026-12-06', 'asset_id' => (string) $second->getKey(), 'route_to' => 'সিলেট'], ['from_on' => '2026-11-20', 'asset_id' => (string) $second->getKey()]] as $i => $more) {
            $trip = $this->trip($more + ['load' => $this->loadForm(['rate' => (string) (1000 * ($i + 1)), 'weight_loaded' => '5'])]);
            $this->post(route('panel.trips.costs', $trip), $this->costForm(['fuel' => (string) (1500 + $i)], ['day' => $more['from_on']]))->assertSessionHasNoErrors();
            $this->finish($trip, ['day' => $more['from_on'], 'odometer_in' => isset($more['odometer_out']) ? (string) ((int) $more['odometer_out'] + 100) : '']);
        }
        $id = (string) $this->business->getKey();
        $month = ReportPeriod::make('this_month');
        $report = TripList::report($id, $month, 'vehicle', []);
        // 1000 + 2000 less 1500 + 1501; 3000 less 1502.
        $this->assertSame([[149800, 1, null], [-100, 2, -1]], array_map(fn ($r) => [$r['profit'], $r['trips'], $r['per_km']], $report['rows']));
        $this->assertSame([600000, 450300, 149700, 600000, 15.0], [$report['sums']['income'], $report['sums']['cost'], $report['sums']['profit'], $report['sums']['owed'], $report['sums']['tons']]);
        $this->assertSame([3, 2, 1], [count(TripList::report($id, $month, 'trip', [])['rows']), count(TripList::report($id, $month, 'route', [])['rows']), count(TripList::report($id, $month, 'trip', ['asset' => (string) $second->getKey()])['rows'])]);

        $this->get(route('panel.trips.report'))->assertOk()->assertSee('ঢাকা মেট্রো-ট ১১-১১১২')->assertSee('−৳১.০০')->assertSee('৳১,৪৯৭.০০');
        $this->get(route('panel.trips.report', ['by' => 'trip', 'vehicle' => (string) $second->getKey()]))->assertOk()->assertSee('সিলেট');
        $csv = $this->get(route('panel.trips.report', ['export' => 'csv']))->assertOk()->getContent();
        $this->assertStringContainsString('-1.00', $csv);
        $this->assertStringContainsString('1497.00', $csv);
        $this->get(route('panel.trips.report', ['export' => 'xlsx', 'by' => 'trip']))->assertOk();
        $this->get(route('panel.trips.report', ['export' => 'pdf', 'by' => 'driver']))->assertOk()->assertSee('রহিম');
        $this->assertSame(3, AuditLog::query()->where('event', 'transport.trip.profit.exported')->count());
        $this->get(route('panel.reports.index'))->assertOk()->assertSee(route('panel.trips.report'));

        // This trip next to the others of the vehicle and of the route.
        $trip = Trip::query()->where('from_on', '2026-12-05')->with('loads')->sole();
        $look = TripLook::of($trip, $this->money($trip));
        $this->assertSame([100.0, 5.0, 499, 9980], [$look['km'], $look['tons'], $look['per_km'], $look['per_ton']]);
        $this->assertSame([['trips' => 1, 'profit' => -50000, 'per_km' => -500], 2, 99850], [$look['vehicle'], $look['route']['trips'], $look['route']['profit']]);
        $this->get(route('panel.trips.show', $trip))->assertSee('এবার ৳৯৯৯.০০ বেশি');

        $card = (new TripsCard)->card($this->business, $this->user, $month, true);
        $this->assertSame(['০', '৳১,৪৯৭.০০', '৳১০,০০০.০০'], array_column($card['figures'], 'value'));
        $this->get(route('panel.home'))->assertOk();
    }

    public function test_the_list_finds_and_the_challan_hides_prices_until_asked(): void
    {
        $this->ready();
        $trip = $this->trip(['started' => '1', 'load' => $this->loadForm(['challan_no' => 'SKT-99', 'mobile' => '01711223344', 'weight_loaded' => '12.5', 'note' => '২৫০ বস্তা'])]);
        $far = $this->trip(['route_from' => 'Khulna', 'route_to' => 'Jashore']);
        foreach (['skt-99', 'করিম', 'চাল', 'চট্টগ্রাম', Display::digits(substr($trip->code(), -4))] as $word) {
            $this->get(route('panel.trips.index', ['q' => $word]))->assertOk()->assertSee(route('panel.trips.show', $trip));
        }
        $this->get(route('panel.trips.index', ['q' => 'KHULNA']))->assertSee(route('panel.trips.show', $far))->assertDontSee(route('panel.trips.show', $trip));
        $this->get(route('panel.trips.index', ['state' => 'active']))->assertSee(route('panel.trips.show', $trip))->assertDontSee(route('panel.trips.show', $far));

        $url = fn (array $q = []) => route('panel.trips.loads.challan', [$trip, $trip->loads()->sole()] + $q);
        $this->get($url())->assertOk()->assertSee('SKT-৯৯')->assertSee('করিম ট্রেডার্স')->assertSee('১২.৫ টন')->assertSee('২৫০ বস্তা')->assertSee('রহিম')->assertDontSee('৪৫,০০০')->assertDontSee('1711223344')->assertDontSee('১৭১১২২৩৩৪৪');
        $this->get($url(['prices' => 1, 'paper' => 'thermal80']))->assertOk()->assertSee('৪৫,০০০');
    }

    public function test_every_page_has_its_words_in_both_languages(): void
    {
        $this->ready();
        $this->get(route('panel.trips.index'))->assertOk()->assertSee('এখনো কোনো ট্রিপ লেখা হয়নি');
        $latin = ['driver_id' => (string) $this->makeDriver('Rahim')->getKey(), 'asset_id' => (string) $this->vehicle('DHAKA-TA-11-1113')->getKey(), 'route_from' => 'Dhaka', 'route_to' => 'Khulna'];
        $load = $this->loadForm(['name' => 'Karim Traders', 'goods' => 'rice', 'weight_loaded' => '10', 'rate' => '1000', 'rate_unit' => 'ton', 'weigh_by' => 'unloaded']);
        $road = $this->trip($latin + ['started' => '1', 'odometer_out' => '10', 'helper' => 'Sumon', 'load' => $load, 'road_amount' => '100', 'road_account_id' => $this->account('1010'), 'road_key' => (string) Str::uuid()]);
        $over = $this->trip($latin + ['from_on' => '2026-12-20', 'load' => ['key' => null] + $load]);
        $bus = $this->trip($latin + ['kind' => 'fare', 'started' => '1']);
        $this->post(route('panel.trips.fares', $bus), ['day' => self::DAY, 'account_id' => $this->account('1010'), 'key' => (string) Str::uuid(), 'label' => 'counter', 'tickets' => '3', 'fare' => '10'])->assertSessionHasNoErrors();
        $one = $over->loads()->sole();
        $this->post(route('panel.trips.loads.receive', [$over, $one]), $this->moneyForm('500'))->assertSessionHasNoErrors();
        $this->finish($over, ['odometer_in' => '', 'weights' => [(string) $one->id => '9.5']]);
        $this->post(route('panel.trips.loads.reduce', [$over, $one]), $this->moneyForm('10', ['why' => 'short']))->assertSessionHasNoErrors();
        DB::table('trip_entries')->update(['label' => DB::raw("case when kind = 'fare' then 'counter' end")]);
        $party = $one->party;

        $urls = [route('panel.trips.index'), route('panel.trips.create'), route('panel.trips.create', ['customer' => $party->id]), route('panel.trips.edit', $road), route('panel.trips.show', $road), route('panel.trips.show', $over), route('panel.trips.show', $bus), route('panel.trips.loads.edit', [$road, $road->loads()->sole()]),
            route('panel.trips.loads.challan', [$over, $one, 'prices' => 1]), route('panel.trips.customers'), route('panel.trips.customer', $party), route('panel.trips.bill', $party), route('panel.trips.report'), route('panel.trips.report', ['by' => 'trip'])];

        foreach (['bn', 'en'] as $lang) {
            foreach ($urls as $url) {
                $html = (string) $this->withSession(['locale' => $lang])->get($url)->assertOk()->getContent();
                $html = preg_replace(['/<script.*?<\/script>/s', '/<style.*?<\/style>/s', '/(href|action|formaction)="[^"]*"/'], '', $html);
                $this->assertDoesNotMatchRegularExpression('/\b(trips|vehicles|ui|reports|vouchers)\.[a-z_]+/', $html, $lang.' '.$url);
                $this->assertDoesNotMatchRegularExpression('/@(if|elseif|else|endif|include|foreach|endforeach|class|php|allowed|endallowed)\b/', $html, $lang.' '.$url);

                if ($lang === 'en' && preg_match('/<main.*?<\/main>/s', $html, $main) === 1) {
                    // But for names people wrote and the notes in the books, which are in Bangla.
                    $left = str_replace(['৳', 'পরীক্ষার দোকান', '০-৯', '০১৭১২৩৪৫৬৭৮', 'ঢাকা মেট্রো-ট ১১-১১১১', 'রহিম', 'পথের খরচ, ট্রিপ'], '', $main[0]);
                    $this->assertSame([], preg_match_all('/.{0,40}[\x{0980}-\x{09FF}]+.{0,40}/u', $left, $found) > 0 ? $found[0] : [], $url);
                }
            }
        }
    }

    public function test_many_trips_take_no_more_queries_than_few(): void
    {
        $this->ready();
        $add = function (int $count) {
            for ($i = 0; $i < $count; $i++) {
                $trip = $this->trip(['load' => $this->loadForm(['name' => 'ক্রেতা '.chr(65 + random_int(0, 25)).Str::random(4)])]);
                $this->finish($trip);
            }
        };
        $count = function () {
            $out = [];
            foreach (['panel.trips.index', 'panel.trips.customers', 'panel.trips.report'] as $route) {
                $this->get(route($route))->assertOk();
                DB::enableQueryLog();
                DB::flushQueryLog();
                $this->get(route($route))->assertOk();
                $out[] = count(DB::getQueryLog());
                DB::disableQueryLog();
            }

            return $out;
        };
        $add(2);
        $few = $count();
        $add(6);
        foreach ($count() as $i => $n) {
            $this->assertEqualsWithDelta($few[$i], $n, 1);
        }
    }

    public function test_a_copy_of_the_business_has_its_trips_without_keys_of_forms(): void
    {
        $this->ready();
        $sets = collect(ExportSets::business(CurrentBusiness::get())['sets'])->keyBy('key');
        foreach (['trips', 'trip_loads', 'trip_entries'] as $table) {
            $this->assertSame([['form_key'], 'transport.trip'], [$sets[$table]['drop'], $sets[$table]['module']]);
        }
    }

    public function test_the_demo_data_can_be_made_twice(): void
    {
        $this->ready();
        TripDemoSeeder::fill($this->business);
        TripDemoSeeder::fill($this->business->fresh());
        $trips = Trip::query()->orderBy('from_on')->get();
        $this->assertSame(['completed', 'completed', 'active'], $trips->pluck('state')->all());
        // 9,000 less 3,700; 3,750 + 5,500 less 1,400 and 2,800 with 200 still with the driver; the last has cost nothing yet.
        $this->assertSame([530000, 505000, 0], $trips->map(fn (Trip $t) => $this->money($t)['profit'])->all());
        $this->assertSame([0, 925000, 0, 20000 + 250000], [...$trips->map(fn (Trip $t) => $this->money($t)['owed'])->all(), $this->book('1130')]);
        $this->assertBalanced();
        $this->get(route('panel.trips.index'))->assertOk()->assertSee('কুমিল্লা');
    }

    public function test_the_tables_can_go_and_come_back_with_rows_in_them(): void
    {
        $this->ready();
        $this->finish($this->trip(['odometer_out' => '10', 'load' => $this->loadForm()]));
        $migration = require base_path('app/Modules/Trips/Database/Migrations/2026_12_29_107000_create_trips_tables.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('trips'));
        $migration->up();
        $this->assertSame(0, Trip::query()->count());
        $this->get(route('panel.trips.index'))->assertOk();
    }
}
