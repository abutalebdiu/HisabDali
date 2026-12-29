<?php

namespace App\Modules\EventCosts\Tests;

use App\Models\Voucher;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventBookings\Support\Bookings;
use App\Modules\EventCosts\Models\EventHire;
use App\Modules\EventCosts\Support\Costs;
use App\Modules\EventHalls\Support\Halls;
use App\Modules\EventHalls\Support\Shifts;
use App\Modules\EventPackages\Support\Packages;
use App\Modules\EventTeams\Support\Teams;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sync\Support\SyncEntities;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;


class EventAccessTest extends TestCase
{
    use CostSetup;
    use RefreshDatabase;

    public function test_who_records_costs_finds_the_page_and_sees_no_price_of_the_stock(): void
    {
        $theirs = $this->cost('hire', 100, ['words' => 'Tents of the owner']);
        $hire = EventHire::query()->sole();
        $event = '/panel/event_costs/events/'.$this->wedding->id;
        $show = route('panel.event_bookings.show', $this->wedding);
        $user = $this->only(['service.events.cost.record', 'service.events.booking.view', 'core.report.dashboard.view']);
        // The line of the menu, the page of the booking and the first page lead there; the teams and what they are owed stay closed.
        $this->get('/panel')->assertOk()->assertSee('href="'.route('panel.event_costs.index').'"', false)->assertSee('href="'.route('panel.event_costs.create').'"', false)->assertDontSee('href="'.route('panel.event_teams.index').'"', false);
        $this->get($show)->assertOk()->assertSee('href="'.route('panel.event_costs.event', $this->wedding).'"', false);

        $this->post('/panel/event_costs/use', ['form_key' => (string) Str::uuid(), 'event' => (string) $this->wedding->id, 'day' => '2026-12-28', 'goods' => [['item_id' => (string) $this->rice->id, 'qty' => '10', 'unit_id' => '']]])->assertRedirect($event)->assertSessionHasNoErrors();
        $use = Voucher::query()->where('voucher_type', 'event_use')->sole();
        $this->assertSame([800_00, (string) $user->id], [(int) $use->total_paisa, (string) $use->created_by]);
        $pages = fn () => $this->clean($this->get($event))->getContent().$this->clean($this->get('/panel/event_costs?when=all'))->getContent().$this->clean($this->get('/panel/event_costs/'.$use->id))->getContent();
        $html = $pages();
        $this->assertStringContainsString('Rice', $html);
        $this->assertSame(0, preg_match('/.{0,80}(৮০০|\b800\b).{0,20}/u', self::said($html), $m), $m[0] ?? '');
        // What somebody else hired is not his.
        $this->assertStringNotContainsString('Tents of the owner', $html);
        $this->post('/panel/event_costs/hires/'.$hire->id, ['back' => 1])->assertNotFound();
        $this->assertNull($hire->fresh()->returned_at);
        $this->get('/panel/event_costs/'.$theirs->id)->assertNotFound();

        // With the key of the stock, whose card has the average cost, he sees it here too.
        DB::table('role_permissions')->insert(['id' => (string) Str::uuid(), 'role_id' => DB::table('memberships')->where('user_id', $user->id)->value('role_id'), 'permission' => 'core.inventory.stock.view']);
        $this->freshAccess();
        $this->assertSame(1, preg_match('/৮০০/u', self::said($pages())));
    }

    public function test_nothing_of_another_business_is_taken(): void
    {
        $team = $this->team();
        $job = Teams::job($this->wedding, null, ['team_id' => (string) $team->id, 'words' => null, 'agreed_paisa' => 100, 'state' => 'sure'], $this->by);
        [$mine, $owner] = [$this->centre, $this->owner];
        ['user' => $user, 'business' => $other] = $this->signInOwner('catering');
        BusinessBooks::setUp($other);
        DB::table('business_modules')->where('business_id', $other->getKey())->whereIn('module', ['M68', 'M09', 'M33', 'M41', 'M79'])->update(['enabled' => true]);
        $their = (string) $user->getKey();
        $hall = Halls::save($other, null, ['name' => 'Far hall', 'guests_fit' => null, 'note' => null, 'sort' => 1, 'is_active' => true, 'rents' => []], $their);
        $shift = Shifts::save($other, null, ['name' => 'Far shift', 'from_time' => null, 'to_time' => null, 'whole_day' => false, 'sort' => 1, 'is_active' => true], $their);
        $package = Packages::save($other, null, ['kind' => 'menu', 'name' => 'Far menu', 'price_by' => 'fixed', 'price_paisa' => 100, 'least_guests' => null, 'note' => null, 'is_active' => true, 'items' => []], $their);
        $this->openBusinessAs($user, $other);
        $rice = $this->stocked('Far rice', 10, 100);
        $party = Suppliers::quickAdd($other, 'Far cook');
        $crew = Teams::save($other, null, ['party_id' => (string) $party->id, 'trade' => 'cook', 'is_active' => true]);
        $event = Bookings::create($other, ['form_key' => (string) Str::uuid(), 'party_id' => (string) $party->id, 'title' => 'Far wedding', 'hall_id' => (string) $hall->id, 'shift_id' => (string) $shift->id, 'event_on' => '2027-02-12', 'guests' => 5, 'own_price' => true, 'sees' => true], $their);
        $far = Costs::write($other, $event, ['kind' => 'hire', 'words' => 'Far tent', 'paisa' => 100, 'day' => '2026-12-28', 'form_key' => (string) Str::uuid(), 'account_id' => (string) SalesBook::cashAccountId($other)], $their);
        $cash = (string) SalesBook::cashAccountId($other);

        $this->actingAs($owner)->withSession([CurrentBusiness::SESSION_KEY => $mine->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($owner, $mine);
        $count = fn () => array_map(fn (string $t) => DB::table($t)->count(), ['event_bookings', 'event_booking_lines', 'vouchers', 'event_teams', 'event_team_jobs', 'event_hires', 'event_buy_rows', 'event_hall_rents', 'party_roles', 'ledger_lines']);
        $before = $count();
        $id = fn ($m) => (string) $m->getKey();
        $new = fn (array $more) => ['/panel/event_bookings', $more + ['party_id' => $id($this->hasan), 'title' => 'New one', 'hall_id' => $id($this->upper), 'shift_id' => $id($this->noon), 'event_on' => '2027-03-03']];
        $sheet = '/panel/event_costs/events/'.$this->wedding->id.'/buy';
        $refused = [
            $new(['party_id' => $id($party)]), $new(['hall_id' => $id($hall)]), $new(['shift_id' => $id($shift)]), $new(['packages' => [['package_id' => $id($package)]]]), $new(['paid' => '10', 'account_id' => $cash]),
            ['/panel/event_money/'.$this->wedding->id.'/pay', ['paid' => '10', 'account_id' => $cash]], ['/panel/event_money/'.$this->wedding->id.'/bill', ['paid' => '10', 'account_id' => $cash]],
            ['/panel/event_costs', $this->form(['party_id' => $id($party), 'paid' => 'none'])], ['/panel/event_costs', $this->form(['account_id' => $cash])], ['/panel/event_costs', $this->form(['kind' => 'people', 'person_id' => $id($party)])],
            ['/panel/event_costs/use', ['event' => $id($this->wedding), 'day' => '2026-12-28', 'goods' => [['item_id' => $id($rice), 'qty' => '1']]]],
            ['/panel/event_teams', ['party_id' => $id($party), 'trade' => 'cook']], ['/panel/event_teams/jobs', ['event' => $id($this->wedding), 'team_id' => $id($crew), 'state' => 'asked']],
            ['/panel/event_teams/jobs/'.$job->id.'/bill', ['amount' => '10', 'paid' => 'all', 'account_id' => $cash, 'day' => '2026-12-28']],
        ];

        foreach ($refused as $i => [$url, $data]) {
            $this->post($url, $data + ['form_key' => (string) Str::uuid()])->assertRedirect()->assertSessionHasErrors();
            $this->assertSame($before, $count(), $i.' '.$url);
        }

        $gone = [['post', '/panel/event_costs', $this->form(['event' => $id($event)])], ['post', '/panel/event_teams/jobs', ['event' => $id($event), 'team_id' => $id($team), 'state' => 'asked']], ['post', $sheet.'/copy', ['from' => $id($event)]], ['get', '/panel/event_costs/'.$far->id, []], ['get', '/panel/event_costs/'.$far->id.'/receipt', []],
            ['post', '/panel/event_costs/'.$far->id.'/undo', ['reason' => 'Not mine']], ['post', '/panel/event_costs/hires/'.EventHire::query()->withoutGlobalScope('business')->sole()->id, ['back' => 1]], ['get', '/panel/event_costs/events/'.$event->id, []], ['get', '/panel/event_bookings/'.$event->id.'/kitchen', []],
            ['get', '/panel/event_packages/'.$package->id, []], ['get', '/panel/event_halls/'.$hall->id.'/edit', []], ['get', '/panel/event_shifts/'.$shift->id.'/edit', []], ['get', '/panel/event_teams/'.$crew->id, []]];

        foreach ($gone as [$how, $url, $data]) {
            $this->{$how}($url, $data)->assertNotFound();
        }

        // Rent for a shift of theirs is not written, and nothing of theirs stands on a page that is asked for it.
        $this->put('/panel/event_halls/'.$this->upper->id, ['name' => 'Up', 'is_active' => 1, 'rents' => [$id($shift) => '500']]);
        $this->assertSame($before, $count());
        foreach (['/panel/event_bookings?hall='.$hall->id, '/panel/event_bookings/create?party='.$party->id.'&hall='.$hall->id.'&shift='.$shift->id, '/panel/event_costs/create?event='.$event->id, '/panel/event_packages/sheet', '/panel/event_bookings/list?q=Far'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('Far hall')->assertDontSee('Far cook')->assertDontSee('Far wedding')->assertDontSee('Far menu')->assertDontSee('Far shift');
        }
    }

    public function test_who_takes_money_but_sees_no_sums_is_not_told_what_is_left(): void
    {
        $this->only(['service.events.booking.view', 'service.events.booking.manage', 'service.events.money.take']);
        $this->post('/panel/event_bookings', ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->hasan->id, 'title' => 'New one', 'hall_id' => (string) $this->ground->id, 'shift_id' => (string) $this->night->id, 'event_on' => '2027-03-03', 'paid' => '99999', 'account_id' => $this->cash])->assertSessionHasErrors('paid');
        $words = implode(' ', session('errors')->all()).session('error');
        $this->assertStringContainsString(__('event_money.errors.over_hidden'), $words);
        $this->assertSame(0, preg_match('/[0-9০-৯]/u', $words));
    }

    public function test_words_that_are_printed_hold_no_mobile_and_the_log_holds_no_words(): void
    {
        $form = ['party_id' => (string) $this->hasan->id, 'title' => 'New one', 'hall_id' => 'outside', 'place' => 'House 5, Road 7', 'event_on' => '2027-03-03', 'note' => 'গেট ২০২৭-০৩-০৩ ১০:০০ থেকে, ১৫০০ চেয়ার'];

        foreach (['title' => 'Ring 01711-555222', 'place' => 'House 5, 01711555222', 'note' => 'ফোন ০১৭১১ ৫৫৫২২২'] as $field => $words) {
            $this->post('/panel/event_bookings', [$field => $words, 'form_key' => (string) Str::uuid()] + $form)->assertSessionHasErrors([$field => __('event_bookings.errors.number_in_words')]);
        }

        $this->post('/panel/event_bookings', $form + ['form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $booking = EventBooking::query()->where('title', 'New one')->sole();
        $row = DB::table('event_bookings')->where('id', $booking->id)->first();
        $this->assertStringNotContainsString('House', (string) $row->place);
        $this->put('/panel/event_bookings/'.$booking->id, ['place' => 'House 9, Road 9', 'sure' => 1] + $form)->assertSessionHasNoErrors();
        $log = (string) DB::table('audit_logs')->get()->toJson(JSON_UNESCAPED_UNICODE);
        $this->assertSame(0, preg_match('/House [59]|1711555|১৫০০ চেয়ার/u', $log));

        // The day in the calendar of work: on the phone only for who sees bookings; its words go with the account.
        $keys = fn (array $keys) => array_values(array_filter((array) $this->pulled($keys), fn ($t) => str_contains((string) $t, 'New one')));
        $this->assertSame([], $keys(['core.operation.reminder.view']));
        $this->assertNotSame([], $keys(['core.operation.reminder.view', 'service.events.booking.view']));
        DB::table('businesses')->where('id', $this->centre->id)->update(['status' => 'closed']);
        Bookings::forget($this->by);
        $this->assertSame(0, DB::table('schedules')->where('title', 'like', '%New one%')->count() + DB::table('operations')->where('title', 'like', '%New one%')->count());
    }

    /** Titles of the days that go to the phone of somebody with these keys. @param list<string> $keys @return list<string> */
    private function pulled(array $keys): array
    {
        $this->only($keys);
        $rows = SyncEntities::all()['schedule'];

        return $rows['filter'](\App\Models\Schedule::query()->withoutGlobalScope('business')->where('business_id', $this->centre->id), $this->centre, auth()->user(), $keys)->pluck('title')->all();
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function form(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'event' => (string) $this->wedding->id, 'kind' => 'van', 'words' => 'Van to the market', 'amount' => '500', 'paid' => 'all', 'account_id' => $this->cash, 'day' => '2026-12-28'];
    }

    /** The words of a page, without style and script. */
    private static function said(string $html): string
    {
        return strip_tags((string) preg_replace('/<(script|style)\b.*?<\/\1>/su', '', $html));
    }
}
