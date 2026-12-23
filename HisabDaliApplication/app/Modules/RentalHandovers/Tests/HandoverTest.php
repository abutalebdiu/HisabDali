<?php

namespace App\Modules\RentalHandovers\Tests;

use App\Models\Document;
use App\Modules\AssetCare\Models\AssetReading;
use App\Modules\AssetCare\Support\Readings;
use App\Modules\RentalHandovers\Models\RentalHandover;
use App\Modules\RentalHandovers\Support\Handovers;
use App\Modules\RentalHandovers\Support\HandoverSettings;
use App\Modules\Rentals\Models\Rental;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M39.02 Giving a vehicle, taking it back, what is refused and what is undone. Added by hand (batch 24). */
class HandoverTest extends TestCase
{
    use HandoverSetup, RefreshDatabase;

    public function test_a_vehicle_goes_out_and_comes_back_with_bangla_digits(): void
    {
        $rental = $this->booking();
        // Ten minutes before the booked time: the real time is kept.
        $this->clock('2026-12-24 08:50');
        $out = $this->give($rental, $this->form('২০২৬-১২-২৪ ০৮:৫০', '৪৫,২০০.৫', 6, ['jack' => 'missing'], ['marks' => 'ডান দরজায় দাগ', 'confirmed' => '1', 'confirmed_name' => 'Karim Customer']));
        $this->assertSame(['2026-12-24 02:50:00', 45200.5, 6, 'Owner Rahim', 'Karim Customer', 'Karim Customer'], [$out->at->utc()->toDateTimeString(), $out->km, $out->fuel, $out->giver, $out->taker, $out->confirmed_name]);
        $this->assertSame('missing', collect($out->things)->firstWhere('key', 'jack')['state']);
        $rental->refresh();
        $this->assertSame([Rental::ACTIVE, '2026-12-24 02:50:00'], [$rental->state, $rental->out_at->utc()->toDateTimeString()]);
        $this->assertSame(45200.5, Readings::of($this->car)['km']['value']);
        $this->assertSame('holder', $out->reading->source);

        $this->clock('2026-12-25 08:30');
        $this->get(route('panel.rental_handovers.back', $rental))->assertOk()->assertSee('৪৫,২০০.৫')->assertSee('ডান দরজায় দাগ');
        $this->post(route('panel.rental_handovers.back.store', $rental), $this->form('2026-12-25 08:30', '45260', 6, ['jack' => 'missing']))->assertSessionHasNoErrors()->assertRedirect(route('panel.rentals.show', $rental));
        $this->assertSame(Rental::RETURNED, $rental->fresh()->state);
        $sides = Handovers::of($rental);
        $this->assertSame(59.5, Handovers::ran($sides['out'], $sides['back']));
        $this->assertDatabaseHas('audit_logs', ['event' => 'transport.rental.handover.out']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'transport.rental.handover.back']);
    }

    public function test_the_meter_never_goes_backwards(): void
    {
        Readings::write($this->car, 'km', '2026-12-20', 45000, null);
        $rental = $this->booking();
        $this->clock('2026-12-24 09:00');
        $url = route('panel.rental_handovers.out.store', $rental);
        $this->post($url, $this->form('2026-12-24 09:00', '44999', 8))->assertSessionHasErrors('km');
        $this->post($url, $this->form('2026-12-24 09:00', '', 8))->assertSessionHasErrors('km');
        $this->post($url, $this->form('2026-12-24 09:00', '-5', 8))->assertSessionHasErrors('km');
        $this->assertSame([Rental::PLANNED, 0], [$rental->fresh()->state, RentalHandover::query()->count()]);
        $this->give($rental, $this->form('2026-12-24 09:00', '45100', 8));

        // The same day: less than when it was given.
        $this->clock('2026-12-24 15:00');
        $back = route('panel.rental_handovers.back.store', $rental);
        $this->post($back, $this->form('2026-12-24 15:00', '45099', 8))->assertSessionHasErrors('km');
        $this->post($back, $this->form('2026-12-24 08:00', '45150', 8))->assertSessionHasErrors('at');
        $this->post($back, $this->form('2026-12-24 18:00', '45150', 8))->assertSessionHasErrors('at');
        $this->takeBack($rental, $this->form('2026-12-24 15:00', '45150', 8));

        // The next customer of the same day begins where this one ended.
        $next = $this->booking(['from_at' => now()->toImmutable()->addMinutes(90), 'to_at' => now()->toImmutable()->addHours(5), 'unit' => 'hour', 'units' => 3, 'rate_paisa' => 50000]);
        $this->clock('2026-12-24 16:30');
        $this->post(route('panel.rental_handovers.out.store', $next), $this->form('2026-12-24 16:30', '45149', 8))->assertSessionHasErrors('km');
        // And not at a time when it was still with the one before.
        $this->post(route('panel.rental_handovers.out.store', $next), $this->form('2026-12-24 14:30', '45150', 8))->assertSessionHasErrors('at');
        $this->give($next, $this->form('2026-12-24 16:30', '45150', 8));
    }

    public function test_a_vehicle_without_a_meter(): void
    {
        $rental = $this->booking();
        $this->clock('2026-12-24 09:00');
        $out = $this->give($rental, $this->form('2026-12-24 09:00', null, null, [], ['no_meter' => '1']));
        $this->assertSame([null, null, null], [$out->km, $out->km_total, $out->fuel]);
        $this->assertSame(0, AssetReading::query()->count());
    }

    public function test_the_same_form_twice_and_two_people_at_once(): void
    {
        $rental = $this->booking();
        $this->clock('2026-12-24 09:00');
        $form = $this->form('2026-12-24 09:00', '100', 8, [], ['photos' => ['front' => $this->photo()]]);
        $this->give($rental, $form);
        $this->post(route('panel.rental_handovers.out.store', $rental), ['photos' => ['front' => $this->photo()]] + $form)->assertSessionHasNoErrors();
        $this->assertSame([1, 1, 1], [RentalHandover::query()->count(), DB::table('rental_handover_photos')->count(), AssetReading::query()->count()]);

        // Somebody else pressed too, with a form of their own.
        $this->post(route('panel.rental_handovers.out.store', $rental), $this->form('2026-12-24 09:00', '100', 8))->assertSessionHasErrors('handover');
        $this->get(route('panel.rental_handovers.out', $rental))->assertRedirect(route('panel.rentals.show', $rental));
        $this->expectException(QueryException::class);
        $copy = $this->side($rental, 'out')->replicate(['form_key']);
        $copy->forceFill(['form_key' => (string) Str::uuid()])->save();
    }

    public function test_every_thing_has_to_be_answered(): void
    {
        $rental = $this->booking();
        $this->clock('2026-12-24 09:00');
        $form = $this->form('2026-12-24 09:00', '100', 8);
        unset($form['things']['horn']);
        $form['things']['strange'] = ['state' => 'ok', 'note' => ''];
        $this->post(route('panel.rental_handovers.out.store', $rental), $form)->assertSessionHasErrors('things.horn');
        $form['things']['horn'] = ['state' => 'eaten', 'note' => ''];
        $this->post(route('panel.rental_handovers.out.store', $rental), $form)->assertSessionHasErrors('things.horn.state');
        $form['things']['horn'] = ['state' => 'damaged', 'note' => 'আস্তে বাজে'];
        $out = $this->give($rental, $form);
        $this->assertNull(collect($out->things)->firstWhere('key', 'strange'));
        $this->assertSame('আস্তে বাজে', collect($out->things)->firstWhere('key', 'horn')['note']);
        // Ticked without a name.
        $this->clock('2026-12-24 12:00');
        $this->post(route('panel.rental_handovers.back.store', $rental), $this->form('2026-12-24 12:00', '120', 8, [], ['confirmed' => '1']))->assertSessionHasErrors('confirmed_name');
        $this->post(route('panel.rental_handovers.back.store', $rental), $this->form('2026-12-24 12:00', '120', 9))->assertSessionHasErrors('fuel');
    }

    public function test_papers_that_are_over_need_a_tick(): void
    {
        $this->paper('fitness', '2026-12-01');
        $this->paper('tax_token', '2026-12-24');
        $rental = $this->booking();
        $this->clock('2026-12-24 09:00');
        $this->get(route('panel.rental_handovers.out', $rental))->assertOk()->assertSee(__('rental_handovers.papers.over'))->assertSee(Document::kindLabel('fitness'))->assertSee(__('rental_handovers.papers.ends', ['papers' => Document::kindLabel('tax_token')]));
        $this->post(route('panel.rental_handovers.out.store', $rental), $this->form('2026-12-24 09:00', '100', 8))->assertSessionHasErrors('papers_ok');
        $this->assertSame(Rental::PLANNED, $rental->fresh()->state);
        $out = $this->give($rental, $this->form('2026-12-24 09:00', '100', 8, [], ['papers_ok' => '1']));
        $this->assertSame(['fitness'], $out->papers_over);
    }

    public function test_a_wrong_entry_is_undone_with_a_reason(): void
    {
        $rental = $this->booking();
        $this->clock('2026-12-24 09:00');
        $out = $this->give($rental, $this->form('2026-12-24 09:00', '54200', 8, ['mats' => 'missing'], ['photos' => ['front' => $this->photo(), 'meter' => $this->photo()]]));
        $this->post(route('panel.rental_handovers.undo', $out), ['reason' => ''])->assertSessionHasErrors('reason', null, 'undo_out');
        $this->post(route('panel.rental_handovers.undo', $out), ['reason' => 'কিমি ভুল লেখা'])->assertSessionHasNoErrors()->assertRedirect(route('panel.rentals.show', $rental));
        $this->assertSame([Rental::PLANNED, null], [$rental->fresh()->state, $rental->fresh()->out_at]);
        $this->assertSame(0, AssetReading::query()->standing()->count());
        $this->post(route('panel.rental_handovers.undo', $out), ['reason' => 'আবার চাপলাম'])->assertSessionHasErrors('handover');

        // The form starts from what was written; only the km is typed again, the pictures stay.
        $this->get(route('panel.rental_handovers.out', $rental))->assertOk()->assertSee(__('rental_handovers.from_undone'))->assertSee(__('rental_handovers.fields.keep_photos', ['count' => '২']));
        $again = $this->give($rental, $this->form('2026-12-24 09:00', '45200', 8, ['mats' => 'missing'], ['keep_photos' => '1']));
        $this->assertSame([45200.0, 2], [$again->km, $again->photos->count()]);

        $this->clock('2026-12-25 12:00');
        $back = $this->takeBack($rental, $this->form('2026-12-25 12:00', '45400', 4));
        // The way out only after the way back.
        $this->post(route('panel.rental_handovers.undo', $again), ['reason' => 'ভুল হয়েছে'])->assertSessionHasErrors('handover');
        $this->post(route('panel.rental_handovers.extras.store', $rental), ['amounts' => ['late' => '900']])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('rental_charges')->count());
        $this->post(route('panel.rental_handovers.undo', $back), ['reason' => 'গাড়ি আসেনি'])->assertSessionHasNoErrors();
        $this->assertSame([Rental::ACTIVE, 0], [$rental->fresh()->state, DB::table('rental_charges')->count()]);
        $this->assertSame(45200.0, Readings::of($this->car)['km']['value']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'transport.rental.handover.undone']);
        $this->get(route('panel.rental_handovers.show', $rental))->assertOk()->assertSee('গাড়ি আসেনি')->assertSee('কিমি ভুল লেখা');
    }

    public function test_the_list_of_the_business_and_the_list_of_the_day(): void
    {
        $this->put(route('panel.rental_handovers.settings.save'), ['things' => ['jack', 'papers'], 'own_things' => "সাউন্ড সিস্টেম\n\n সাউন্ড  সিস্টেম \nছাতা", 'grace_minutes' => '৪৫', 'fuel_eighth' => '৬০০'])->assertSessionHasNoErrors();
        $rules = HandoverSettings::of($this->business->fresh());
        $this->assertSame([['jack', 'papers'], ['সাউন্ড সিস্টেম', 'ছাতা'], 45, 60000], [$rules['things'], $rules['own_things'], $rules['grace_minutes'], $rules['fuel_eighth_paisa']]);
        $this->put(route('panel.rental_handovers.settings.save'), ['things' => ['wings'], 'own_things' => implode("\n", range(1, 13)), 'grace_minutes' => '9999'])->assertSessionHasErrors(['things.0', 'own_things', 'grace_minutes']);

        $rental = $this->booking();
        $this->clock('2026-12-24 09:00');
        $out = $this->give($rental, $this->form('2026-12-24 09:00', '100', 8));
        $this->assertCount(4, $out->things);
        // Changed since: coming back asks for what it was given with.
        HandoverSettings::save($this->business->fresh(), ['things' => ['horn'], 'own_things' => []]);
        $this->clock('2026-12-24 12:00');
        $this->get(route('panel.rental_handovers.back', $rental))->assertOk()->assertSee('ছাতা')->assertDontSee('things[horn]');
    }

    public function test_who_may_and_whose_booking(): void
    {
        $rental = $this->booking();
        $this->clock('2026-12-24 09:00');
        $out = $this->give($rental, $this->form('2026-12-24 09:00', '100', 8, [], ['photos' => ['front' => $this->photo()]]));
        $photo = $out->photos()->sole();

        $this->asStaff('viewer');
        $this->get(route('panel.rental_handovers.back', $rental))->assertForbidden();
        $this->post(route('panel.rental_handovers.back.store', $rental), $this->form('2026-12-24 09:00', '100', 8))->assertForbidden();
        $this->post(route('panel.rental_handovers.undo', $out), ['reason' => 'আমি চাই'])->assertForbidden();
        $this->get(route('panel.rental_handovers.settings'))->assertForbidden();

        ['business' => $other] = $this->signInOwner('transport');
        $this->switchOn($other);
        $this->get(route('panel.rental_handovers.show', $rental))->assertNotFound();
        $this->get(route('panel.rental_handovers.back', $rental))->assertNotFound();
        $this->get(route('panel.rental_handovers.paper', $rental))->assertNotFound();
        $this->post(route('panel.rental_handovers.undo', $out), ['reason' => 'আমি চাই'])->assertNotFound();
        $this->get(route('panel.rental_handovers.photo', [$photo, 'small']))->assertNotFound();
        $this->post(route('panel.rental_handovers.photos.remove', $photo))->assertNotFound();
        $this->assertNull($out->fresh()?->undone_at);
    }

    private function paper(string $kind, string $until): void
    {
        (new Document)->forceFill(['business_id' => $this->business->id, 'documentable_type' => 'asset', 'documentable_id' => $this->car->id, 'kind' => $kind, 'file_path' => 'x/y.pdf', 'mime' => 'application/pdf', 'expires_on' => $until, 'created_by' => $this->owner->id])->save();
    }
}
