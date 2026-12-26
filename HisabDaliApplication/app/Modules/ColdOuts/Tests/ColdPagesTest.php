<?php

namespace App\Modules\ColdOuts\Tests;

use App\Modules\ColdLots\Models\ColdLot;
use App\Modules\ColdLots\Tests\ColdSetup;
use App\Modules\ColdOuts\Models\ColdOut;
use App\Modules\ColdRents\Support\RentBook;
use App\Modules\Parties\Models\Party;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M61.02, M61.03 The pages of a cold storage, from the first room to the gate pass, in both languages; who may see what. Added by hand (batch 37). */
class ColdPagesTest extends TestCase
{
    use ColdSetup;
    use RefreshDatabase;

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function form(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'season_id' => (string) $this->season->id, 'party_name' => 'আব্দুল মালেক', 'goods' => 'Potatoes', 'variety' => 'Diamond', 'sacks' => '৪০', 'sack_kilos' => '৫০', 'room_id' => (string) $this->one->id, 'place' => 'Floor 2', 'in_on' => '2026-12-20', 'mark' => 'M', 'rent' => ''];
    }

    public function test_a_room_a_season_and_a_rent_are_written_with_bangla_digits(): void
    {
        $this->post(route('panel.cold_rooms.store'), ['name' => 'Room 3', 'sacks_fit' => '১২০০', 'is_active' => '1'])->assertRedirect(route('panel.cold_rooms.index'));
        $this->assertDatabaseHas('cold_rooms', ['name' => 'Room 3', 'sacks_fit' => 1200]);
        $this->post(route('panel.cold_rooms.store'), ['name' => 'Room 3', 'is_active' => '1'])->assertSessionHasErrors('name');
        $this->post(route('panel.cold_seasons.store'), ['name' => 'Season 2027', 'starts_on' => '2027-02-01', 'ends_on' => '2027-01-01'])->assertSessionHasErrors('ends_on');
        $this->post(route('panel.cold_seasons.store'), ['name' => 'Season 2027', 'starts_on' => '2027-02-01', 'ends_on' => '2027-11-30'])->assertSessionHasNoErrors();
        $id = DB::table('cold_seasons')->where('name', 'Season 2027')->value('id');
        $this->post(route('panel.cold_seasons.rates.store', $id), ['goods' => 'Potatoes', 'sack_kilos' => '৫০', 'rent' => '৩৫০'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('cold_rates', ['season_id' => $id, 'rent_paisa' => 35000, 'sack_kilos' => 50]);
        // Seven taka a kilo: the line with its source, and nothing is blocked.
        $this->withSession(['locale' => 'en'])->get(route('panel.cold_seasons.show', $id))->assertOk()->assertSee('Prothom Alo, 12 September 2026');
        $this->put(route('panel.cold_seasons.settings'), ['notice' => '1', 'notice_days' => '১০'])->assertSessionHasNoErrors();
        $this->assertSame(['rent_first' => 0, 'notice' => 1, 'notice_days' => 10], array_intersect_key($this->business->refresh()->settings['cold_storage'], ['rent_first' => 1, 'notice' => 1, 'notice_days' => 1]));
        $this->delete(route('panel.cold_seasons.destroy', $id))->assertRedirect(route('panel.cold_seasons.index'));
        $this->delete(route('panel.cold_rooms.destroy', DB::table('cold_rooms')->where('name', 'Room 3')->value('id')))->assertRedirect(route('panel.cold_rooms.index'));
    }

    public function test_from_the_slip_to_the_gate_pass(): void
    {
        $this->post(route('panel.cold_lots.store'), $this->form())->assertSessionHasNoErrors();
        $lot = ColdLot::query()->firstOrFail();
        Party::query()->whereKey($lot->party_id)->update(['mobile' => '+8801711223344']);
        $this->assertSame([40, '2000.000', 28000], [$lot->sacks, $lot->kilos, $lot->rent_paisa]);
        $slip = $this->clean($this->get(route('panel.cold_lots.slip', $lot)))->assertSee('কৃষকের কপি')->assertSee('হিমাগারের কপি')->assertSee('আব্দুল মালেক')->assertDontSee('দ্বিতীয় কপি');
        $this->assertStringNotContainsString('711223344', $slip->getContent());
        $this->assertStringNotContainsString('১১২২৩৩৪৪', $slip->getContent());
        $this->post(route('panel.cold_lots.again', $lot))->assertRedirect(route('panel.cold_lots.slip', $lot));
        $this->get(route('panel.cold_lots.slip', [$lot, 'paper' => 'a5']))->assertSee('দ্বিতীয় কপি')->assertDontSee('হিমাগারের কপি');

        // By the number of the slip straight to the form; more than there is comes back with words at the box.
        $this->get(route('panel.cold_outs.index', ['q' => '১']))->assertRedirect(route('panel.cold_outs.create', ['party' => $lot->party_id, 'lot' => $lot->id]));
        $form = ['form_key' => (string) Str::uuid(), 'party_id' => (string) $lot->party_id, 'sacks' => [(string) $lot->id => '৪১'], 'out_on' => '2026-12-22', 'pay' => 'part', 'paid' => '৫০০', 'payment_account_id' => $this->account('1010'), 'taken_by' => 'Her son'];
        $this->from(route('panel.cold_outs.index'))->post(route('panel.cold_outs.store'), $form)->assertSessionHasErrors('sacks.'.$lot->id);
        $form['sacks'] = [(string) $lot->id => 'দশ'];
        $this->post(route('panel.cold_outs.store'), $form)->assertSessionHasErrors(['sacks.'.$lot->id => __('validation.integer', ['attribute' => __('cold_outs.fields.sacks')])]);
        $form['sacks'] = [(string) $lot->id => '১০'];
        $this->post(route('panel.cold_outs.store'), $form)->assertSessionHasErrors('owed_ok');
        $this->post(route('panel.cold_outs.store'), $form + ['owed_ok' => '1'])->assertSessionHasErrors('owed_word');
        $this->post(route('panel.cold_outs.store'), $form + ['owed_ok' => '1', 'owed_word' => 'Pays on Friday'])->assertSessionHasNoErrors();
        $out = ColdOut::query()->firstOrFail();
        $this->assertSame([30, 230000], [$this->left($lot), RentBook::owed($this->business, (string) $lot->party_id)]);
        $this->assertStringNotContainsString('711223344', $this->clean($this->get(route('panel.cold_outs.pass', $out)))->assertSee('Her son')->getContent());
        $this->clean($this->get(route('panel.cold_outs.show', $out)))->assertSee('Pays on Friday');
        $this->delete(route('panel.cold_outs.destroy', $out), ['reason' => 'ভুল'])->assertSessionHasNoErrors();
        $this->assertSame([40, 0], [$this->left($lot), $this->income()]);
    }

    public function test_the_season_bill_and_money_ahead_by_the_pages(): void
    {
        $lot = $this->lot('Malek', 20);
        $this->post(route('panel.cold_rents.advance'), ['form_key' => (string) Str::uuid(), 'party_id' => (string) $lot->party_id, 'day' => '2026-12-21', 'amount' => '১,০০০', 'payment_account_id' => $this->account('1010')])->assertSessionHasNoErrors();
        $this->clean($this->get(route('panel.cold_rents.advances')))->assertSee('Malek');
        $this->post(route('panel.cold_rents.bill'), ['form_key' => (string) Str::uuid(), 'season_id' => (string) $this->season->id, 'day' => '2026-12-22'])->assertSessionHas('success');
        $this->assertSame([5600, 4600], [$this->income(), $this->net('1100')]);

        foreach (['xlsx', 'csv', 'pdf'] as $format) {
            $this->get(route('panel.cold_rents.report', ['by' => 'room', 'export' => $format]))->assertOk();
            $this->get(route('panel.cold_rents.report', ['export' => $format]))->assertOk();
        }
    }

    public function test_every_page_in_english(): void
    {
        $lot = $this->lot('Malek', 40, ['mark' => 'M', 'place' => 'Floor 1']);
        $this->lot('Zarina', 10, ['goods' => 'Carrots']);
        $out = $this->letGo($lot, 5);
        $this->letGo($lot, 5, ['pay_all' => false, 'owed_ok' => true, 'owed_word' => 'Pays on Friday']);
        $this->post(route('panel.cold_lots.move', $lot), ['from_room_id' => (string) $this->one->id, 'to_room_id' => (string) $this->two->id, 'sacks' => '10', 'moved_on' => '2026-12-21'])->assertSessionHasNoErrors();
        $this->post(route('panel.cold_lots.count', $lot), ['room_id' => (string) $this->one->id, 'kind' => 'spoilt', 'sacks' => '1', 'word' => 'Wet corner', 'counted_on' => '2026-12-21'])->assertSessionHasNoErrors();
        $farmer = (string) $lot->party_id;

        foreach ([['cold_rooms.index'], ['cold_rooms.create'], ['cold_rooms.show', $this->one], ['cold_rooms.edit', $this->one], ['cold_seasons.index'], ['cold_seasons.show', $this->season], ['cold_lots.index'], ['cold_lots.index', ['by' => 'farmer']], ['cold_lots.index', ['q' => 'malek', 'room' => (string) $this->two->id]],
            ['cold_lots.create'], ['cold_lots.show', $lot], ['cold_lots.edit', $lot], ['cold_lots.farmer', $farmer], ['cold_outs.index', ['q' => 'malek']], ['cold_outs.create', ['party' => $farmer]], ['cold_outs.show', $out], ['cold_rents.index'], ['cold_rents.advances'], ['cold_rents.report'], ['cold_rents.report', ['by' => 'room']]] as $page) {
            $this->english(route('panel.'.$page[0], $page[1] ?? []));
        }

        $this->get(route('panel.cold_lots.index', ['q' => '৯৯']))->assertOk()->assertDontSee('Malek');
    }

    public function test_the_pages_of_a_new_storage_say_what_to_do_first(): void
    {
        [, $new] = $this->owner('ricemill');
        $this->storageOn($new);

        foreach (['cold_rooms.index', 'cold_seasons.index', 'cold_lots.index', 'cold_outs.index', 'cold_rents.index', 'cold_rents.report'] as $page) {
            $this->clean($this->get(route('panel.'.$page)));
        }

        $this->get(route('panel.cold_lots.create'))->assertRedirect(route('panel.cold_rooms.index'));
    }

    public function test_another_storage_sees_and_touches_nothing(): void
    {
        $lot = $this->lot('Malek', 10);
        $out = $this->letGo($lot, 1);
        [, $other] = $this->owner('ricemill');
        $this->storageOn($other);

        foreach ([['cold_rooms.show', $this->one], ['cold_seasons.show', $this->season], ['cold_lots.show', $lot], ['cold_lots.slip', $lot], ['cold_lots.farmer', $lot->party_id], ['cold_outs.show', $out], ['cold_outs.pass', $out]] as [$page, $id]) {
            $this->get(route('panel.'.$page, $id))->assertNotFound();
        }

        $this->post(route('panel.cold_lots.store'), $this->form())->assertSessionHasErrors(['season_id', 'room_id']);
        $this->post(route('panel.cold_outs.store'), ['form_key' => (string) Str::uuid(), 'party_id' => (string) $lot->party_id, 'sacks' => [(string) $lot->id => '1'], 'out_on' => '2026-12-22'])->assertSessionHasErrors('party_id');
        $this->delete(route('panel.cold_outs.destroy', $out), ['reason' => 'Not mine'])->assertNotFound();
        $this->assertSame(9, $this->left($lot));
    }

    public function test_who_carries_sacks_sees_no_sums(): void
    {
        $lot = $this->lot('Malek', 10);
        $this->letGo($lot, 1, ['pay_all' => false, 'owed_ok' => true, 'owed_word' => 'Pays on Friday']);
        $this->only(['agri.rice_mill.storage.view', 'agri.rice_mill.storage.record']);
        $page = $this->clean($this->get(route('panel.cold_outs.create', ['party' => $lot->party_id])));
        $page->assertDontSee('name="paid"', false)->assertDontSee('data-rent', false)->assertDontSee('২৮০');
        $this->clean($this->get(route('panel.cold_lots.farmer', $lot->party_id)))->assertDontSee('২৮০');
        $this->post(route('panel.cold_outs.store'), ['form_key' => (string) Str::uuid(), 'party_id' => (string) $lot->party_id, 'sacks' => [(string) $lot->id => '1'], 'out_on' => '2026-12-22', 'pay' => 'all'])->assertSessionHas('error');
        $this->assertSame(9, $this->left($lot));

        foreach (['cold_rents.index', 'cold_rents.report', 'cold_rents.advances'] as $page) {
            $this->get(route('panel.'.$page))->assertForbidden();
        }

        $this->get(route('panel.cold_lots.edit', $lot))->assertForbidden();
        $this->post(route('panel.cold_seasons.store'), [])->assertForbidden();
        $this->get(route('panel.cold_rooms.create'))->assertForbidden();
        // A rent typed by somebody who may not set one does not count.
        $this->post(route('panel.cold_lots.store'), $this->form(['party_id' => (string) $lot->party_id, 'rent' => '1']))->assertSessionHasNoErrors();
        $this->assertSame(28000, ColdLot::query()->orderByDesc('slip_no')->firstOrFail()->rent_paisa);

        // Who only looks writes nothing.
        $this->only(['agri.rice_mill.storage.view']);
        $this->clean($this->get(route('panel.cold_lots.show', $lot)));
        $this->get(route('panel.cold_lots.create'))->assertForbidden();
        $this->post(route('panel.cold_outs.store'), [])->assertForbidden();
    }
}
