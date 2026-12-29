<?php

namespace App\Modules\BrickSeasons\Tests;

use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\BrickSeasons\Support\Kiln;
use App\Modules\BrickSeasons\Support\Seasons;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M72.01 The pages: forms with Bangla digits, words, rights, another kiln. Added by hand (batch 42). */
class BrickSeasonPagesTest extends TestCase
{
    use KilnSetup, RefreshDatabase;

    public function test_a_season_from_the_first_form_to_ready_bricks_in_bangla_digits(): void
    {
        $this->actingAs($this->user);
        $this->clean($this->get(route('panel.brick_seasons.index')))->assertSee(__('brick_seasons.none.first'));
        $this->get(route('panel.brick_seasons.raw'))->assertRedirect(route('panel.brick_seasons.index'));
        $this->post(route('panel.brick_seasons.store'), [])->assertSessionHasErrors(['name', 'starts_on', 'form_key']);
        $this->post(route('panel.brick_seasons.store'), ['form_key' => (string) Str::uuid(), 'name' => '২০২৬-২৭', 'starts_on' => '২০২৬-১১-০১', 'ends_on' => '2027-05-15'])->assertSessionHasNoErrors();
        $s = BrickSeason::query()->withoutGlobalScopes()->sole();
        $this->assertTrue($s->isRunning());

        $this->clean($this->get(route('panel.brick_seasons.raw')));
        $form = fn (array $more) => $more + ['form_key' => (string) Str::uuid(), 'day' => '2027-01-14'];
        $this->post(route('panel.brick_seasons.raw.store'), $form(['kind' => 'made', 'qty' => '৮,০০,০০০']))->assertSessionHasNoErrors()->assertRedirect(route('panel.brick_seasons.show', $s));
        $this->post(route('panel.brick_seasons.raw.store'), $form(['kind' => 'lost', 'qty' => '৫০০০']))->assertSessionHasErrors('why');
        $this->post(route('panel.brick_seasons.raw.store'), $form(['kind' => 'lost', 'qty' => '৫০০০', 'why' => 'rain']))->assertSessionHasNoErrors();
        $this->post(route('panel.brick_seasons.raw.store'), $form(['kind' => 'count', 'counted' => '৭৯৪০০০', 'words' => 'মুন্সি গুনেছে']))->assertSessionHasNoErrors();
        $this->post(route('panel.brick_seasons.load.store'), $form(['qty' => '৯০০০০০']))->assertSessionHasErrors('qty');
        $this->post(route('panel.brick_seasons.load.store'), $form(['qty' => '৪০০০০০', 'number' => '৩']))->assertSessionHasNoErrors();
        $lot = (string) DB::table('brick_lots')->value('id');
        $this->post(route('panel.brick_seasons.lot.fire', $lot), ['fire_on' => '2027-01-14', 'out_on' => '2027-01-15'])->assertSessionHasNoErrors();
        $this->clean($this->get(route('panel.brick_seasons.out')))->assertSee('value="'.$lot.'"', false);
        $this->post(route('panel.brick_seasons.out.store'), $form(['lot' => $lot, 'good' => '', 'broken' => '']))->assertSessionHasErrors('good');
        $this->post(route('panel.brick_seasons.out.store'), $form(['day' => '2027-01-16', 'lot' => $lot, 'good' => '৩৫০০০০', 'broken' => '২০০০০', 'more' => '1']))->assertSessionHasNoErrors()->assertRedirect(route('panel.brick_seasons.out', ['lot' => $lot]));
        $this->assertSame(['field' => 394000, 'kiln' => 30000, 'good' => 350000], array_intersect_key(Kiln::now($s), ['field' => 1, 'kiln' => 1, 'good' => 1]));
        $this->clean($this->get(route('panel.brick_seasons.show', $s)))->assertSee('৩,৯৪,০০০')->assertSee('৩,৫০,০০০');
        $this->clean($this->get(route('panel.brick_seasons.index')))->assertSee('৩,৯৪,০০০');

        $out = (string) DB::table('brick_outs')->value('id');
        $this->post(route('panel.brick_seasons.lot.close', $lot), ['reason' => 'গোনায় ভুল ছিল'])->assertSessionHasNoErrors();
        $this->clean($this->get(route('panel.brick_seasons.lot', $lot)))->assertSee('৮৭.৫%');
        $this->post(route('panel.brick_seasons.lot.open', $lot))->assertSessionHasNoErrors();
        $this->post(route('panel.brick_seasons.out.undo', $out), ['reason' => 'ভুল তারিখ'])->assertSessionHasNoErrors();
        $this->post(route('panel.brick_seasons.lot.undo', $lot), ['reason' => 'ভুল তারিখ'])->assertSessionHasNoErrors();
        $this->clean($this->get(route('panel.brick_seasons.lot', $lot)))->assertSee('ভুল তারিখ');
        $this->post(route('panel.brick_seasons.close', $s), [])->assertSessionHasErrors('reason');
        $this->post(route('panel.brick_seasons.close', $s), ['reason' => 'বৃষ্টি শুরু'])->assertSessionHasNoErrors();
        $this->post(route('panel.brick_seasons.raw.store'), $form(['kind' => 'made', 'qty' => '10']))->assertSessionHas('error');
        $this->clean($this->get(route('panel.brick_seasons.show', $s)))->assertSee('বৃষ্টি শুরু');
        $this->post(route('panel.brick_seasons.reopen', $s), ['reason' => 'আরও কাজ আছে'])->assertSessionHasNoErrors();
        $this->assertTrue($s->fresh()->isRunning());
    }

    public function test_every_page_in_english(): void
    {
        $this->actingAs($this->user);
        $s = $this->season();
        $this->english(route('panel.brick_seasons.load'));
        $sardar = $this->sardar();
        $this->raw($s, 5000, ['party_id' => $sardar]);
        $lot = $this->load($s, 4000, ['party_id' => $sardar]);
        $plan = $this->season('2027-28', '2027-11-01');

        foreach (['made', 'lost', 'count'] as $kind) {
            $this->english(route('panel.brick_seasons.raw', ['kind' => $kind]));
        }

        foreach (['days', 'months', 'lots', 'people', 'raws'] as $tab) {
            $this->english(route('panel.brick_seasons.show', ['season' => $s, 'tab' => $tab]));
        }

        foreach ([route('panel.brick_seasons.index'), route('panel.brick_seasons.create'), route('panel.brick_seasons.edit', $s), route('panel.brick_seasons.show', $plan), route('panel.brick_seasons.load'), route('panel.brick_seasons.out'), route('panel.brick_seasons.lot', $lot)] as $url) {
            $this->english($url);
        }
    }

    public function test_rights_and_another_kiln(): void
    {
        $s = $this->season();
        $raw = $this->raw($s, 5000);
        $lot = $this->load($s, 4000);
        $this->only(['commerce.brick.season.view']);
        $this->get(route('panel.brick_seasons.show', $s))->assertOk()->assertDontSee(__('brick_seasons.close.title'))->assertDontSee(route('panel.brick_seasons.raw'));
        $this->get(route('panel.brick_seasons.raw'))->assertForbidden();
        $this->post(route('panel.brick_seasons.raw.store'))->assertForbidden();
        $this->only(['commerce.brick.season.view', 'commerce.brick.season.record']);
        $this->get(route('panel.brick_seasons.raw'))->assertOk();
        $this->get(route('panel.brick_seasons.create'))->assertForbidden();
        $this->post(route('panel.brick_seasons.raw.undo', $raw), ['reason' => 'wrong'])->assertForbidden();
        $this->post(route('panel.brick_seasons.close', $s), ['reason' => 'wrong'])->assertForbidden();

        [$other, $kiln] = $this->owner('brick');
        $this->modulesOn(['M72', 'M41'], $kiln);
        $this->actingAs($other);
        $this->freshAccess();
        $this->get(route('panel.brick_seasons.show', $s))->assertNotFound();
        $this->get(route('panel.brick_seasons.lot', $lot))->assertNotFound();
        $this->post(route('panel.brick_seasons.raw.undo', $raw), ['reason' => 'wrong'])->assertNotFound();
        $this->assertNull(Seasons::ofOperation($kiln, (string) $s->operation_id));
        $this->assertNull(Seasons::open($kiln));
    }
}
