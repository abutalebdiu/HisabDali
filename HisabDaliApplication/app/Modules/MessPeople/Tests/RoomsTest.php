<?php

namespace App\Modules\MessPeople\Tests;

use App\Modules\Mess\Models\MessRoom;
use App\Modules\Mess\Models\MessSeat;
use App\Modules\Mess\Models\MessStay;
use App\Modules\Mess\Support\Mess;
use App\Modules\Mess\Tests\MessSetup;
use App\Modules\MessPeople\Support\Stays;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M54.01 Rooms, seats and who has which. Added by hand (batch 33). */
class RoomsTest extends TestCase
{
    use MessSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMess();
    }

    public function test_a_room_comes_with_its_seats(): void
    {
        $this->post(route('panel.mess_rooms.store'), ['name' => 'রুম ৩', 'floor' => '৩য় তলা', 'seats' => '৩', 'rent' => '২,৫০০'])->assertSessionHasNoErrors();
        $room = MessRoom::query()->where('name', 'রুম ৩')->sole();
        $this->assertSame(['সিট ক', 'সিট খ', 'সিট গ'], $room->seats()->orderBy('label')->pluck('label')->all());
        $this->assertSame([2500_00], $room->seats()->pluck('rent_paisa')->unique()->values()->all());
        $this->get(route('panel.mess_rooms.index'))->assertOk()->assertSee('খালি সিট ৩ টি')->assertSee('করিম');
        $post = fn (array $more) => $this->post(route('panel.mess_rooms.store'), $more + ['name' => 'রুম ৪', 'seats' => '2']);
        $post(['name' => 'রুম ৩'])->assertSessionHasErrors('name');
        $post(['seats' => '13'])->assertSessionHasErrors('seats');
        $post(['seats' => '0'])->assertSessionHasErrors('seats');
        $this->post(route('panel.mess_rooms.seats', $room), ['seats' => '10'])->assertSessionHasErrors('seats');
        $this->post(route('panel.mess_rooms.seats', $room), ['seats' => '১', 'rent' => ''])->assertSessionHasNoErrors();
        $this->assertSame('সিট ঘ', $room->seats()->whereNull('rent_paisa')->value('label'));
        $this->put(route('panel.mess_rooms.update', $room), ['name' => 'দক্ষিণের ঘর'])->assertSessionHasNoErrors();
        $seat = $room->seats()->where('label', 'সিট ক')->first();
        $this->post(route('panel.mess_rooms.seat', [$room, $seat]), ['label' => 'সিট খ', 'rent' => '100'])->assertSessionHasErrors('label');
        $this->post(route('panel.mess_rooms.seat', [$room, $seat]), ['label' => 'জানালার পাশে', 'rent' => '৩০০০'])->assertSessionHasNoErrors();
        $this->assertSame(['জানালার পাশে', 3000_00], [$seat->refresh()->label, $seat->rent_paisa]);
        // A seat of another room is not found under this one.
        $this->post(route('panel.mess_rooms.seat', [$room, $this->seat['1a']]), ['label' => 'x'])->assertNotFound();
        // Nobody ever lived there.
        $this->delete(route('panel.mess_rooms.destroy', $room))->assertRedirect(route('panel.mess_rooms.index'));
        $this->assertSame(4, MessSeat::query()->count());
    }

    public function test_a_room_with_people_stays(): void
    {
        $room = $this->seat['2a']->room;
        $this->post(route('panel.mess_rooms.away', $room))->assertSessionHasErrors('form');
        $this->delete(route('panel.mess_rooms.destroy', $room))->assertSessionHasErrors('form');
        $this->post(route('panel.mess_rooms.seat_away', [$room, $this->seat['2a']]))->assertSessionHasErrors('form');
        Stays::put($this->mess, $this->mate['tuhin'], null, '2026-12-20', $this->messUserId);
        $this->post(route('panel.mess_rooms.seat_away', [$room, $this->seat['2b']]))->assertSessionHasNoErrors();
        $this->assertSame([], Stays::freeSeats($this->mess));
        $this->messClock('2026-12-24 11:05');
        Stays::put($this->mess, $this->mate['sohel'], null, '2026-12-20', $this->messUserId);
        $this->post(route('panel.mess_rooms.away', $room))->assertSessionHasNoErrors();
        $this->get(route('panel.mess_rooms.index'))->assertOk()->assertDontSee('রুম 2');
        $this->get(route('panel.mess_rooms.index', ['away' => 1]))->assertOk()->assertSee('রুম 2');
        $this->get(route('panel.mess_rooms.show', $room))->assertOk()->assertSee('আগে ছিলেন');
        // Used again: the seat that was away on its own stays away.
        $this->post(route('panel.mess_rooms.away', $room), ['back' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([$this->seat['2a']->getKey()], array_keys(Stays::freeSeats($this->mess)));
        $this->post(route('panel.mess_rooms.seat_away', [$room, $this->seat['2b']]), ['back' => '1'])->assertSessionHasNoErrors();
        $this->assertCount(2, Stays::freeSeats($this->mess));
    }

    public function test_he_moves_from_a_day_on(): void
    {
        $karim = $this->mate['karim'];
        $move = fn (?string $seat, string $from) => $this->post(route('panel.mess_members.seat', $karim), ['seat_id' => $seat === null ? '' : $this->seat[$seat]->getKey(), 'from' => $from]);
        $move('2a', '2026-12-16')->assertSessionHasErrors('seat_id');
        $move('2a', '2026-12-25')->assertSessionHasErrors('from');
        $move(null, '2026-10-31')->assertSessionHasErrors('from');
        Stays::put($this->mess, $this->mate['tuhin'], null, '2026-12-16', $this->messUserId);
        $move('2b', '2026-12-15')->assertSessionHasErrors('seat_id');
        $move('2b', '2026-12-16')->assertSessionHasNoErrors();
        $this->assertSame([['2026-11-01', '2026-12-15'], ['2026-12-16', null]], $karim->stays()->orderBy('from_on')->get()->map(fn (MessStay $s) => [$s->from_on->toDateString(), $s->until_on?->toDateString()])->all());
        $this->assertSame([15, 16], array_column(Mess::seats($this->mess, '2026-12-01', '2026-12-31')[$karim->getKey()], 'days'));
        // An earlier day would run into what was written after it.
        $move(null, '2026-12-10')->assertSessionHasErrors('from');
        // The same day again: the row of that day is a slip.
        $move('1b', '2026-12-16')->assertSessionHasNoErrors();
        $this->assertSame(2, $karim->stays()->count());
        $move(null, '2026-12-20')->assertSessionHasNoErrors();
        $this->get(route('panel.mess_rooms.index'))->assertSee('যাঁদের সিট ঠিক হয়নি');
    }

    /** What the lock should hold already, the index holds too. */
    public function test_a_seat_has_one_person_in_the_database(): void
    {
        $this->expectException(QueryException::class);
        tap(new MessStay, fn (MessStay $s) => $s->forceFill(['business_id' => $this->mess->getKey(), 'seat_id' => $this->seat['1a']->getKey(), 'member_id' => $this->mate['tuhin']->getKey(), 'from_on' => '2026-12-24'])->save());
    }

    /** Batch 51 (M54.05): a new rent has a first month; an open month before it keeps the old one. */
    public function test_a_new_rent_begins_in_a_month(): void
    {
        $seat = $this->seat['1a'];
        $url = route('panel.mess_rooms.seat', [$seat->room_id, $seat]);
        $rent = fn (string $month) => \App\Modules\Mess\Support\Mess::seats($this->mess, $month.'-01', $month.'-28')[(string) $this->mate['rafiq']->getKey()][0]['rent_paisa'];
        \Illuminate\Support\Facades\DB::table('mess_stays')->update(['from_on' => '2026-10-01']);
        $this->assertSame(3000_00, $rent('2026-12'));
        $this->get(route('panel.mess_rooms.show', $seat->room_id))->assertOk()->assertSee('এই ভাড়া কোন মাস থেকে')->assertSee('value="2027-01"', false);
        $save = fn (string $sum, ?string $from) => $this->post($url, ['label' => $seat->label, 'rent' => $sum] + ($from === null ? [] : ['rent_from' => $from]));

        // Only the name: nothing is written about a rent.
        $save('৩০০০', '2026-11')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('mess_seat_rents', 0);
        // Without a month it is this one.
        $save('৩৫০০', null)->assertSessionHasNoErrors();
        $this->assertSame([3000_00, 3500_00], [$rent('2026-11'), $rent('2026-12')]);
        // The first month was wrong: moved back, then a rent from next month on.
        $save('3500', '2026-11')->assertSessionHasNoErrors();
        $this->assertSame([3000_00, 3500_00, 3500_00], [$rent('2026-10'), $rent('2026-11'), $rent('2026-12')]);
        $save('4000', '2027-01')->assertSessionHasNoErrors();
        $this->assertSame([3500_00, 4000_00, 4000_00], [$rent('2026-12'), $rent('2027-01'), $seat->refresh()->rent_paisa]);
        $this->get(route('panel.mess_rooms.show', $seat->room_id))->assertOk()->assertSee('ভাড়া ৳৩,৫০০')->assertSee('জানুয়ারি ২০২৭ থেকে ভাড়া ৳৪,০০০');
        // The month was wrong the other way: the same rent, but from a later month, leaves the one before it at the old rent.
        $save('3600', '2026-12')->assertSessionHasNoErrors();
        $save('3600', '2027-01')->assertSessionHasNoErrors();
        $this->assertSame([3500_00, 3500_00, 3600_00], [$rent('2026-11'), $rent('2026-12'), $rent('2027-01')]);
        $save('4000', '2027-01')->assertSessionHasNoErrors();
        // Empty = no rent of its own; the months before stay.
        $save('', '2027-01')->assertSessionHasNoErrors();
        $this->assertSame([3500_00, null], [$rent('2026-12'), $rent('2027-01')]);

        foreach (['2027-02', '2024-01', 'x', '2026-13'] as $bad) {
            $save('4100', $bad)->assertSessionHasErrors('rent_from');
        }

        // A closed month keeps what it was shared by.
        \Illuminate\Support\Facades\DB::table('mess_months')->insert(['id' => (string) \Illuminate\Support\Str::uuid7(), 'business_id' => $this->mess->getKey(), 'month' => '2026-11', 'state' => 'closed', 'figures' => '{}', 'voucher_ids' => '[]', 'closed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $save('4100', '2026-11')->assertSessionHasErrors('rent_from');
        $save('4100', '2026-12')->assertSessionHasNoErrors();
        $this->assertSame([3500_00, 4100_00], [$rent('2026-11'), $rent('2026-12')]);
        app()->setLocale('en');
        $this->get(route('panel.mess_rooms.show', $seat->room_id))->assertOk();
    }
}
