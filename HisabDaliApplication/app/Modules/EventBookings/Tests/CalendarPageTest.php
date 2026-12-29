<?php

namespace App\Modules\EventBookings\Tests;

use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventBookings\Support\Bookings;
use App\Modules\EventBookings\Support\Calendar;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M68.01 The month stays a small page with few queries, however many bookings there are, and a free place on it still opens its form; the nightly job goes on past a date it cannot free. Added by hand (batch 40). */
class CalendarPageTest extends TestCase
{
    use EventSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEvents();
    }

    public function test_a_full_month_is_a_small_page_with_the_same_few_queries(): void
    {
        $url = route('panel.event_bookings.index', ['month' => '2027-01']);
        $this->get($url)->assertOk();
        $queries = function () use ($url): array {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $page = $this->get($url)->assertOk();

            return [count(DB::getQueryLog()), (string) $page->getContent()];
        };
        $empty = $queries()[1];
        $this->booking(['event_on' => '2027-01-01', 'hall_id' => (string) $this->ground->id, 'packages' => []]);
        $few = $queries()[0];

        for ($i = 2; $i <= 20; $i++) {
            $this->booking(['event_on' => sprintf('2027-01-%02d', $i), 'hall_id' => (string) ($i % 2 ? $this->ground : $this->upper)->id, 'packages' => []]);
        }

        [$many, $full] = $queries();
        $this->assertSame($few, $many);
        $this->assertLessThan(32 * 1024, strlen((string) strstr($full, '<ol')));
        // The places alone, without the menu: 31 days, two halls, three shifts.
        $this->assertLessThan(32 * 1024, strlen((string) strstr($empty, '<ol')));
        $this->assertSame(31 * 6, substr_count($empty, '/create?at='));
        // A night takes the night and the whole day, not the noon.
        $this->assertSame(31 * 6 - 40, substr_count($full, '/create?at='));
        $this->assertSame(40, substr_count((string) strstr($full, '<ol'), 'class="b"'));
    }

    public function test_a_free_place_of_the_month_opens_the_form_with_day_hall_and_shift(): void
    {
        $at = Calendar::at(CarbonImmutable::parse('2027-01-14'), $this->upper, $this->noon);
        $this->get(route('panel.event_bookings.index', ['month' => '2027-01']))->assertOk()->assertSee('/create?at='.$at, false);
        $this->assertSame(['day' => '2027-01-14', 'hall' => (string) $this->upper->id, 'shift' => (string) $this->noon->id], Calendar::place($this->centre, $at));

        $html = (string) $this->get(route('panel.event_bookings.create', ['at' => $at]))->assertOk()->assertSee('2027-01-14')->getContent();
        $this->assertMatchesRegularExpression('/value="'.$this->upper->id.'"\s+selected/', $html);
        $this->assertMatchesRegularExpression('/value="'.$this->noon->id.'"\s+selected/', $html);

        // Not ours, or nonsense: an empty form, no fault.
        $this->assertSame(['day' => '2027-01-14'], Calendar::place($this->centre, '2027-01-14.zzzzzz.000000') + Calendar::place($this->centre, '2027-01-14.000000.000000'));
        $this->get(route('panel.event_bookings.create', ['at' => '2027-99-99.000000.000000']))->assertOk()->assertDontSee('2027-99-99');
        $this->get('/panel/event_bookings/create?at[]=1')->assertOk();
    }

    public function test_a_date_that_cannot_be_freed_does_not_keep_the_others(): void
    {
        [$first, $second] = [$this->booking(['hold' => true, 'held_until' => '2027-01-05']), $this->booking(['hold' => true, 'held_until' => '2027-01-05', 'event_on' => '2027-02-13'])];
        // Something is wrong with the older one.
        DB::table('operations')->where('id', $first->operation_id)->update(['status' => 'completed']);
        $this->clock('2027-01-06 00:20');

        $this->assertSame(1, Bookings::releaseOver());
        $this->assertSame([EventBooking::HELD, EventBooking::CANCELLED], [$first->fresh()->state, $second->fresh()->state]);
    }
}
