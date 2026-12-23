<?php

namespace App\Modules\MarketPrices\Tests;

use App\Models\User;
use App\Modules\MarketPrices\Models\PriceMarket;
use App\Modules\MarketPrices\Support\PriceBook;
use App\Modules\MarketPrices\Support\Prices;
use App\Modules\MarketPrices\Support\PriceUnits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M29.01 What the board reads: units, the middle, areas, change and the line of days. */
class PriceBookTest extends TestCase
{
    use PriceTestSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPrices();
    }

    public function test_units_are_exact_both_ways(): void
    {
        // ৳1,255 a maund is ৳31.375 a kg.
        $milli = PriceUnits::toMilli(125500, 'maund');
        $this->assertSame(3137500, $milli);
        $this->assertSame(125500, PriceUnits::toPaisa($milli, 'maund'));
        $this->assertSame(3138, PriceUnits::toPaisa($milli, 'kg'));

        foreach (array_keys(PriceUnits::UNITS) as $unit) {
            foreach ([1, 3, 99, 12345, 1000000000] as $paisa) {
                $this->assertSame($paisa, PriceUnits::toPaisa(PriceUnits::toMilli($paisa, $unit), $unit));
            }
        }

        $this->assertSame(['kg', 'maund'], $this->potato->units());
        app()->setLocale('bn');
        $this->assertSame('প্রতি মণ ৳১,২০০ থেকে ৳১,২৫৫.৫০', PriceUnits::range(PriceUnits::toMilli(120000, 'maund'), PriceUnits::toMilli(125550, 'maund'), 'maund'));
    }

    public function test_the_nearest_area_with_a_price_is_taken(): void
    {
        [$savar, $dhaka] = [$this->upazilas['savar'], $this->upazilas['savar']->district_id];
        $this->assertNull(PriceBook::now($this->potato->id, $dhaka, $savar->id));

        $this->price('sherpur', 900);
        $now = PriceBook::now($this->potato->id, $dhaka, $savar->id);
        $this->assertSame('country', $now->area);

        $this->price('kaliakair', 1000);
        $this->assertSame('division', PriceBook::now($this->potato->id, $dhaka, $savar->id)->area);

        $this->price('dhamrai', 1100, 3);
        $now = PriceBook::now($this->potato->id, $dhaka, $savar->id);
        $this->assertSame(['district', 3, $this->day(3), true, 1, 1], [$now->area, $now->ageDays, $now->day, $now->checked, $now->markets, $now->reports]);

        $this->price('savar', 1200, 0, 1300);
        $now = PriceBook::now($this->potato->id, $dhaka, $savar->id);
        $this->assertSame(['upazila', 120000, 130000, 125000], [$now->area, PriceUnits::toPaisa($now->low, 'maund'), PriceUnits::toPaisa($now->high, 'maund'), PriceUnits::toPaisa($now->middle, 'maund')]);

        // Without an upazila the whole district: the middle of the two markets.
        $now = PriceBook::now($this->potato->id, $dhaka, null);
        $this->assertSame([2, 117500, $this->day(3), 0], [$now->markets, PriceUnits::toPaisa($now->middle, 'maund'), $now->fromDay, $now->ageDays]);
    }

    public function test_old_prices_and_those_too_far_apart_are_left_out(): void
    {
        $dhaka = $this->upazilas['savar']->district_id;
        $this->price('savar', 1000, 31);
        $this->assertNull(PriceBook::now($this->potato->id, $dhaka, null));

        $this->price('savar', 1000, 20);
        $this->price('dhamrai', 2000, 2);
        $now = PriceBook::now($this->potato->id, $dhaka, null);
        $this->assertSame([1, 200000], [$now->markets, PriceUnits::toPaisa($now->middle, 'maund')]);
    }

    public function test_checked_prices_come_before_those_of_people(): void
    {
        $this->price('savar', 1000, 2);
        $a = User::factory()->create();
        $this->tell($a, 1200);
        $now = PriceBook::now($this->potato->id, null, null);
        $this->assertFalse($now->checked);
        $this->assertSame(120000, PriceUnits::toPaisa($now->middle, 'maund'));

        $this->price('savar', 1100);
        $now = PriceBook::now($this->potato->id, null, null);
        $this->assertSame([true, 110000, 1], [$now->checked, PriceUnits::toPaisa($now->middle, 'maund'), $now->reports]);
    }

    public function test_wholesale_before_retail_and_only_the_usual_grade(): void
    {
        $dhaka = $this->upazilas['savar']->district_id;
        $this->price('savar', 1600, kind: 'retail');
        $this->price('dhamrai', 1000, 1);
        Prices::put($this->markets['savar'], $this->potato, 'wholesale', $this->day(), 500000, null, null, 'admin', null, 'বড়');
        // The usual grade by its name is the same as no grade.
        $this->assertSame('', Prices::put($this->markets['dhamrai'], $this->potato, 'wholesale', $this->day(2), 100000, null, null, 'admin', null, 'মাঝারি')->grade);

        $now = PriceBook::now($this->potato->id, $dhaka, $this->upazilas['savar']->id);
        $this->assertSame(['wholesale', 'district'], [$now->kind, $now->area]);
        $this->assertSame('retail', PriceBook::now($this->potato->id, $dhaka, $this->upazilas['savar']->id, 'retail')->kind);
    }

    public function test_many_subjects_take_a_few_queries_and_changes_compare_the_same_markets(): void
    {
        $dhaka = $this->upazilas['savar']->district_id;
        $this->price('savar', 1000, 30);
        $this->price('savar', 1100, 7);
        $this->price('savar', 1200, 1);
        $this->price('savar', 1210);
        $this->price('dhamrai', 3000);
        $this->price('savar', 40, 0, subject: $this->egg);

        DB::enableQueryLog();
        $nows = PriceBook::nowMany([$this->potato->id, $this->egg->id], $dhaka, null);
        $this->assertLessThanOrEqual(3, count(DB::getQueryLog()));
        $this->assertSame([$this->potato->id, $this->egg->id], array_keys($nows));
        DB::flushQueryLog();
        $changes = PriceBook::changes($nows);
        $this->assertLessThanOrEqual(2, count(DB::getQueryLog()));
        DB::disableQueryLog();

        $of = $changes[$this->potato->id];
        $this->assertSame([$this->day(1), 0.8], [$of[1]['day'], $of[1]['percent']]);
        $this->assertSame([110000, 121000, 10.0], [PriceUnits::toPaisa($of[7]['was'], 'maund'), PriceUnits::toPaisa($of[7]['now'], 'maund'), $of[7]['percent']]);
        $this->assertSame(21.0, $of[30]['percent']);
        $this->assertSame([1 => null, 7 => null, 30 => null], $changes[$this->egg->id]);
        $this->assertSame([], PriceBook::changes([]));
    }

    public function test_the_line_of_days_keeps_its_gaps_and_months_are_grouped(): void
    {
        $this->price('savar', 1000, 40);
        $this->price('savar', 1200, 3);
        $this->price('dhamrai', 1400, 3);
        $line = PriceBook::series($this->potato->id, $this->upazilas['savar']->district_id, $this->day(60), $this->day(), 'district');
        $this->assertSame([$this->day(40), $this->day(3)], array_column($line, 'day'));
        $this->assertSame([1, 2], array_column($line, 'markets'));
        $this->assertSame(130000, PriceUnits::toPaisa($line[1]['middle'], 'maund'));
        $this->assertCount(2, PriceBook::series($this->potato->id, $this->markets['savar']->id, $this->day(60), $this->day()));
        $this->assertSame(['2026-11', '2026-12'], array_keys(PriceBook::months($line)));

        // A closed market keeps its past, but is not a price of now.
        $this->markets['savar']->forceFill(['state' => PriceMarket::CLOSED])->save();
        $this->assertCount(2, PriceBook::series($this->potato->id, $this->markets['savar']->id, $this->day(60), $this->day()));
        $this->assertSame(1, PriceBook::now($this->potato->id, null, null)->markets);
    }

    public function test_markets_around_near_ones_first_then_the_dearest(): void
    {
        $this->price('savar', 1000);
        $this->price('dhamrai', 900);
        $this->price('kaliakair', 1500);
        $this->price('sherpur', 2000);
        $rows = PriceBook::markets($this->potato->id, $this->upazilas['savar']->district_id, $this->upazilas['savar']->id);
        $this->assertSame(['upazila', 'district', 'division'], array_map(fn ($r) => $r->near, $rows));
        $this->assertCount(4, PriceBook::markets($this->potato->id, null, null));

        $at = PriceBook::atMarkets([$this->potato->id], [$this->markets['sherpur']->id]);
        $this->assertSame([$this->potato->id.'|'.$this->markets['sherpur']->id.'|wholesale'], array_keys($at));
    }

    public function test_the_place_of_a_business(): void
    {
        $business = $this->signInOwner('farm')['business'];
        $this->assertSame(['upazila_id' => $this->upazilas['savar']->id, 'district_id' => $this->upazilas['savar']->district_id, 'division_id' => $this->markets['savar']->division_id], PriceBook::placeOf($business));
        $business->forceFill(['upazila' => 'নেই', 'district' => 'nowhere'])->save();
        $this->assertSame(['upazila_id' => null, 'district_id' => null, 'division_id' => null], PriceBook::placeOf($business));
    }
}
