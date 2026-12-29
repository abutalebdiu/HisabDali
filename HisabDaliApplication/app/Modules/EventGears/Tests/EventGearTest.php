<?php

namespace App\Modules\EventGears\Tests;

use App\Models\Asset;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Assets\Support\AssetRuleException;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventBookings\Support\Bookings;
use App\Modules\EventGears\Models\EventGearCount;
use App\Modules\EventGears\Models\EventGearUse;
use App\Modules\EventGears\Support\Gears;
use App\Modules\EventGears\Support\GearUses;
use App\Modules\GearHires\Support\Hires;
use App\Modules\GearHires\Tests\HireSetup;
use App\Modules\Items\Models\Item;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M68.05 The number of a thing comes from its log, what is free from events and hires. Added by hand (batch 41). */
class EventGearTest extends TestCase
{
    use HireSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGears();
    }

    private function freeOf(string $from, ?string $to = null): int
    {
        return Gears::free($this->centre, $from, $to ?? $from)[(string) $this->chair->id];
    }

    public function test_the_number_comes_from_the_log_and_an_asset_stands_for_the_lot(): void
    {
        $form = $this->key();
        Gears::count($this->chair, 50, 'bought', '2026-12-29', 'নতুন', $form, $this->by);
        Gears::count($this->chair, 50, 'bought', '2026-12-29', 'নতুন', $form, $this->by);
        Gears::count($this->chair, 10, 'broken', '2026-12-28', null, $this->key(), $this->by);
        $this->assertSame(640, Gears::have($this->chair));
        $this->refused('event_gears.fewer', fn () => Gears::count($this->chair, 641, 'sold', '2026-12-29', null, $this->key(), $this->by));
        $this->refused('event_gears.day', fn () => Gears::count($this->chair, 1, 'sold', '2026-12-30', null, $this->key(), $this->by));
        $this->refused('event_gears.reason', fn () => Gears::count($this->chair, 1, 'start', '2026-12-29', null, $this->key(), $this->by));
        $this->refused('event_gears.name_taken', fn () => Gears::save($this->centre, null, ['name' => 'চেয়ার', 'kind' => 'chair', 'unit' => 'piece'], $this->by));

        $asset = $this->chair->asset;
        $this->assertSame(['event_gear', 'own', 'active'], [$asset->asset_type, $asset->ownership, $asset->status]);
        // Never in the stock of goods, and nothing was posted.
        $this->assertSame([0, 0, 0], [Item::query()->count(), DB::table('vouchers')->count(), DB::table('stock_movements')->count()]);

        // Closed on its own page only.
        try {
            AssetRegister::changeStatus($asset, Asset::ARCHIVED, null);
            $this->fail('The asset was archived.');
        } catch (AssetRuleException $e) {
            $this->assertStringContainsString('ডেকোরেটরের জিনিস', $e->getMessage());
        }

        Gears::putAway($this->pandal);
        $this->assertSame(['away', Asset::ARCHIVED], [$this->pandal->fresh()->state, $this->pandal->asset->fresh()->status]);
        $this->assertArrayNotHasKey((string) $this->pandal->id, Gears::free($this->centre, '2026-12-29', '2026-12-29'));
        Gears::back($this->pandal);
        $this->assertTrue($this->pandal->fresh()->isActive());
        $this->hire();
        $this->refused('event_gears.in_use', fn () => Gears::putAway($this->chair));
    }

    public function test_free_on_a_day_is_what_events_and_hires_leave(): void
    {
        $booking = $this->booking(['event_on' => '2027-01-11']);
        GearUses::plan($booking, [(string) $this->chair->id => ['qty' => 250, 'note' => 'সাদা']], false, null, $this->by);
        $this->assertSame([600, 350, 600], [$this->freeOf('2027-01-10'), $this->freeOf('2027-01-11'), $this->freeOf('2027-01-12')]);
        $hire = $this->hire();
        // From the day it goes to the day it comes back, the fewest over the days.
        $this->assertSame([600, 400, 150, 400, 600], array_values(Gears::days($this->centre, '2027-01-09', '2027-01-13')[(string) $this->chair->id]));
        $this->assertSame(150, $this->freeOf('2027-01-09', '2027-01-13'));
        $this->assertSame(350, Gears::free($this->centre, '2027-01-09', '2027-01-13', (string) $hire->id)[(string) $this->chair->id]);
        $this->assertSame(400, Gears::free($this->centre, '2027-01-09', '2027-01-13', null, (string) $booking->id)[(string) $this->chair->id]);

        // An event that is called off gives its things free; so does a hold whose day is over.
        Bookings::release($this->withHold(), 'লাগবে না', $this->by);
        $this->assertSame(600, $this->freeOf('2027-01-20'));

        // Late: taken until it is back.
        $late = $this->gone(['lines' => [(string) $this->chair->id => ['qty' => 100, 'rent_by' => 'day']]]);
        $this->assertSame([500, 500], [$this->freeOf('2026-12-29'), $this->freeOf('2027-03-01')]);
        Hires::comeBack($late, [$this->lineOf($late, $this->chair) => ['whole' => 60, 'broken' => 3]], false, '2026-12-29', null, $this->key(), $this->by);
        // 37 are still out, three are gone.
        $this->assertSame([597, 560], [Gears::have($this->chair), $this->freeOf('2027-03-01')]);
    }

    private function withHold(): EventBooking
    {
        $held = $this->booking(['event_on' => '2027-01-20', 'hold' => true, 'held_until' => '2027-01-02']);
        GearUses::plan($held, [(string) $this->chair->id => ['qty' => 30]], false, null, $this->by);
        $this->assertSame(570, $this->freeOf('2027-01-20'));

        return $held;
    }

    public function test_things_go_along_to_an_event_and_come_back(): void
    {
        $booking = $this->booking(['event_on' => '2026-12-29']);
        $chair = (string) $this->chair->id;
        $this->refused('event_gears.short', fn () => GearUses::plan($booking, [$chair => ['qty' => 700]], false, null, $this->by));
        $this->refused('event_gears.short_words', fn () => GearUses::plan($booking, [$chair => ['qty' => 700]], true, '', $this->by));
        GearUses::plan($booking, [$chair => ['qty' => 700], (string) $this->table->id => ['qty' => 5]], true, 'মতিন ডেকোরেটর থেকে ১০০', $this->by);
        $this->assertSame([-100, 'মতিন ডেকোরেটর থেকে ১০০'], [$this->freeOf('2026-12-29'), EventGearUse::query()->where('gear_id', $chair)->value('short_words')]);
        GearUses::plan($booking, [$chair => ['qty' => 500], (string) $this->table->id => ['qty' => 0]], false, null, $this->by);
        $use = EventGearUse::query()->sole();
        $this->assertSame([500, null], [$use->qty, $use->short_words]);

        $this->refused('event_gears.nothing', fn () => GearUses::back($booking, [], $this->by));
        GearUses::out($booking);
        $this->refused('event_gears.gone_already', fn () => GearUses::plan($booking, [$chair => ['qty' => 400]], false, null, $this->by));
        $this->refused('event_gears.more_than_out', fn () => GearUses::back($booking, [(string) $use->id => ['broken' => 400, 'missing' => 101]], $this->by));
        GearUses::back($booking, [(string) $use->id => ['broken' => 4, 'missing' => 2]], $this->by);
        $use->refresh();
        $this->assertSame([494, 4, 2, 594], [$use->came, $use->broken, $use->missing, Gears::have($this->chair)]);
        // Back at home: free again the same day.
        $this->assertSame(594, $this->freeOf('2026-12-29'));
        GearUses::undo($booking, $this->by);
        $this->assertSame([600, 100], [Gears::have($this->chair), $this->freeOf('2026-12-29')]);
        // The log keeps both sides.
        $this->assertSame(5, EventGearCount::query()->where('gear_id', $chair)->count());
        GearUses::undo($booking, $this->by);
        $this->refused('event_gears.nothing', fn () => GearUses::undo($booking, $this->by));
    }

    public function test_the_pages_of_things(): void
    {
        $this->get(route('panel.event_gears.index', ['from' => '2027-01-09']))->assertOk()->assertSee('চেয়ার')->assertSee('৬০০ পিস');
        $this->post(route('panel.event_gears.store'), ['name' => 'মাইক', 'kind' => 'sound', 'unit' => 'set', 'have' => '৪', 'day' => '১,৫০০', 'event' => '', 'worth' => ''])->assertSessionHasNoErrors();
        $mike = Gears::query($this->centre)->where('name', 'মাইক')->sole();
        $this->assertSame([4, 150000, null], [Gears::have($mike), $mike->day_paisa, $mike->event_paisa]);
        $this->put(route('panel.event_gears.update', $mike), ['name' => 'মাইক সেট', 'kind' => 'sound', 'unit' => 'set', 'have' => '৯৯', 'day' => '১৬০০'])->assertSessionHasNoErrors();
        $this->assertSame([4, 'মাইক সেট', 'মাইক সেট'], [Gears::have($mike), $mike->fresh()->name, $mike->asset->fresh()->name]);
        $this->post(route('panel.event_gears.count', $mike), ['form_key' => $this->key(), 'n' => '২', 'reason' => 'bought', 'day' => '2026-12-29'])->assertSessionHasNoErrors();
        $this->from(route('panel.event_gears.show', $mike))->post(route('panel.event_gears.count', $mike), ['form_key' => $this->key(), 'n' => '৭', 'reason' => 'lost', 'day' => '2026-12-29'])->assertSessionHasErrors('n');
        $this->get(route('panel.event_gears.show', $mike))->assertOk()->assertSee('কেনা হয়েছে');
        $this->get(route('panel.event_gears.edit', $mike))->assertOk()->assertDontSee('name="have"', false);

        $booking = $this->booking(['event_on' => '2026-12-29']);
        $page = route('panel.event_bookings.show', $booking);
        $this->get($page)->assertOk()->assertSee('নিজের কী কী জিনিস যাবে');
        $this->post(route('panel.event_gears.uses.plan', $booking), ['gears' => [(string) $this->chair->id => ['qty' => '৬০১']]])->assertSessionHasErrors('short');
        $this->followingRedirects()->from($page)->post(route('panel.event_gears.uses.plan', $booking), ['gears' => [(string) $this->chair->id => ['qty' => '৬০১']]])->assertSee('name="short_words"', false);
        $this->post(route('panel.event_gears.uses.plan', $booking), ['gears' => [(string) $this->chair->id => ['qty' => '৩০০', 'note' => 'সাদা কভার'], (string) $this->table->id => ['qty' => '']]])->assertSessionHasNoErrors();
        $this->get($page)->assertSee('সাদা কভার')->assertSee('৩০০ পিস');
        $this->post(route('panel.event_gears.uses.out', $booking))->assertSessionHasNoErrors();
        $use = EventGearUse::query()->sole();
        $this->get($page)->assertSee('counts['.$use->id.'][broken]', false);
        $this->post(route('panel.event_gears.uses.came', $booking), ['counts' => [(string) $use->id => ['broken' => '২', 'missing' => '']]])->assertSessionHasNoErrors();
        $this->assertSame(598, Gears::have($this->chair));
        $this->get($page)->assertSee('ভেঙেছে ২');
        $this->post(route('panel.event_gears.uses.undo', $booking))->assertSessionHasNoErrors();
        $this->assertSame(600, Gears::have($this->chair));

        // Who only looks changes nothing; without the key the things are not there.
        $this->only(['service.events.gear.view', 'service.events.booking.view']);
        $this->get(route('panel.event_gears.index'))->assertOk();
        $this->get(route('panel.event_gears.create'))->assertForbidden();
        $this->post(route('panel.event_gears.count', $mike), ['form_key' => $this->key(), 'n' => '1', 'reason' => 'bought', 'day' => '2026-12-29'])->assertForbidden();
        $this->post(route('panel.event_gears.uses.undo', $booking))->assertForbidden();
        $this->get($page)->assertOk()->assertSee('সাদা কভার')->assertDontSee(route('panel.event_gears.uses.undo', $booking));
        $this->only(['service.events.booking.view']);
        $this->get($page)->assertOk()->assertDontSee('সাদা কভার');
        $this->get(route('panel.event_gears.index'))->assertForbidden();
    }

    public function test_the_strip_asks_as_often_for_many_things_as_for_few(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            Gears::days($this->centre, '2027-01-09', '2027-01-22');

            return count(DB::getQueryLog());
        };
        $few = $count();

        foreach (range(1, 6) as $i) {
            Gears::save($this->centre, null, ['name' => "জিনিস $i", 'kind' => 'other', 'unit' => 'piece', 'have' => 5], $this->by);
        }

        $this->hire();
        $this->hire(['out_on' => '2027-01-14', 'back_on' => '2027-01-15']);
        $this->assertSame($few, $count());
    }
}
