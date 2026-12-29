<?php

namespace App\Modules\HotelReports\Tests;

use App\Modules\HotelAgents\Support\Agents;
use App\Modules\HotelBills\Support\StayMoney;
use App\Modules\HotelReports\Support\Occupancy;
use App\Modules\HotelRooms\Support\Rooms;
use App\Modules\HotelStays\Tests\HotelSetup;
use App\Modules\Reports\Support\ReportPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

/** M69.06 Nights and income add up to the same however they are put together, and nobody without the key sees a sum. Added by hand (batch 41). */
class HotelReportsTest extends TestCase
{
    use HotelSetup;
    use RefreshDatabase;

    /** Four rooms from 20 December, 102 shut for three nights. 101: agent, two nights at 3,000, billed with 500 off; 102 and 201: in the house since yesterday; 201 later: booked only. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHotel();
        DB::table('hotel_rooms')->update(['created_at' => '2026-12-20 04:00:00']);
        Rooms::shut($this->rooms['102']->fresh(), '2026-12-29', '2026-12-31', 'Repair', $this->by);
        $agent = Agents::save($this->hotel, null, ['party_name' => 'Agent One', 'percent' => '10', 'base' => 'rooms', 'taker' => 'hotel', 'state' => 'open'], $this->by);
        $this->clock('2026-12-24 14:00');
        $left = $this->inHouse(['arrive_on' => '2026-12-24', 'leave_on' => '2026-12-26', 'agent_id' => (string) $agent->id]);
        StayMoney::charge($left, ['form_key' => (string) Str::uuid(), 'services' => [['kind' => 'laundry', 'name' => 'Laundry', 'qty' => '1', 'rate' => '300']]], $this->by);
        $this->clock('2026-12-26 11:00');
        StayMoney::checkOut($left, ['form_key' => (string) Str::uuid(), 'discount_type' => 'amount', 'discount_value' => '500', 'amount' => '5800'], $this->by);
        $this->clock('2026-12-28 14:00');
        $this->inHouse(['arrive_on' => '2026-12-28', 'leave_on' => '2026-12-29', 'rooms' => [$this->room('102')]]);
        $this->inHouse(['arrive_on' => '2026-12-28', 'leave_on' => '2026-12-31', 'rooms' => [$this->room('201')], 'adults' => 1]);
        $off = $this->stay(['arrive_on' => '2026-12-28', 'leave_on' => '2026-12-30', 'rooms' => [$this->room('301')], 'adults' => 1]);
        StayMoney::callOff($off, ['form_key' => (string) Str::uuid(), 'reason' => 'Ill'], $this->by);
        $this->clock('2026-12-29 11:00');
        $this->stay(['rooms' => [$this->room('301')], 'adults' => 1]);
    }

    private function period(string $from = '2026-12-20', string $to = '2026-12-29'): ReportPeriod
    {
        return ReportPeriod::make('custom', $from, $to);
    }

    private function clean(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertSame(0, preg_match('/(?<![\w.\/])(hotel_reports|reports|ui)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) preg_replace('/<script\b.*?<\/script>/su', '', (string) $page->getContent()), $m), $m[0] ?? '');

        return $page;
    }

    public function test_the_sums_are_the_same_by_day_month_kind_room_and_who_sent_them(): void
    {
        // Ten days, four rooms, one night shut (the 29th of 102). Slept: 2 + 1 + 2 (28 and 29).
        foreach (['day' => 10, 'month' => 1, 'type' => 3, 'room' => 4] as $by => $n) {
            $r = Occupancy::report($this->hotel, $this->period(), $by);
            $this->assertSame([$n, ['could' => 39, 'sold' => 5, 'income' => 1140000, 'all' => 5]], [count($r['rows']), $r['sums']], $by);
        }

        $r = Occupancy::report($this->hotel, $this->period(), 'source');
        $this->assertSame([5, 1140000, [3, 2]], [$r['sums']['sold'], $r['sums']['income'], array_column($r['rows'], 'sold')]);
        $this->assertSame(1140000, (int) DB::table('hotel_stay_nights as n')->join('hotel_stays as s', 's.id', '=', 'n.stay_id')->whereIn('s.state', ['in', 'out'])->whereNull('released_at')->whereBetween('night', ['2026-12-20', '2026-12-29'])->sum('price_paisa'));
        $this->assertSame(12.8, Occupancy::percent(5, 39));
        // One day alone: two of four taken on the 28th.
        $this->assertSame(['could' => 4, 'sold' => 2, 'income' => 420000, 'all' => 2], Occupancy::report($this->hotel, $this->period('2026-12-28', '2026-12-28'), 'day')['sums']);
        // Before there was a room there is nothing.
        $this->assertNull(Occupancy::report($this->hotel, $this->period('2026-11-01', '2026-11-30'), 'day')['sums']);
    }

    public function test_what_was_billed_is_read_from_the_ledger(): void
    {
        $books = Occupancy::books($this->hotel, $this->period());
        $this->assertSame(['rooms' => 550000, 'rest' => 30000, 'kept' => 0, 'commission' => 55000], $books);
        $ledger = (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('a.business_id', $this->hotel->id)->where('a.account_type', 'income')->whereNotNull('l.operation_id')->sum(DB::raw('l.credit - l.debit'));
        $this->assertSame([$ledger, $this->balance('5954')], [$books['rooms'] + $books['rest'] + $books['kept'], $books['commission']]);
    }

    public function test_pages_paper_english_and_who_sees_a_sum(): void
    {
        $url = fn (array $more = []) => route('panel.hotel_reports.index', $more + ['period' => 'custom', 'from' => '2026-12-20', 'to' => '2026-12-29']);

        foreach (Occupancy::BY as $by) {
            $this->clean($this->get($url(['by' => $by])))->assertSee('৳১১,৪০০.০০');
        }
        foreach (['pdf', 'xlsx', 'csv'] as $format) {
            $this->get($url(['by' => 'type', 'export' => $format]))->assertOk();
        }

        $this->only(['service.hotel.report.view', 'core.report.report.export']);
        $page = $this->clean($this->get($url(['by' => 'room'])))->assertSee('১২.৮%');
        $this->assertStringNotContainsString('৳', strip_tags((string) preg_replace('/<(script|style|header|aside)\b.*?<\/\1>/su', '', (string) $page->getContent())));
        $csv = $this->get($url(['by' => 'room', 'export' => 'csv']));
        $this->assertStringNotContainsString('1140', (string) ($csv->baseResponse instanceof StreamedResponse ? $csv->streamedContent() : $csv->getContent()));
        $html = strstr((string) $this->clean($this->withSession(['locale' => 'en'])->get($url(['by' => 'day'])))->getContent(), '<h1') ?: '';
        $html = str_replace([$this->hotel->name, '০১২৩৪৫৬৭৮৯', '০-৯'], '', (string) preg_replace('/<(script|style|header|aside|footer)\b.*?<\/\1>/su', '', $html));
        $this->assertSame(0, preg_match('/.{0,60}[ক-হ]+.{0,40}/u', $html, $m), $m[0] ?? '');
        $this->only(['service.hotel.bill.view']);
        $this->get($url())->assertForbidden();
    }
}
