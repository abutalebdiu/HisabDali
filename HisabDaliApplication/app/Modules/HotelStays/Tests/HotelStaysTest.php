<?php

namespace App\Modules\HotelStays\Tests;

use App\Models\Role;
use App\Modules\HotelRooms\Models\HotelRoom;
use App\Modules\HotelRooms\Support\Rates;
use App\Modules\HotelRooms\Support\Rooms;
use App\Modules\HotelStays\Database\Seeders\HotelStayDemo;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Models\HotelStayNight;
use App\Modules\HotelStays\Support\Availability;
use App\Modules\HotelStays\Support\DayBoard;
use App\Modules\HotelStays\Support\HotelNews;
use App\Modules\HotelStays\Support\Stays;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\Sales\Support\SalesException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M69.02 The rules of a booking: nights once, prices, changes, coming, leaving, calling off. Added by hand (batch 41). */
class HotelStaysTest extends TestCase
{
    use HotelSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHotel();
    }

    /** @return array<string, list<string>> number of the room => nights that are kept */
    private function kept(HotelStay $stay): array
    {
        return $stay->nights()->with('room')->get()->groupBy('room.number')->map(fn ($n) => $n->map(fn ($x) => $x->night->toDateString())->sort()->values()->all())->sortKeys()->all();
    }

    public function test_a_booking_copies_the_price_of_each_night_and_a_later_price_touches_nothing(): void
    {
        Rates::save($this->hotel, null, ['name' => 'থার্টি ফার্স্ট', 'from_on' => '2026-12-31', 'prices' => [(string) $this->double->id => 450000]], $this->by);
        $stay = $this->stay(['leave_on' => '2027-01-02', 'rooms' => [$this->room('101'), $this->room('201')]]);
        $this->assertStringStartsWith('HT-26-', $stay->code());
        $this->assertSame(['planned', 'রুম 101, 201'], [$stay->operation->status, $stay->operation->title]);
        $this->assertSame((300000 * 3 + 450000) + 4 * 120000, Stays::agreed($stay));
        $this->double->forceFill(['price_paisa' => 900000])->save();
        $this->assertSame(1830000, Stays::agreed($stay->fresh()));
        $this->assertSame([2, 1, 1, 4], Stays::lines($stay->fresh())->pluck('nights')->all());
        // The same form twice is one booking.
        $form = $this->typed(['arrive_on' => '2027-02-01', 'leave_on' => '2027-02-02']);
        $this->assertTrue(Stays::create($this->hotel, $form, $this->by)->is(Stays::create($this->hotel, $form, $this->by)));
    }

    public function test_a_night_is_given_once(): void
    {
        $first = $this->stay();
        $this->refused('hotel_stays.taken', fn () => $this->stay(['arrive_on' => '2026-12-30', 'leave_on' => '2027-01-01']));
        // Who leaves and who comes on the same day do not meet.
        $this->stay(['arrive_on' => '2026-12-31', 'leave_on' => '2027-01-01']);
        $this->assertSame(['102', '201', '301'], Availability::rooms($this->hotel, '2026-12-30', '2027-01-01')->pluck('number')->all());

        // Two at the same moment: the database itself lets one through.
        $night = $first->nights()->first();
        DB::beginTransaction();

        try {
            (new HotelStayNight)->forceFill($night->only(['stay_id', 'business_id', 'room_id', 'price_paisa']) + ['night' => $night->night->toDateString()])->save();
            $this->fail('A night was sold twice.');
        } catch (UniqueConstraintViolationException $e) {
            $this->assertStringContainsString('hotel_stay_nights_once', $e->getMessage());
        } finally {
            DB::rollBack();
        }

        Stays::cancel($first, HotelStay::CANCELLED, 'আসা হবে না', $this->by);
        $this->assertSame([], $this->kept($first));
        $this->stay();
    }

    /** A second desk waits: the lock of the hotel comes first and is held against another connection, then the rooms are locked by their ids, then the nights are written. */
    public function test_two_at_once_wait_for_each_other(): void
    {
        DB::enableQueryLog();
        $this->stay(['rooms' => [$this->room('102'), $this->room('101')]]);
        $log = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();
        $at = fn (string $like) => $log->search(fn (string $q) => \Illuminate\Support\Str::is($like, $q));
        $this->assertSame(0, $at('*pg_advisory_xact_lock*'));
        $rooms = $at('select * from "hotel_rooms"*order by "id" asc for update');
        $this->assertGreaterThan(0, $rooms);
        $this->assertLessThan($at('insert into "hotel_stay_nights"*'), $rooms);

        config(['database.connections.second' => config('database.connections.'.config('database.default'))]);
        $second = DB::connection('second');
        $this->assertFalse((bool) $second->selectOne('select pg_try_advisory_xact_lock(hashtext(?)) as got', ['hotel:'.$this->hotel->getKey()])->got);
        $second->disconnect();
    }

    public function test_more_people_than_fit_is_asked_about(): void
    {
        $this->refused('hotel_stays.fits', fn () => $this->stay(['adults' => 3, 'children' => 1]));
        $this->assertSame(4, $this->stay(['adults' => 3, 'children' => 1, 'fits' => true])->people());
        // Nobody wrote how many fit in the dormitory: nothing is asked.
        $this->assertSame(9, $this->stay(['adults' => 9, 'rooms' => [$this->room('301')]])->people());
        $this->refused('hotel_stays.people', fn () => $this->stay(['adults' => 0]));
        $this->refused('hotel_stays.days', fn () => $this->stay(['leave_on' => '2026-12-29']));
        $this->refused('hotel_stays.no_room', fn () => $this->stay(['rooms' => []]));
        $this->refused('hotel_stays.day_far', fn () => $this->stay(['arrive_on' => '2030-01-01', 'leave_on' => '2030-01-02']));
    }

    public function test_who_may_write_which_price(): void
    {
        $staff = (string) $this->signInStaff($this->hotel, 'data_entry')->getKey();
        $limit = (float) DiscountLimits::limitFor($this->hotel, $staff);
        $book = fn (int $paisa, array $more = [], string $room = '102') => Stays::create($this->hotel, $this->typed($more + ['rooms' => [['room_id' => $this->room($room), 'price_paisa' => $paisa]], 'own_price' => false]), $staff);
        $this->refused('hotel_stays.price_right', fn () => $book(310000));
        $this->refused('hotel_stays.price_sees', fn () => $book(290000, ['sees' => false]));

        try {
            $book((int) (300000 * (100 - $limit - 1) / 100));
            $this->fail('More than the limit.');
        } catch (SalesException $e) {
            $this->assertNotSame('', $e->userMessage());
        }

        $within = (int) (300000 * (100 - $limit) / 100);
        $this->assertSame(2 * $within, Stays::agreed($book($within)));
        // No price in the list: who sees sums types it; without one the page says so.
        $this->assertSame(100000, Stays::agreed($book(50000, [], '301')));
        $none = $this->stay(['arrive_on' => '2027-01-05', 'leave_on' => '2027-01-06', 'rooms' => [$this->room('301')]]);
        $this->assertTrue($none->nights()->first()->priceMissing());
        $this->assertSame(1000000, Stays::agreed($this->stay(['rooms' => [['room_id' => $this->room('101'), 'price_paisa' => 500000]]])));
        $this->assertNotNull(Role::query()->withoutGlobalScopes()->where('business_id', $this->hotel->getKey())->where('key', 'data_entry')->first());
    }

    public function test_days_rooms_and_people_are_changed_and_kept_in_the_history(): void
    {
        $stay = $this->stay(['rooms' => [['room_id' => $this->room('101'), 'price_paisa' => 250000]]]);
        // Longer: the price that was agreed goes on.
        Stays::extend($stay, '2027-01-02', $this->by, 'ছুটি বাড়ল');
        $this->assertSame(4 * 250000, Stays::agreed($stay->fresh()));
        Stays::shorten($stay, '2026-12-30', $this->by);
        $this->assertSame(['101' => ['2026-12-29']], $this->kept($stay));
        $this->refused('hotel_stays.longer', fn () => Stays::extend($stay, '2026-12-30', $this->by));
        // All days move, another room comes along; the first one goes.
        Stays::change($stay, ['arrive_on' => '2027-01-10', 'leave_on' => '2027-01-12', 'rooms' => [$this->room('101'), $this->room('102')], 'adults' => 5], $this->by);
        $this->assertSame(['101' => ['2027-01-10', '2027-01-11'], '102' => ['2027-01-10', '2027-01-11']], $this->kept($stay));
        $this->assertSame(2 * 250000 + 2 * 300000, Stays::agreed($stay->fresh()));
        $this->refused('hotel_stays.fits', fn () => Stays::change($stay, ['rooms' => [$this->room('102')]], $this->by));
        Stays::change($stay, ['rooms' => [$this->room('102')], 'adults' => 2, 'reason' => 'একজন কম'], $this->by);
        $this->assertSame(['102' => ['2027-01-10', '2027-01-11']], $this->kept($stay));
        $this->assertSame(['রুম 102', '2027-01-10'], [$stay->operation()->first()->title, $stay->operation()->first()->starts_on->toDateString()]);
        $this->assertSame(4, $stay->changes()->count());
        $last = $stay->changes()->get()->firstWhere('reason', 'একজন কম');
        $this->assertSame(['101, 102', '102'], [$last->before['rooms'], $last->after['rooms']]);
        // Nothing changed: nothing is written.
        Stays::change($stay, ['adults' => 2], $this->by);
        $this->assertSame(4, $stay->changes()->count());
    }

    public function test_to_another_room_from_a_night_on(): void
    {
        $stay = $this->stay(['leave_on' => '2027-01-02', 'rooms' => [['room_id' => $this->room('101'), 'price_paisa' => 280000]]]);
        $this->stay(['arrive_on' => '2027-01-01', 'leave_on' => '2027-01-03', 'rooms' => [$this->room('102')]]);
        $this->refused('hotel_stays.taken', fn () => Stays::moveRoom($stay, $this->rooms['101'], $this->rooms['102'], '2026-12-31', 'পানি নেই', $this->by));
        $this->refused('hotel_stays.reason', fn () => Stays::moveRoom($stay, $this->rooms['101'], $this->rooms['301'], '2026-12-31', ' ', $this->by));
        Stays::moveRoom($stay, $this->rooms['101'], $this->rooms['301'], '2026-12-31', 'পানি নেই', $this->by);
        $this->assertSame(['101' => ['2026-12-29', '2026-12-30'], '301' => ['2026-12-31', '2027-01-01']], $this->kept($stay));
        $this->assertSame(4 * 280000, Stays::agreed($stay->fresh()));
        // A change of people leaves the nights of both rooms as they are; longer: only the last room goes on.
        Stays::change($stay, ['adults' => 1, 'leave_on' => '2027-01-03'], $this->by);
        $this->assertSame(['101' => ['2026-12-29', '2026-12-30'], '301' => ['2026-12-31', '2027-01-01', '2027-01-02']], $this->kept($stay));

        // In the house: the old room has to be cleaned; nights that are over stay.
        Stays::checkIn($stay, $this->by);
        $this->clock('2026-12-30 20:00');
        Stays::moveRoom($stay, $this->rooms['101'], $this->rooms['201'], '2026-12-30', 'শব্দ', $this->by);
        $this->assertSame(['2026-12-29'], $this->kept($stay)['101']);
        $this->assertSame(HotelRoom::DIRTY, $this->rooms['101']->refresh()->cleaning);
        $this->assertSame(['201'], Stays::roomsNow($stay->fresh())->pluck('number')->all());
        // Tonight 201, tomorrow 301: both are on the form, and saving it changes nothing.
        $this->clock('2026-12-30 21:00');
        $this->assertSame(['201', '301'], Stays::roomsAhead($stay->fresh())->pluck('number')->all());
        $was = $this->kept($stay);
        Stays::change($stay, ['rooms' => [$this->room('201'), $this->room('301')], 'note' => 'চা দেবেন'], $this->by);
        $this->assertSame($was, $this->kept($stay));
        $this->refused('hotel_stays.move_night', fn () => Stays::moveRoom($stay, $this->rooms['201'], $this->rooms['101'], '2026-12-28', 'ভুল', $this->by));
    }

    public function test_coming_staying_longer_and_leaving(): void
    {
        $stay = $this->stay(['leave_on' => '2027-01-02']);
        $next = $this->stay(['arrive_on' => '2027-01-02', 'leave_on' => '2027-01-04']);
        $this->refused('hotel_stays.early', fn () => Stays::checkIn($next, $this->by));
        Stays::checkIn($stay, $this->by);
        Stays::checkIn($stay, $this->by);
        $this->assertSame(['in', 'active'], [$stay->state, $stay->operation()->first()->status]);
        $this->assertSame('2026-12-29 11:00', $stay->checked_in_at->setTimezone('Asia/Dhaka')->format('Y-m-d H:i'));
        $this->refused('hotel_stays.in_came', fn () => Stays::change($stay, ['arrive_on' => '2026-12-30'], $this->by));
        $this->refused('hotel_stays.state', fn () => Stays::cancel($stay, HotelStay::CANCELLED, 'কারণ', $this->by));

        // The next guest cannot come in while this one is still in the room.
        $this->clock('2027-01-02 12:00');
        $this->refused('hotel_stays.still_in', fn () => Stays::checkIn($next, $this->by));
        $this->refused('hotel_stays.taken', fn () => Stays::extend($stay, '2027-01-03', $this->by));

        // He went on the first already: the night of the first is free again.
        Stays::checkOut($stay, '2027-01-01', $this->by);
        $this->assertSame(['out', '2027-01-01', 3], [$stay->state, $stay->left_on->toDateString(), $stay->nights()->count()]);
        $this->assertSame('completed', $stay->operation()->first()->status);
        Stays::checkIn($next, $this->by);
        $this->refused('hotel_stays.still_in', fn () => Stays::undoCheckOut($stay, 'ভুল', $this->by));
        Stays::undoCheckIn($next, $this->by);
        Stays::undoCheckOut($stay, 'ভুল চাপ', $this->by);
        $this->assertSame(['in', null, 4], [$stay->state, $stay->left_on, $stay->nights()->count()]);
        $this->assertSame('active', $stay->operation()->first()->status);
        $this->assertSame(['come' => 1, 'leave' => 1, 'late' => 0, 'over' => 0, 'in' => 1], DayBoard::counts($this->hotel, '2027-01-02'));
    }

    /** Batch 41, review: his day of leaving is over and nobody pressed check-out: by the book the room is free, but nobody can go in. */
    public function test_a_room_whose_guest_has_not_left_is_offered_last_and_nobody_moves_in(): void
    {
        $this->clock('2026-12-26 14:00');
        $old = $this->inHouse(['arrive_on' => '2026-12-26', 'leave_on' => '2026-12-28']);
        $this->clock('2026-12-29 20:00');
        $double = fn (string $from, string $to) => Availability::byType($this->hotel, $from, $to)->firstWhere('type.id', $this->double->id);
        $this->assertSame([['102', '101'], [$this->room('101')]], [$double('2026-12-29', '2026-12-30')['rooms']->pluck('number')->all(), $double('2026-12-29', '2026-12-30')['still']]);
        // For another day it is a room like any other.
        $this->assertSame([['101', '102'], []], [$double('2027-01-05', '2027-01-06')['rooms']->pluck('number')->all(), $double('2027-01-05', '2027-01-06')['still']]);
        $this->get(route('panel.hotel_stays.create', ['desk' => 1]))->assertOk()->assertSeeInOrder(['১০২', '১০১', __('hotel_rooms.clean.in')]);

        $other = $this->inHouse(['arrive_on' => '2026-12-29', 'leave_on' => '2027-01-02', 'rooms' => [$this->room('201')], 'adults' => 1]);
        $this->refused('hotel_stays.still_in', fn () => Stays::moveRoom($other, $this->rooms['201'], $this->rooms['101'], '2026-12-29', 'বড় রুম', $this->by));
        $this->refused('hotel_stays.still_in', fn () => Stays::change($other, ['rooms' => [$this->room('201'), $this->room('101')]], $this->by));
        // From tomorrow on it can be written, and tonight once he has left.
        Stays::moveRoom($other, $this->rooms['201'], $this->rooms['101'], '2026-12-31', 'বড় রুম', $this->by);
        Stays::checkOut($old, '2026-12-28', $this->by);
        $this->assertSame('102', (string) Stays::moveRoom($other, $this->rooms['201'], $this->rooms['102'], '2026-12-29', 'বড় রুম', $this->by)->nights()->with('room')->where('night', '2026-12-29')->first()->room->number);
    }

    public function test_a_guest_who_stayed_longer_than_was_written_slept_in_his_room(): void
    {
        $stay = $this->inHouse();
        $this->clock('2027-01-03 10:00');
        $this->refused('hotel_stays.out_longer', fn () => Stays::checkOut($stay, '2027-01-03', $this->by));
        $this->refused('hotel_stays.days_over', fn () => Stays::change($stay, ['rooms' => [$this->room('101'), $this->room('102')]], $this->by));
        // The calendar shows that he is still there.
        $this->assertSame('in', Availability::calendar($this->hotel, '2027-01-03', 2)['cells'][$this->room('101')]['2027-01-03']['state']);
        Stays::extend($stay, '2027-01-03', $this->by);
        $this->assertSame(['101' => ['2026-12-29', '2026-12-30', '2026-12-31', '2027-01-01', '2027-01-02']], $this->kept($stay));
        $this->refused('hotel_stays.leave_past', fn () => Stays::shorten($stay, '2026-12-31', $this->by));
        Stays::checkOut($stay, '2027-01-03', $this->by);
        $this->assertSame(5, $stay->nightCount());
        $this->refused('hotel_stays.in_undo', function () {
            $other = $this->inHouse(['arrive_on' => '2027-01-03', 'leave_on' => '2027-01-06']);
            $this->clock('2027-01-04 10:00');
            Stays::undoCheckIn($other, $this->by);
        });
    }

    public function test_called_off_or_did_not_come(): void
    {
        $late = $this->stay(['arrive_on' => '2026-12-30', 'leave_on' => '2026-12-31']);
        $this->refused('hotel_stays.no_show_early', fn () => Stays::cancel($late, HotelStay::NO_SHOW, '', $this->by));
        $this->refused('hotel_stays.reason', fn () => Stays::cancel($late, HotelStay::CANCELLED, '', $this->by));
        $this->clock('2026-12-31 09:00');
        $this->assertTrue($late->isLate());
        Stays::cancel($late, HotelStay::NO_SHOW, '', $this->by);
        $this->assertSame(['no_show', 'cancelled', 0], [$late->state, $late->operation()->first()->status, $late->nights()->count()]);
        $this->assertSame('101', $late->fresh()->rooms(true)->pluck('number')->implode(','));
    }

    public function test_billed_nights_are_left_alone(): void
    {
        $stay = $this->inHouse(['leave_on' => '2027-01-02']);
        $night = $stay->nights()->where('night', '2026-12-31')->first();
        // Any paper does for this rule; the bill itself is HotelBills.
        Stays::billed([(string) $night->id], $this->paper());
        $this->refused('hotel_stays.billed', fn () => Stays::shorten($stay, '2026-12-31', $this->by));
        $this->refused('hotel_stays.billed', fn () => Stays::moveRoom($stay, $this->rooms['101'], $this->rooms['301'], '2026-12-30', 'কারণ', $this->by));
        $this->refused('hotel_stays.billed', fn () => Stays::billed([(string) $night->id], $this->paper()));
        Stays::change($stay, ['rooms' => [['room_id' => $this->room('101'), 'price_paisa' => 200000]], 'sees' => true, 'own_price' => true], $this->by);
        $this->assertSame([200000, 200000, 300000, 200000], $stay->nights()->pluck('price_paisa')->all());
        Stays::billed([(string) $night->id], null);
        Stays::shorten($stay, '2026-12-31', $this->by);
        $this->assertSame(2, $stay->nights()->count());
    }

    /** A paper of the books: some income in cash. */
    private function paper(): string
    {
        $line = fn (string $id) => [['account_id' => $id, 'amount_paisa' => 50000]];

        return (string) CategoryVouchers::record($this->hotel, 'income', ['voucher_date' => '2026-12-29', 'lines' => $line((string) DB::table('accounts')->where('business_id', $this->hotel->getKey())->where('code', '4090')->value('id')), 'payments' => $line($this->cash)], $this->by)->getKey();
    }

    public function test_the_calendar_and_how_full_a_day_is(): void
    {
        $in = $this->inHouse();
        $this->stay(['arrive_on' => '2026-12-31', 'leave_on' => '2027-01-01']);
        Rooms::shut($this->rooms['301'], '2026-12-30', '2026-12-30', 'রং', $this->by);
        $calendar = Availability::calendar($this->hotel, '2026-12-29', 4);
        $state = fn (string $room) => array_column($calendar['cells'][$this->room($room)], 'state');
        $this->assertSame(['in', 'in', 'booked', 'free'], $state('101'));
        $this->assertSame(['free', 'shut', 'free', 'free'], $state('301'));
        $this->assertSame(['rooms' => 4, 'sold' => 1, 'shut' => 1, 'free' => 2], Availability::day($this->hotel, '2026-12-30'));
        $this->assertSame([(string) $this->room('101')], array_keys(Availability::inHouse($this->hotel)));
        $types = Availability::byType($this->hotel, '2026-12-29', '2026-12-31', 2);
        // The one that is too small comes last.
        $this->assertSame([['ডাবল এসি', 600000, true], ['সিঙ্গেল', 240000, false]], $types->map(fn ($t) => [$t['type']->name, $t['total'], $t['fits']])->all());
        $this->assertTrue($in->isOpen());
    }

    public function test_the_notice_of_the_morning_has_numbers_and_no_names(): void
    {
        $this->inHouse(['arrive_on' => '2026-12-28', 'leave_on' => '2026-12-30', 'rooms' => [$this->room('102')]]);
        $this->stay(['arrive_on' => '2026-12-30', 'leave_on' => '2026-12-31']);
        $this->clock('2026-12-30 06:00');
        $this->assertSame(0, HotelNews::run());
        $this->clock('2026-12-30 08:00');
        $this->assertSame(1, HotelNews::run());
        HotelNews::run();
        $said = Notification::query()->where('type', 'hotel.day')->where('channel', Notification::IN_APP)->get();
        $this->assertCount(1, $said);
        $this->assertStringContainsString('আজ আসবেন ১ টি', json_encode($said->first()->toArray(), JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('করিম', json_encode($said->first()->toArray(), JSON_UNESCAPED_UNICODE));
    }

    public function test_the_demo_is_written_once(): void
    {
        ['business' => $other] = $this->signInOwner('hotel');
        HotelStayDemo::fill($other, (string) $other->owner_id);
        HotelStayDemo::fill($other, (string) $other->owner_id);
        $this->assertSame([9, 5], [Rooms::all($other)->count(), Stays::query($other)->count()]);
        $this->assertSame(['booked' => 2, 'cancelled' => 1, 'in' => 1, 'out' => 1], Stays::query($other)->pluck('state')->countBy()->sortKeys()->all());
    }

    public function test_the_words_go_with_the_account(): void
    {
        $stay = $this->stay(['note' => 'রাত ১০টায় আসবেন', 'agent_ref' => 'AB-1']);
        Stays::forget($this->by);
        $this->assertSame('AB-1', $stay->refresh()->agent_ref);
        DB::table('businesses')->where('id', $this->hotel->getKey())->update(['status' => 'closed']);
        Stays::forget($this->by);
        $this->assertSame([null, null], [$stay->refresh()->note, $stay->agent_ref]);
    }
}
