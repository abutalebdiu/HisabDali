<?php

namespace App\Modules\RentalHandovers\Tests;

use App\Modules\DataExports\Support\ExportSets;
use App\Modules\RentalHandovers\Models\RentalHandoverPhoto;
use App\Modules\RentalHandovers\Support\HandoverPhotos;
use App\Modules\RentalHandovers\Support\HandoverSettings;
use App\Modules\Rentals\Models\Rental;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M39.02 Every page in both languages, the private pictures and when they go. Added by hand (batch 24). */
class HandoverPagesTest extends TestCase
{
    use HandoverSetup, RefreshDatabase;

    public function test_every_page_in_both_languages(): void
    {
        $this->business->forceFill(['name' => 'Rent House'])->save();
        $car = $this->vehicle('Dhaka Metro Ga 11-2222');
        HandoverSettings::save($this->business->fresh(), ['own_things' => ['Sound system']]);
        $rental = $this->booking([], $car);
        $this->pages([route('panel.rental_handovers.settings'), route('panel.rental_handovers.out', $rental), route('panel.rental_handovers.show', $rental), route('panel.rental_handovers.paper', $rental), route('panel.rentals.show', $rental)]);

        $this->clock('2026-12-24 09:00');
        $out = $this->give($rental, $this->form('2026-12-24 09:00', '45000', 8, ['jack' => 'missing'], ['photos' => ['front' => $this->photo(), 'meter' => $this->photo()], 'marks' => 'scratch', 'note' => 'fine']));
        $this->pages([route('panel.rental_handovers.back', $rental), route('panel.rental_handovers.show', $rental), route('panel.rental_handovers.paper', $rental), route('panel.rentals.show', $rental)]);
        $this->post(route('panel.rental_handovers.undo', $out), ['reason' => 'the km was wrong'])->assertRedirect(route('panel.rentals.show', $rental));
        $this->pages([route('panel.rental_handovers.out', $rental), route('panel.rental_handovers.show', $rental)]);
        $this->give($rental, $this->form('2026-12-24 09:00', '45001', 8, ['lights' => 'damaged'], ['keep_photos' => '1']));

        $this->clock('2026-12-25 14:00');
        $this->takeBack($rental, $this->form('2026-12-25 14:00', '45500', 3, ['jack' => 'missing'], ['marks' => 'bumper broken', 'photos' => ['back' => $this->photo()], 'confirmed' => '1', 'confirmed_name' => 'Karim']));
        $this->pages([route('panel.rental_handovers.extras', $rental), route('panel.rental_handovers.show', $rental), route('panel.rental_handovers.paper', $rental), route('panel.rentals.show', $rental)]);
    }

    public function test_an_electric_vehicle_says_charge_and_one_without_fuel_nothing(): void
    {
        $bike = $this->vehicle('ঢাকা ১', 'battery');
        $this->get(route('panel.rental_handovers.out', $this->booking([], $bike)))->assertOk()->assertSee(__('rental_handovers.tank.charge'));
        $cart = $this->vehicle('ঢাকা ২', 'none');
        $this->get(route('panel.rental_handovers.out', $this->booking([], $cart)))->assertOk()->assertDontSee('name="fuel"', false);
    }

    public function test_pictures_are_drawn_again_and_private(): void
    {
        $rental = $this->booking();
        $this->clock('2026-12-24 09:00');
        $this->post(route('panel.rental_handovers.out.store', $rental), $this->form('2026-12-24 09:00', '100', 8, [], ['photos' => ['front' => $this->photo(), 'left' => UploadedFile::fake()->createWithContent('list.jpg', 'no picture'), 'other' => [$this->photo(), $this->photo()]]]))
            ->assertSessionHasNoErrors()->assertSessionHas('photo_problems', fn (array $p) => count($p) === 1 && str_contains($p[0], 'list.jpg'));
        $out = $this->side($rental, 'out');
        $this->assertSame(['front', 'other', 'other'], $out->photos->pluck('place')->all());
        $photo = $out->photos->first();
        $bytes = (string) HandoverPhotos::disk()->get($photo->path);
        $this->assertStringNotContainsString('GPS-23.8103', $bytes);
        $this->assertSame([900, 600], array_slice(getimagesizefromstring($bytes), 0, 2));
        $show = $this->get(route('panel.rental_handovers.photo', [$photo, 'small']))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertStringContainsString('no-store', (string) $show->headers->get('Cache-Control'));

        // Up to the limit, later too.
        config(['hisabdali.rental_handovers.photos_max' => 4]);
        $this->post(route('panel.rental_handovers.photos.store', $out), ['photos' => ['back' => $this->photo(), 'inside' => $this->photo()]])->assertSessionHas('photo_problems', fn (array $p) => count($p) === 1);
        $this->assertSame(4, $out->photos()->count());
        $this->post(route('panel.rental_handovers.photos.store', $out), [])->assertSessionHasErrors('photos');
        $this->post(route('panel.rental_handovers.photos.remove', $photo))->assertSessionHasNoErrors();
        $this->assertFalse(HandoverPhotos::disk()->exists($photo->path));
        $this->assertCount(6, HandoverPhotos::disk()->allFiles('businesses/'.$this->business->id.'/rental_handovers'));

        // Signed out nobody sees one.
        $left = $out->photos()->first();
        auth()->logout();
        $this->get(route('panel.rental_handovers.photo', [$left, 'big']))->assertRedirect();
    }

    public function test_pictures_go_some_months_after_the_end(): void
    {
        $rental = $this->booking();
        $this->clock('2026-12-24 09:00');
        $this->give($rental, $this->form('2026-12-24 09:00', '100', 8, [], ['photos' => ['front' => $this->photo()]]));
        $this->clock('2028-12-24 09:00');
        // Still out: they stay, however long it takes.
        $this->assertSame(0, HandoverPhotos::purge());
        $this->clock('2026-12-25 09:00');
        $this->takeBack($rental, $this->form('2026-12-25 09:00', '150', 8, [], ['photos' => ['front' => $this->photo()]]));
        $this->clock('2027-07-01 09:00');
        // Money is open.
        $this->assertSame(0, HandoverPhotos::purge());
        DB::table('rentals')->update(['state' => Rental::COMPLETED]);
        $this->clock('2027-06-20 09:00');
        $this->assertSame(0, HandoverPhotos::purge());
        $this->clock('2027-06-26 09:00');
        $this->assertSame(2, HandoverPhotos::purge());
        $this->assertSame([0, []], [RentalHandoverPhoto::query()->count(), HandoverPhotos::disk()->allFiles('businesses/'.$this->business->id.'/rental_handovers')]);
        $this->get(route('panel.rental_handovers.show', $rental))->assertOk();
    }

    public function test_the_copy_and_the_end_of_an_account(): void
    {
        $rental = $this->booking();
        $this->clock('2026-12-24 09:00');
        $this->give($rental, $this->form('2026-12-24 09:00', '100', 8, [], ['photos' => ['front' => $this->photo()]]));
        $sets = collect(ExportSets::business($this->business->fresh())['sets'])->keyBy('key');
        $this->assertSame(['form_key'], $sets['rental_handovers']['drop']);
        $this->assertSame(['path', 'thumb_path'], $sets['rental_handover_photos']['drop']);

        HandoverPhotos::forget((string) $this->owner->id);
        $this->assertSame(1, RentalHandoverPhoto::query()->count());
        DB::table('businesses')->where('id', $this->business->id)->update(['status' => 'closed']);
        HandoverPhotos::forget((string) $this->owner->id);
        $this->assertSame(0, RentalHandoverPhoto::query()->count());
    }

    /** @param list<string> $urls */
    private function pages(array $urls): void
    {
        foreach (['bn', 'en'] as $lang) {
            foreach ($urls as $url) {
                $html = (string) $this->withSession(['locale' => $lang])->get($url)->assertOk()->getContent();
                $html = preg_replace(['/<script.*?<\/script>/s', '/(href|action|formaction|src)="[^"]*"/'], '', $html);

                // The page of the rental is of M39.01; here only the part about the handover.
                if (! str_contains($url, 'rental_handovers') && preg_match('#rentals/[^/]+$#', $url) === 1) {
                    $this->assertSame(1, preg_match('/<section class="card" id="handover".*?<\/section>/s', $html, $part), $url);
                    $html = '<main>'.$part[0].'</main>';
                }

                $this->assertStringNotContainsString('01711000009', $html);
                $this->assertDoesNotMatchRegularExpression('/(rental_handovers|rentals|vehicles|ui)\.[a-z_]+/', $html, $lang.' '.$url);
                $this->assertDoesNotMatchRegularExpression('/@(if|elseif|else|endif|include|foreach|endforeach|class|error|php)\b/', $html, $lang.' '.$url);

                // The paper is in the language of the business, the pages in that of the person.
                if ($lang === 'en' && ! str_ends_with($url, '/paper') && preg_match('/<main.*?<\/main>/s', $html, $main) === 1) {
                    $left = str_replace(['৳', '০-৯'], '', $main[0]);
                    $this->assertSame([], preg_match_all('/.{0,40}[\x{0980}-\x{09FF}]+.{0,40}/u', $left, $found) > 0 ? $found[0] : [], $url);
                }
            }
        }
    }
}
