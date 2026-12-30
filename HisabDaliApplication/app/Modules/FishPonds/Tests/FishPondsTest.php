<?php

namespace App\Modules\FishPonds\Tests;

use App\Models\Business;
use App\Modules\FishCycles\Tests\FishSetup;
use App\Modules\FishPonds\Support\Ponds;
use App\Modules\Livestock\Models\LivestockUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M85.01 Ponds and ghers of a fish farm. Added by hand (batch 47). */
class FishPondsTest extends TestCase
{
    use FishSetup;
    use RefreshDatabase;

    public function test_a_pond_is_added_in_bangla_digits_and_changed(): void
    {
        $this->seed(\App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder::class);
        \App\Modules\Assets\Support\AreaUnits::flush();
        $form = ['form_key' => (string) Str::uuid(), 'name' => 'উত্তর পুকুর', 'use' => 'nursery', 'kind' => 'gher', 'size' => '৩৩.৫', 'size_unit' => 'decimal', 'depth_ft' => '৫', 'water' => 'নলকূপ'];
        $this->post(route('panel.fish_ponds.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.fish_ponds.store'), $form)->assertRedirect();
        $pond = Ponds::all($this->business)->sole();
        $this->assertSame(['nursery', 'gher', 33.5, 'নলকূপ', 'pond'], [Ponds::use($pond), Ponds::kind($pond), Ponds::area($pond), $pond->fish->water, $pond->asset->asset_type]);
        $this->clean($this->get(route('panel.fish_ponds.show', $pond)))->assertSee('৩৩.৫')->assertSee('নলকূপ');
        $this->clean($this->get(route('panel.fish_ponds.edit', $pond)));

        $this->put(route('panel.fish_ponds.update', $pond), ['name' => 'বড় ঘের', 'use' => 'grow', 'kind' => 'gher', 'size' => '1', 'size_unit' => 'acre'])->assertSessionHasNoErrors()->assertRedirect(route('panel.fish_ponds.show', $pond));
        $pond = Ponds::find($this->business, (string) $pond->id);
        $this->assertSame(['বড় ঘের', 'grow', 100.0, 'acre'], [Ponds::name($pond), Ponds::use($pond), Ponds::area($pond), $pond->fish->size_unit]);

        // The name is taken: he is told so on the form.
        $this->from(route('panel.fish_ponds.create'))->post(route('panel.fish_ponds.store'), ['form_key' => (string) Str::uuid(), 'name' => 'বড় ঘের'] + $form)->assertSessionHasErrors('name');
        $this->from(route('panel.fish_ponds.create'))->post(route('panel.fish_ponds.store'), ['form_key' => (string) Str::uuid(), 'name' => 'x', 'size' => '-3'] + $form)->assertSessionHasErrors('size');
        $this->from(route('panel.fish_ponds.create'))->post(route('panel.fish_ponds.store'), ['form_key' => (string) Str::uuid(), 'name' => ['x']] + $form)->assertSessionHasErrors('name');
        $this->get(route('panel.fish_ponds.create'))->assertOk();
    }

    public function test_seven_ponds_are_added_by_lines_or_none_at_all(): void
    {
        $form = ['many' => '1', 'form_key' => (string) Str::uuid(), 'use' => 'grow', 'kind' => 'pond', 'size_unit' => 'decimal'];
        $this->from(route('panel.fish_ponds.create', ['many' => 1]))->post(route('panel.fish_ponds.store'), $form + ['lines' => "এক, ৩৩\nদুই, অনেক"])->assertSessionHasErrors('lines');
        $this->assertSame(0, LivestockUnit::query()->count());
        $this->clean($this->get(route('panel.fish_ponds.create', ['many' => 1])))->assertSee('দুই, অনেক');

        $lines = "এক, ৩৩\n\nদুই, ৬৬ শতাংশ\nতিন; 20\nচার\nপাঁচ,১০.৫\nছয়, 12\nসাত, 14";
        $this->post(route('panel.fish_ponds.store'), $form + ['lines' => $lines])->assertSessionHasNoErrors()->assertRedirect(route('panel.fish_ponds.index'));
        $this->post(route('panel.fish_ponds.store'), $form + ['lines' => $lines])->assertRedirect();
        $this->assertSame(7, LivestockUnit::query()->count());
        $areas = Ponds::all($this->business)->mapWithKeys(fn ($u) => [Ponds::name($u) => Ponds::area($u)]);
        $this->assertSame([33.0, 66.0, null, 10.5], [$areas['এক'], $areas['দুই'], $areas['চার'], $areas['পাঁচ']]);
        $this->clean($this->get(route('panel.fish_ponds.index')))->assertSee(__('fish_ponds.unsized'));
    }

    public function test_a_pond_of_the_pages_of_animals_is_here_by_itself_and_a_sum_is_shared_by_size(): void
    {
        $old = $this->pond('পুরোনো পুকুর');
        $this->assertSame('grow', Ponds::use(Ponds::find($this->business, (string) $old->id)));
        $this->clean($this->get(route('panel.fish_ponds.index')))->assertSee('পুরোনো পুকুর');
        $this->put(route('panel.fish_ponds.update', $old), ['name' => 'পুরোনো পুকুর', 'use' => 'brood', 'kind' => 'pond', 'size' => '33', 'size_unit' => 'decimal', 'depth_ft' => '5'])->assertSessionHasNoErrors();
        $this->assertSame([(string) $old->id], Ponds::ofUse($this->business, ['brood', 'tank'])->modelKeys());

        $a = $this->water('ক', 33);
        $b = $this->water('খ', 33);
        $c = $this->water('গ', 34);
        $shares = Ponds::shares(100001, [$a, $b, $c]);
        $this->assertSame(100001, array_sum($shares));
        $this->assertSame(34000, $shares[(string) $c->id]);
        $this->assertSame('area', $this->fishRefusal(fn () => Ponds::shares(100, [$a, $this->water('ঘ', null)])));
    }

    public function test_a_pond_is_closed_only_without_fish_and_opened_again(): void
    {
        $batch = $this->stocked();
        $pond = $batch->unit;
        $this->post(route('panel.fish_ponds.close', $pond), ['reason' => 'ভরাট করা হয়েছে'])->assertSessionHasErrors('reason');
        \App\Modules\FishCycles\Support\Cycles::finish($batch, '2026-12-20', ['left_reason' => 'পুকুর শুকিয়ে শেষ মাছ ধরা'], (string) $this->user->id);
        $this->post(route('panel.fish_ponds.close', $pond), ['reason' => 'ভরাট করা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertCount(0, Ponds::all($this->business));
        $this->clean($this->get(route('panel.fish_ponds.show', $pond)));
        $this->clean($this->get(route('panel.fish_ponds.index')))->assertSee('উত্তর পুকুর');
        $this->post(route('panel.fish_ponds.reopen', $pond))->assertSessionHasNoErrors();
        $this->assertCount(1, Ponds::all($this->business));
    }

    public function test_another_farm_and_people_without_the_key_stay_out(): void
    {
        $pond = $this->water();
        [, $other] = $this->owner('fish');
        $this->livestockOn($other);
        $this->get(route('panel.fish_ponds.show', $pond))->assertNotFound();
        $this->put(route('panel.fish_ponds.update', $pond), ['name' => 'নিলাম', 'use' => 'grow', 'kind' => 'pond'])->assertNotFound();
        $this->get(route('panel.fish_ponds.index'))->assertOk()->assertDontSee('উত্তর পুকুর');

        // Off without M85.
        [, $shop] = $this->owner('grocery');
        $this->assertInstanceOf(Business::class, $shop);
        $this->assertContains($this->get(route('panel.fish_ponds.index'))->getStatusCode(), [403, 404, 302]);
    }

    public function test_the_pages_in_english(): void
    {
        $pond = $this->stocked()->unit;
        $this->language('en');

        foreach ([route('panel.fish_ponds.index'), route('panel.fish_ponds.create'), route('panel.fish_ponds.create', ['many' => 1]), route('panel.fish_ponds.show', $pond), route('panel.fish_ponds.edit', $pond)] as $url) {
            $this->clean($this->get($url))->assertDontSee('পুকুরের নাম');
        }

        $this->get(route('panel.fish_ponds.index'))->assertSee('Ponds and ghers')->assertSee('33');
    }
}
