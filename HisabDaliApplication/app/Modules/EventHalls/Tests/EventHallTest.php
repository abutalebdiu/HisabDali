<?php

namespace App\Modules\EventHalls\Tests;

use App\Modules\EventHalls\Models\EventHall;
use App\Modules\EventHalls\Models\EventShift;
use App\Modules\EventHalls\Support\Halls;
use App\Modules\EventHalls\Support\Shifts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M68.01 Halls with rent by shift, and shifts that clash. Added by hand (batch 40) in place of the generated CRUD tests. */
class EventHallTest extends TestCase
{
    use HallSetup;
    use RefreshDatabase;

    private function shift(string $name, ?string $from = null, ?string $to = null, bool $whole = false): EventShift
    {
        return Shifts::save($this->business, null, ['name' => $name, 'from_time' => $from, 'to_time' => $to, 'whole_day' => $whole, 'sort' => 0, 'is_active' => true], $this->by());
    }

    public function test_a_hall_is_written_with_bangla_digits_and_its_rent_by_shift(): void
    {
        $this->clean($this->get(route('panel.event_halls.index')))->assertSee(__('event_halls.none'));
        $this->post(route('panel.event_shifts.usual'))->assertRedirect(route('panel.event_halls.index'));
        $this->post(route('panel.event_shifts.usual'))->assertRedirect();
        [$noon, $night, $whole] = Shifts::all($this->business)->all();
        $this->assertSame(['দুপুর', 'রাত', 'সারাদিন'], [$noon->name, $night->name, $whole->name]);
        $this->assertSame([false, false, true, null], [$noon->whole_day, $night->whole_day, $whole->whole_day, $whole->from_time]);

        $this->clean($this->get(route('panel.event_halls.create')))->assertSee('দুপুর');
        $this->post(route('panel.event_halls.store'), ['name' => 'নিচতলা', 'guests_fit' => '৩০০', 'sort' => '১', 'is_active' => '1', 'rents' => [$noon->id => '১৫,০০০.৫০', $night->id => '']])->assertSessionHasNoErrors()->assertRedirect(route('panel.event_halls.index'));

        $hall = Halls::all($this->business)->sole();
        $this->assertSame([300, 1500050, null], [$hall->guests_fit, $hall->rentFor($noon), $hall->rentFor($night)]);
        $this->clean($this->get(route('panel.event_halls.index')))->assertSee('নিচতলা')->assertSee('৩০০')->assertSee(__('event_halls.no_rent'));

        // The same name is refused, on the page of another hall too; an emptied rent goes away.
        $this->post(route('panel.event_halls.store'), ['name' => 'নিচতলা', 'is_active' => '1'])->assertSessionHasErrors('name');
        $this->clean($this->get(route('panel.event_halls.edit', $hall)));
        $this->put(route('panel.event_halls.update', $hall), ['name' => 'নিচতলা', 'guests_fit' => '', 'is_active' => '0', 'rents' => [$noon->id => '', $night->id => '20000']])->assertSessionHasNoErrors();
        $hall = Halls::find($this->business, (string) $hall->id);
        $this->assertSame([null, null, 2000000, false], [$hall->guests_fit, $hall->rentFor($noon), $hall->rentFor($night), $hall->is_active]);
        $this->assertCount(0, Halls::all($this->business));
        $this->assertCount(1, Halls::all($this->business, false));
        $this->assertNull(Halls::find($this->business, Halls::OUTSIDE));
        $this->assertDatabaseHas('audit_logs', ['event' => 'service.events.hall.updated']);
    }

    public function test_shifts_clash_by_whole_day_and_by_typed_hours(): void
    {
        [$noon, $night, $late, $whole, $bare, $bare2] = [$this->shift('Noon', '11:00', '16:00'), $this->shift('Night', '18:00', '01:00'), $this->shift('Late', '23:30', '02:00'), $this->shift('Whole', null, null, true), $this->shift('Bare'), $this->shift('Bare 2')];

        $this->assertTrue(Shifts::clash($noon, $noon));
        $this->assertTrue(Shifts::clash($whole, $noon));
        $this->assertTrue(Shifts::clash($bare, $whole));
        $this->assertTrue(Shifts::clash($night, $late), 'past midnight counts to the next day');
        $this->assertTrue(Shifts::clash($late, $night));
        $this->assertFalse(Shifts::clash($noon, $night));
        $this->assertFalse(Shifts::clash($noon, $bare));
        $this->assertFalse(Shifts::clash($bare, $bare2));
        // One begins when the other ends.
        $this->assertFalse(Shifts::clash($noon, $this->shift('Evening', '16:00', '18:00')));
    }

    public function test_hours_are_typed_both_or_none(): void
    {
        $this->post(route('panel.event_shifts.store'), ['name' => 'বিকাল', 'from_time' => '১৬:০০', 'to_time' => '১৮:৩০', 'is_active' => '1'])->assertSessionHasNoErrors();
        $shift = EventShift::query()->sole();
        $this->assertSame(['16:00', '18:30'], [$shift->from_time, $shift->to_time]);
        $this->post(route('panel.event_shifts.store'), ['name' => 'ভোর', 'from_time' => '05:00', 'is_active' => '1'])->assertSessionHasErrors('to_time');
        $this->post(route('panel.event_shifts.store'), ['name' => 'ভোর', 'from_time' => '25:00', 'to_time' => '26:00'])->assertSessionHasErrors('from_time');
        $this->post(route('panel.event_shifts.store'), ['name' => 'বিকাল'])->assertSessionHasErrors('name');
        $this->clean($this->get(route('panel.event_shifts.edit', $shift)));
        $this->put(route('panel.event_shifts.update', $shift), ['name' => 'বিকাল', 'whole_day' => '1', 'is_active' => '0'])->assertSessionHasNoErrors()->assertRedirect(route('panel.event_halls.index'));
        $this->assertSame([true, false, null], [$shift->fresh()->whole_day, $shift->fresh()->is_active, $shift->fresh()->from_time]);
    }

    public function test_another_business_and_someone_without_the_key_do_not_reach_them(): void
    {
        $other = $this->otherBusiness();
        $hall = (new EventHall)->forceFill(['business_id' => $other->id, 'name' => 'Somebody else']);
        $hall->save();

        $this->get(route('panel.event_halls.index'))->assertOk()->assertDontSee('Somebody else');
        $this->get(route('panel.event_halls.edit', $hall))->assertNotFound();
        $this->assertNull(Halls::find($this->business, (string) $hall->id));

        $this->only(['service.events.package.view']);
        $this->get(route('panel.event_halls.index'))->assertOk()->assertDontSee(route('panel.event_halls.create'));
        $this->get(route('panel.event_halls.create'))->assertForbidden();
        $this->post(route('panel.event_shifts.usual'))->assertForbidden();
        $this->only(['service.events.booking.view']);
        $this->get(route('panel.event_halls.index'))->assertForbidden();
        // The owner's rule: this module opens no role of a worker.
        $this->assertStringNotContainsString('M68', json_encode(config('hisabdali.parties.role_modules')));
        $this->assertStringNotContainsString('M67', json_encode(config('hisabdali.parties.role_modules')));
    }

    public function test_every_page_in_english(): void
    {
        $shift = $this->shift('Noon', '11:00', '16:00');
        $hall = Halls::save($this->business, null, ['name' => 'Ground floor', 'guests_fit' => 200, 'note' => null, 'sort' => 0, 'is_active' => true, 'rents' => [(string) $shift->id => 100]], $this->by());

        foreach ([route('panel.event_halls.index'), route('panel.event_halls.create'), route('panel.event_halls.edit', $hall), route('panel.event_shifts.create'), route('panel.event_shifts.edit', $shift)] as $url) {
            $this->english($url);
        }
    }
}
