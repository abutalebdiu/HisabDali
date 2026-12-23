<?php

namespace App\Modules\RentalHandovers\Tests;

use App\Modules\RentalHandovers\Support\Extras;
use App\Modules\RentalHandovers\Support\HandoverSettings;
use App\Modules\Rentals\Models\RentalCharge;
use App\Modules\Rentals\Support\RentalBooks;
use App\Modules\Rentals\Support\RentalMoney;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M39.02 What is proposed to charge on top of the rent, and what of it comes on the bill. Added by hand (batch 24). */
class ExtrasTest extends TestCase
{
    use HandoverSetup, RefreshDatabase;

    /** Given with 45,000 km and a full tank; back at this time. @param array<string, mixed> $booking @param array<string, string> $things @param array<string, mixed> $more @return array{0: \App\Modules\Rentals\Models\Rental, 1: Collection<string, array<string, mixed>>} */
    private function returned(string $at, string $km, int $fuel, array $booking = [], array $things = [], array $more = []): array
    {
        $rental = $this->booking($booking);
        $this->clock('2026-12-24 09:00');
        $out = $this->give($rental, $this->form('2026-12-24 09:00', '45000', 8, ['mats' => 'missing']));
        $this->clock($at);
        $back = $this->takeBack($rental, $this->form($at, $km, $fuel, $things + ['mats' => 'missing'], $more));

        return [$rental->fresh(), collect(Extras::lines($rental->fresh(), $out, $back, $this->business->fresh()))->keyBy('key')];
    }

    public function test_hours_km_fuel_and_things_are_proposed_and_put_on_the_bill(): void
    {
        HandoverSettings::save($this->business, ['fuel_eighth_paisa' => 60000]);
        [$rental, $lines] = $this->returned('2026-12-25 11:20', '45150.5', 5, [], ['jack' => 'missing', 'lights' => 'damaged'], ['marks' => 'পেছনে নতুন দাগ']);
        $this->assertSame(['late', 'km', 'fuel', 'thing_jack', 'thing_lights', 'marks'], $lines->keys()->all());
        // 2 h 20 min late: three begun hours; 150.5 km of which 100 are in the rent; three eighths.
        $this->assertSame([3.0, 30000, 90000], [$lines['late']['quantity'], $lines['late']['rate_paisa'], $lines['late']['amount_paisa']]);
        $this->assertSame([50.0, 2000, 100000], [$lines['km']['quantity'], $lines['km']['rate_paisa'], $lines['km']['amount_paisa']]);
        $this->assertSame([3.0, 180000], [$lines['fuel']['quantity'], $lines['fuel']['amount_paisa']]);
        $this->assertNull($lines['thing_jack']['amount_paisa']);

        $this->get(route('panel.rentals.show', $rental))->assertOk()->assertSee(__('rental_handovers.extras.waiting'));
        $this->get(route('panel.rental_handovers.extras', $rental))->assertOk()->assertSee('value="৯০০"', false)->assertSee('value="১৮০০"', false);
        // Late is halved, km left out, the jack gets a price, one line of its own; what was not proposed is not taken.
        $form = ['amounts' => ['late' => '৪৫০', 'km' => '', 'fuel' => '1800', 'thing_jack' => '700.50', 'thing_horn' => '999', 'marks' => '2,000', 'other' => '300'], 'labels' => ['marks' => 'বাম্পার রং', 'other' => 'গাড়ি ধোয়া']];
        $this->post(route('panel.rental_handovers.extras.store', $rental), array_replace_recursive($form, ['labels' => ['other' => '']]))->assertSessionHasErrors('labels.other');
        $this->post(route('panel.rental_handovers.extras.store', $rental), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.rentals.show', $rental));

        $charges = $rental->charges()->get();
        $this->assertSame(['extra_hours' => 45000, 'fuel' => 180000, 'damage' => 270050, 'other' => 30000], $charges->groupBy('kind')->map(fn ($g) => (int) $g->sum('amount_paisa'))->all());
        $this->assertSame([null, null, 'handover'], [$charges->firstWhere('kind', 'extra_hours')->rate_paisa, $charges->firstWhere('kind', 'extra_hours')->quantity, $charges[0]->source]);
        $this->assertSame([3.0, 60000], [$charges->firstWhere('kind', 'fuel')->quantity, $charges->firstWhere('kind', 'fuel')->rate_paisa]);
        $this->assertSame(500000 + 525050, RentalMoney::of($rental)['bill']);
        $this->get(route('panel.rentals.show', $rental))->assertOk()->assertDontSee(__('rental_handovers.extras.waiting'));

        // Looked at again: the sums as they were saved, and saving replaces the lines.
        $this->get(route('panel.rental_handovers.extras', $rental))->assertOk()->assertSee('value="৪৫০"', false)->assertSee('গাড়ি ধোয়া');
        $this->post(route('panel.rental_handovers.extras.store', $rental), ['amounts' => []])->assertSessionHasNoErrors();
        $this->assertSame(0, RentalCharge::query()->count());
    }

    public function test_nothing_is_proposed_when_all_is_as_agreed(): void
    {
        [$rental, $lines] = $this->returned('2026-12-25 09:30', '45100', 8);
        $this->assertSame([], $lines->all());
        $this->get(route('panel.rental_handovers.extras', $rental))->assertOk()->assertSee(__('rental_handovers.extras.nothing'));
    }

    public function test_no_agreed_price_leaves_the_sum_to_the_person(): void
    {
        [, $lines] = $this->returned('2026-12-25 11:00', '45300', 6, ['extra_hour_paisa' => null, 'extra_km_paisa' => null]);
        $this->assertSame([null, null, null], $lines->only(['late', 'km', 'fuel'])->pluck('amount_paisa')->all());
    }

    public function test_the_owner_pays_the_fuel_and_km_are_free(): void
    {
        [, $lines] = $this->returned('2026-12-25 09:00', '46400', 1, ['fuel_by' => 'owner', 'km_included' => null]);
        $this->assertSame([], $lines->all());
    }

    public function test_a_day_late_costs_no_more_than_a_day(): void
    {
        // 26 hours at 300 are 7,800; a day is 5,000 and two hours 600.
        [, $lines] = $this->returned('2026-12-26 11:00', '45050', 8);
        $this->assertSame([560000, null], [$lines['late']['amount_paisa'], $lines['late']['rate_paisa']]);
    }

    public function test_after_the_bill_nothing_changes_any_more(): void
    {
        [$rental] = $this->returned('2026-12-25 11:20', '45150', 5, [], [], ['photos' => ['front' => $this->photo()]]);
        RentalBooks::bill($rental, '2026-12-25', (string) Str::uuid(), (string) $this->owner->id);
        $back = $this->side($rental, 'back');
        $this->post(route('panel.rental_handovers.extras.store', $rental), ['amounts' => ['late' => '900']])->assertSessionHasErrors('handover');
        $this->post(route('panel.rental_handovers.undo', $back), ['reason' => 'ভুল হয়েছে'])->assertSessionHasErrors('handover');
        $this->post(route('panel.rental_handovers.photos.remove', $back->photos()->sole()))->assertSessionHasErrors('handover');
        $this->post(route('panel.rental_handovers.photos.store', $back), ['photos' => ['left' => $this->photo()]]);
        $this->assertSame(1, $back->photos()->count());
        $this->get(route('panel.rental_handovers.extras', $rental))->assertRedirect(route('panel.rentals.show', $rental));
        $this->assertSame(0, RentalCharge::query()->count());
    }

    public function test_extras_only_after_it_is_back(): void
    {
        $rental = $this->booking();
        $this->get(route('panel.rental_handovers.extras', $rental))->assertRedirect(route('panel.rentals.show', $rental));
        $this->post(route('panel.rental_handovers.extras.store', $rental), ['amounts' => ['other' => '100'], 'labels' => ['other' => 'x']])->assertSessionHasErrors('handover');
    }
}
