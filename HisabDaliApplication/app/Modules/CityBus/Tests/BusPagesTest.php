<?php

namespace App\Modules\CityBus\Tests;

use App\Models\Voucher;
use App\Modules\CityBus\Models\BusSheet;
use App\Modules\CityBus\Support\BusReport;
use App\Modules\CityBus\Support\BusSettings;
use App\Modules\CityBus\Support\BusWatch;
use App\Modules\DailyDeposits\Support\DayBook;
use App\Modules\DailyDeposits\Support\Targets;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M40.03 Every page in both languages, the report, the notice, rights, and the data of another business. Added by hand (batch 26). */
class BusPagesTest extends TestCase
{
    use BusSetup, RefreshDatabase;

    public function test_every_page_opens_in_both_languages_with_all_its_words(): void
    {
        $route = $this->busRoute();
        $closed = $this->sheet(['handed' => '8500', 'diff_ok' => '1']);
        $draft = $this->sheet(['day' => '2026-12-20', 'action' => 'draft']);
        $this->post(route('panel.bus_sheets.rounds.store', $draft), ['key' => (string) Str::uuid(), 'route_id' => (string) $route->id, 'fares' => [['name' => 'পুরো পথ', 'price' => '30', 'count' => '4']]])->assertSessionHasNoErrors();
        $this->terms(['হাসান' => 3333], more: ['fee_kind' => 'percent', 'fee_bp' => 500, 'note' => 'চুক্তি']);
        $this->dayOf('2026-12-05', 1000);
        $share = $this->shareOut('2026-12-01', '2026-12-10');
        $owner = Party::query()->where('name', 'হাসান')->first();
        $pages = [
            route('panel.bus_sheets.index'), route('panel.bus_sheets.index', ['day' => '2026-12-21']), route('panel.bus_sheets.index', ['day' => 'x']), route('panel.bus_sheets.create'), route('panel.bus_sheets.create', ['vehicle' => $this->bus->id]), route('panel.bus_sheets.show', $closed), route('panel.bus_sheets.show', $draft),
            route('panel.bus_sheets.settings'), ...array_map(fn ($by) => route('panel.bus_sheets.report', ['by' => $by]), BusReport::BY), route('panel.bus_routes.index'), route('panel.bus_routes.create'), route('panel.bus_routes.edit', $route), route('panel.bus_owners.index'),
            route('panel.bus_owners.terms', $this->bus), route('panel.bus_owners.show', $owner), route('panel.bus_owners.show', [$owner, 'print' => 'a4']), route('panel.bus_shares.preview', $this->bus), route('panel.bus_shares.preview', $this->cng), route('panel.bus_shares.show', $share),
            route('panel.vouchers.show', $closed->voucher), route('panel.daily_deposits.index', ['day' => '2026-12-21']), route('panel.vehicle_costs.vehicle', $this->bus),
        ];

        foreach (['en', 'bn'] as $locale) {
            foreach ($pages as $page) {
                $html = $this->withSession(['locale' => $locale])->get($page)->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/\b(city_bus|bus_shares|bus_routes)\.[a-z_]+/', preg_replace('/(href|action|src|data-[a-z-]+)="[^"]*"/', '', $html), $page.' '.$locale);
            }
        }
    }

    public function test_the_page_of_a_business_without_a_bus(): void
    {
        [$user, $business] = $this->owner();
        $this->user = $user;
        $this->modules($business);
        $this->get(route('panel.bus_sheets.index'))->assertOk()->assertSee('এখনো কোনো বাস যোগ করা হয়নি');
        $this->get(route('panel.bus_sheets.create'))->assertOk();
        $this->get(route('panel.bus_owners.index'))->assertOk();
        $this->get(route('panel.bus_sheets.report'))->assertOk();
    }

    public function test_the_report_counts_rounds_seats_and_what_did_not_add_up(): void
    {
        DB::table('vehicle_details')->updateOrInsert(['id' => $this->bus->id], ['business_id' => $this->business->id, 'seats' => 40]);
        $this->sheet(['day' => '2026-12-10', 'rounds' => '4', 'count' => '320', 'handed' => '8700', 'diff_ok' => '1']);
        $this->sheet(['day' => '2026-12-11', 'rounds' => '2', 'count' => '80', 'handed' => '8900', 'diff_ok' => '1']);
        $this->sheet(['day' => '2026-12-12', 'rounds' => '', 'count' => '']);
        $this->post(route('panel.bus_sheets.stood'), ['key' => (string) Str::uuid(), 'asset_id' => (string) $this->bus->id, 'day' => '2026-12-14', 'shift' => 'full', 'stood_reason' => 'strike'])->assertSessionHasNoErrors();
        $period = ReportPeriod::make('custom', '2026-12-01', '2026-12-15');
        $row = BusReport::of($this->business, $period, 'bus', null)['rows'][0];
        $this->assertSame([3, 6, 400, 3000000, 10000, 10000, 1], [$row['days'], $row['rounds'], $row['count'], $row['tickets'], $row['short'], $row['over'], $row['short_days']]);
        $cells = BusReport::cells($row);
        $this->assertSame(['৳৩,৩৩৩.৩৩', '১.৬৭'], [$cells['per_round'], $cells['per_seat']]);

        $who = BusReport::of($this->business, $period, 'conductor', null)['rows'][0];
        $this->assertSame(['সোহেল', 10000], [$who['name'], $who['short']]);
        // Days between the first sheet and yesterday without a word are there too.
        $stood = BusReport::of($this->business, $period, 'stood', (string) $this->bus->id)['rows'];
        $this->assertSame(['2026-12-15', '2026-12-14', '2026-12-13'], array_column($stood, 'at'));
        $this->assertSame([null, 'ধর্মঘট বা রাস্তা বন্ধ', null], [$stood[0]['sheet'], $stood[1]['why'], $stood[2]['sheet']]);

        foreach (BusReport::BY as $by) {
            $this->get(route('panel.bus_sheets.report', ['by' => $by, 'period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-15', 'export' => 'csv']))->assertOk();
        }
    }

    public function test_tickets_by_route(): void
    {
        $a = $this->busRoute();
        $b = $this->busRoute(['name' => '৩ নম্বর']);
        $sheet = $this->sheet(['action' => 'draft', 'sum' => '500', 'handed' => '']);

        foreach ([[$a, 10], [$a, 20], [$b, 5]] as [$route, $count]) {
            $this->post(route('panel.bus_sheets.rounds.store', $sheet), ['key' => (string) Str::uuid(), 'route_id' => (string) $route->id, 'fares' => [['name' => 'পুরো পথ', 'price' => '30', 'count' => (string) $count]]])->assertSessionHasNoErrors();
        }

        $this->put(route('panel.bus_sheets.update', $sheet), $this->sheetForm(['sum' => '500', 'costs' => [], 'handed' => '1550']))->assertSessionHasNoErrors();
        $report = BusReport::of($this->business, ReportPeriod::make('custom', '2026-12-01', '2026-12-22'), 'route', null);
        $this->assertSame([['৮ নম্বর', 2, 30, 90000], ['রুট লেখা নেই', 0, 0, 50000], ['৩ নম্বর', 1, 5, 15000]], array_map(fn ($r) => [$r['name'], $r['rounds'], $r['count'], $r['tickets']], $report['rows']));
        $this->assertSame(155000, $report['sums']['tickets']);
        $this->delete(route('panel.bus_routes.destroy', $a))->assertSessionHas('error');
    }

    public function test_one_notice_when_a_running_bus_has_no_sheet_for_yesterday(): void
    {
        $count = fn () => Notification::query()->where('type', 'bus.sheet_missing')->where('channel', Notification::IN_APP)->count();
        BusWatch::run();
        $this->assertSame(0, $count()); // no sheet ever: not a bus that is written about
        $this->sheet(['day' => '2026-12-19']);
        $this->clockAt('2026-12-22 08:00');
        BusWatch::run();
        $this->assertSame(0, $count());
        $this->clockAt('2026-12-22 10:20');
        BusWatch::run();
        BusWatch::run();
        $this->assertSame(1, $count());
        $this->assertStringContainsString('৫৫৫৫', (string) Notification::query()->where('type', 'bus.sheet_missing')->where('channel', Notification::IN_APP)->firstOrFail()->body);
        $this->get(route('panel.bus_sheets.index'))->assertOk()->assertSee('গতকাল');

        // The day after it is written, or switched off, nobody is told.
        $this->clockAt('2026-12-23 11:00');
        $this->sheet(['day' => '2026-12-22']);
        BusWatch::run();
        $this->clockAt('2026-12-24 11:00');
        $this->put(route('panel.bus_sheets.settings.save'), ['back_days' => '১৫', 'notice' => '0', 'notice_hour' => '১০'])->assertSessionHasNoErrors();
        $this->assertSame(['back_days' => 15, 'notice' => 0, 'notice_hour' => 10], BusSettings::of($this->business->fresh()));
        BusWatch::run();
        $this->assertSame(1, $count());
    }

    public function test_a_sheet_and_a_daily_deposit_on_one_day_are_said_on_both_pages(): void
    {
        $driver = $this->licensed($this->business, 'কামাল');
        $duty = $this->duty($this->bus, $driver);
        Targets::set($this->business, [['asset_id' => (string) $this->bus->id, 'party_id' => (string) $driver->party_id, 'shift' => 'full', 'mode' => 'fixed', 'amount' => 200000, 'duty_id' => (string) $duty->id, 'driver_id' => (string) $driver->id, 'title' => 'কামাল']], '2026-12-20', (string) $this->user->id);
        DayBook::open($this->business->fresh(), '2026-12-22');
        $sheet = $this->sheet(['day' => '2026-12-22']);
        $this->get(route('panel.bus_sheets.show', $sheet))->assertOk()->assertSee('আয় দুইবার ধরা হবে');
        $this->get(route('panel.daily_deposits.index', ['day' => '2026-12-22']))->assertOk()->assertSee('আয় দুইবার ধরা হবে');
        $this->get(route('panel.bus_sheets.index', ['day' => '2026-12-22']))->assertOk()->assertSee('আয় দুইবার ধরা হবে');
    }

    public function test_rights(): void
    {
        $sheet = $this->sheet();
        $this->terms(['হাসান' => 5000]);
        $owner = Party::query()->where('name', 'হাসান')->first();
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.bus_sheets.index'))->assertOk();
        $this->get(route('panel.bus_sheets.create', ['vehicle' => $this->bus->id]))->assertOk()->assertDontSee('value="close"', false);
        $this->post(route('panel.bus_sheets.store'), $this->sheetForm(['day' => '2026-12-19']))->assertForbidden();
        $this->post(route('panel.bus_sheets.store'), $this->sheetForm(['day' => '2026-12-19', 'action' => 'draft']))->assertSessionHasNoErrors();
        $this->post(route('panel.bus_sheets.reopen', $sheet), ['reason' => 'হিসাবটা বদলাতে চাই'])->assertForbidden();
        $this->get(route('panel.bus_owners.index'))->assertForbidden();
        $this->get(route('panel.bus_owners.show', $owner))->assertForbidden();
        $this->get(route('panel.bus_shares.preview', $this->bus))->assertForbidden();
        $this->post(route('panel.bus_owners.pay', $owner), [])->assertForbidden();
        $this->post(route('panel.bus_routes.store'), [])->assertForbidden();
    }

    public function test_another_business_sees_and_uses_nothing(): void
    {
        $sheet = $this->sheet();
        $this->terms(['হাসান' => 5000]);
        $this->dayOf('2026-12-05', 1000);
        $share = $this->shareOut('2026-12-01', '2026-12-10');
        $owner = Party::query()->where('name', 'হাসান')->first();
        $pay = Voucher::query()->where('voucher_type', 'bus_share')->first();
        $ours = $this->account('1010');
        [$user, $other] = $this->owner();
        $this->user = $user;
        $this->modules($other);
        $this->assertSame((string) $other->id, (string) CurrentBusiness::id());

        foreach ([route('panel.bus_sheets.show', $sheet), route('panel.bus_owners.terms', $this->bus), route('panel.bus_owners.show', $owner), route('panel.bus_shares.preview', $this->bus), route('panel.bus_shares.show', $share)] as $page) {
            $this->get($page)->assertNotFound();
        }

        $this->post(route('panel.bus_sheets.reopen', $sheet), ['reason' => 'হিসাবটা বদলাতে চাই'])->assertNotFound();
        $this->post(route('panel.bus_shares.undo', $share), ['reason' => 'হিসাবটা বদলাতে চাই'])->assertNotFound();
        $this->post(route('panel.bus_owners.pay.back', [$owner, $pay]), ['reason' => 'হিসাবটা বদলাতে চাই'])->assertNotFound();
        $this->post(route('panel.bus_sheets.store'), $this->sheetForm())->assertSessionHasErrors('asset_id');

        // Their own bus with a conductor or cash account of ours.
        $theirs = $this->vehicle($other, 'ঢাকা মেট্রো-ব ২২-২২২২', 'bus');
        $cash = (string) DB::table('accounts')->where('business_id', $other->id)->where('code', '1010')->value('id');
        $this->post(route('panel.bus_sheets.store'), $this->sheetForm(['asset_id' => (string) $theirs->id, 'account_id' => $cash]))->assertSessionHasErrors('conductor_id');
        $this->post(route('panel.bus_sheets.store'), $this->sheetForm(['asset_id' => (string) $theirs->id, 'conductor_id' => '', 'conductor_name' => 'রতন', 'account_id' => $ours, 'action' => 'draft']))->assertSessionHasErrors('account_id');
        $this->assertSame(0, BusSheet::query()->count());
    }
}
