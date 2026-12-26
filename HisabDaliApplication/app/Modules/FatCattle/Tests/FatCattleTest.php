<?php

namespace App\Modules\FatCattle\Tests;

use App\Models\Asset;
use App\Modules\FatCattle\Models\FatLot;
use App\Modules\FatCattle\Support\FatCattle;
use App\Modules\FatCattle\Support\FatSettings;
use App\Modules\FatCattle\Support\Tape;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\LivestockBooks\Support\Facts;
use App\Modules\LivestockBooks\Support\UnitMoney;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M59.01 The animals of a fattening farm: list by lot, page, facts, pictures, leaving, who sees what. Added by hand (batch 36). */
class FatCattleTest extends TestCase
{
    use FatSetup;
    use RefreshDatabase;

    public function test_the_sum_by_tape_is_that_of_the_sources_and_only_for_cattle(): void
    {
        // 66 x 60 x 60 / 660 = 360 kilos; the other source: 60 x 60 x 66 / 300 = 792 pounds.
        $this->assertSame(360.0, Tape::kilos(60, 66));
        $this->assertSame(['kg' => 360.0, 'how' => 'tape', 'girth' => 60.0, 'length' => 66.0], Tape::read(['girth' => '152.4', 'length' => '167.64'], 'cm'));
        $this->assertSame(['kg' => 300.0, 'how' => 'scale', 'girth' => 60.0, 'length' => 66.0], Tape::read(['kg' => '300', 'girth' => '60', 'length' => '66'], 'inch'));
        $this->assertSame(['kg' => null, 'how' => null, 'girth' => 60.0, 'length' => null], Tape::read(['girth' => '60'], 'inch'));
        $this->assertSame([true, false, false], [Tape::fits('cow'), Tape::fits('goat'), Tape::fits('buffalo')]);
    }

    public function test_the_list_by_lot_shows_days_weight_growth_and_price(): void
    {
        $lot = $this->lotOf();
        $this->clean($this->get(route('panel.fat_cattle.index')))->assertSee(__('fat_cattle.none'));
        $this->haat([['name' => 'কালু', 'price_paisa' => 7500000, 'kg' => 200, 'how' => 'scale']], ['lot_id' => (string) $lot->id]);
        $this->bull('রাজা', ['price_words' => 'প্রায় ৮০ হাজার']);
        $kalu = FatCattle::ofLot($this->business, (string) $lot->id)->sole();
        $this->weigh($kalu, 206, '2026-12-20');
        $this->clean($this->get(route('panel.fat_cattle.index')))->assertSeeInOrder(['কোরবানি ২০২৭', 'কালু', 'খামারে ১৩ দিন', '৳৭৫,০০০', '২০৬ কেজি', 'দিনে ০.৬ কেজি', 'রাজা', 'প্রায় ৮০ হাজার'])->assertSee(__('fat_cattle.card.to_sell', ['n' => '১৩৯', 'day' => '১০-০৫-২০২৭']));
        $this->get(route('panel.fat_cattle.index', ['lot' => $lot->id]))->assertSee('কালু')->assertDontSee('রাজা');
        $this->get(route('panel.fat_cattle.index', ['lot' => 'none']))->assertSee('রাজা')->assertDontSee('কালু');
        $this->get(route('panel.fat_cattle.index', ['lot' => ['x'], 'q' => ['y']]))->assertOk();
        $this->clean($this->get(route('panel.fat_cattle.print', ['lot' => $lot->id])))->assertSee('কালু')->assertDontSee('রাজা');
        $this->assertStringContainsString('spreadsheet', (string) $this->get(route('panel.fat_cattle.export'))->assertOk()->headers->get('content-type'));
        $this->language('en');
        $this->clean($this->get(route('panel.fat_cattle.index')))->assertSee('13 days on the farm');
    }

    public function test_one_that_was_there_is_added_and_changed_with_bangla_digits(): void
    {
        $lot = $this->lotOf();
        $this->clean($this->get(route('panel.fat_cattle.create')));
        $this->post(route('panel.fat_cattle.store'), ['form_key' => (string) Str::uuid(), 'kind' => 'cow', 'sort' => 'ox', 'name' => '', 'tag' => '', 'lot_id' => (string) $lot->id, 'got_on' => '২০২৬-১১-০১', 'kg' => '১৮০', 'how' => 'eye', 'price' => '৬০,০০০', 'teeth' => 'দুই দাঁত', 'age_years' => '২'])->assertSessionHasNoErrors();
        $u = FatCattle::all($this->business)->sole();
        $this->assertSame(['গরু ১', 'male', 'ox', 180.0, 'eye', 'দুই দাঁত', '2024-12-22', 6000000], [$u->asset->name, $u->sex, FatCattle::sort($u), $u->fat->bought_kg, $u->fat->bought_how, $u->fat->teeth, $u->born_on->toDateString(), $this->balance('5980', $u->asset_id)]);
        $this->clean($this->get(route('panel.fat_cattle.show', $u)))->assertSee('বলদ')->assertSee('৳৬০,০০০');
        $this->clean($this->get(route('panel.fat_cattle.edit', $u)));
        $this->put(route('panel.fat_cattle.update', $u), ['name' => 'বাদশা', 'sort' => 'bull', 'lot_id' => '', 'unit' => 'cm', 'girth' => '১৫২.৪', 'length' => '১৬৭.৬৪', 'price_words' => 'বাজার দরে'])->assertSessionHasNoErrors();
        $u = FatCattle::find($this->business, (string) $u->id);
        // The age that was not typed stays; what the form had empty is empty.
        $this->assertSame(['বাদশা', 'bull', 360.0, 'tape', '2024-12-22', null, 'বাজার দরে'], [$u->asset->name, FatCattle::sort($u), $u->fat->bought_kg, $u->fat->bought_how, $u->born_on->toDateString(), $u->fat->fat_lot_id, $u->fat->price_words]);
        // The form as it stands gives the same again.
        $this->put(route('panel.fat_cattle.update', $u), ['name' => 'বাদশা', 'sort' => 'bull', 'unit' => 'inch', 'girth' => '60', 'length' => '66'])->assertSessionHasNoErrors();
        $this->assertSame([360.0, 'tape'], [$u->fat->fresh()->bought_kg, $u->fat->fresh()->bought_how]);
        $this->put(route('panel.fat_cattle.update', $u), ['name' => '', 'sort' => 'cat'])->assertSessionHasErrors(['name', 'sort']);
        // One of another farm's lots is refused.
        $mine = $this->business;
        ['business' => $theirs] = $this->signInOwner('cattle');
        $other = new FatLot(['name' => 'অন্যের', 'starts_on' => '2026-12-01']);
        $other->forceFill(['business_id' => $theirs->id])->save();
        $this->asMember($this->user, $mine);
        $this->put(route('panel.fat_cattle.update', $u), ['name' => 'বাদশা', 'sort' => 'bull', 'lot_id' => (string) $other->id])->assertSessionHasErrors('lot_id');
    }

    public function test_the_first_weight_counts_in_the_books_of_the_animal(): void
    {
        [$u] = $this->bought($this->haat([['name' => 'কালু', 'price_paisa' => 7500000, 'kg' => 200, 'how' => 'tape']], ['toll_paisa' => 50000]));
        $this->weigh($u, 210, '2026-12-20');
        $this->record($u, 'feed', ['done_on' => '2026-12-20', 'source' => 'bought', 'name' => 'ভুসি', 'qty' => '40', 'unit' => 'kg', 'cost_paisa' => 80000, 'pay' => 'now', 'payment_account_id' => $this->account('1010')]);
        $facts = collect(Facts::of($this->business, $u, null, UnitMoney::of($this->business, null, '2026-12-22')['u-'.$u->id], null, '2026-12-22')['facts']);
        // ৳800 of feed over 10 kilos; the price and the toll of buying are no cost of growth, as on the page of profit.
        $this->assertSame('৳৮০.০০', $facts->firstWhere('key', 'kg')['value']);
    }

    public function test_dying_giving_and_coming_back(): void
    {
        $u = $this->bull();
        $this->clean($this->get(route('panel.fat_cattle.leave', $u)))->assertDontSee(__('dairy_cows.leave.hows.sold'));
        $this->clean($this->get(route('panel.fat_cattle.leave', [$u, 'how' => 'died'])));
        $this->post(route('panel.fat_cattle.leave.store', $u), ['form_key' => (string) Str::uuid(), 'how' => 'sold', 'done_on' => '2026-12-22', 'price' => '100', 'pay' => 'now'])->assertForbidden();
        $this->post(route('panel.fat_cattle.leave.store', $u), ['form_key' => (string) Str::uuid(), 'how' => 'died', 'done_on' => '2026-12-22', 'cause' => 'জ্বর'])->assertRedirect(route('panel.fat_cattle.show', $u));
        $this->assertNotSame(Asset::ACTIVE, $u->asset->fresh()->status);
        $this->clean($this->get(route('panel.fat_cattle.show', $u)));
        $this->clean($this->get(route('panel.fat_cattle.index', ['show' => 'gone'])))->assertSee('রাজা')->assertSee(__('dairy_cows.leave.hows.died'));
        $this->post(route('panel.fat_cattle.back', $u), ['reason' => 'ভুল করে লেখা হয়েছে'])->assertRedirect(route('panel.fat_cattle.show', $u));
        $this->assertSame(Asset::ACTIVE, $u->asset->fresh()->status);
        $this->post(route('panel.fat_cattle.leave.store', $u), ['form_key' => (string) Str::uuid(), 'how' => 'eaten', 'done_on' => '2026-12-22', 'worth' => '৫০০০০'])->assertSessionHasNoErrors();
        $this->assertSame(-5000000, $this->balance('4985', $u->asset_id));
    }

    public function test_pictures_and_taking_a_mistake_off_the_list(): void
    {
        Storage::fake('local');
        $u = $this->bull();
        $this->post(route('panel.fat_cattle.photos.store', $u), ['photos' => [UploadedFile::fake()->image('a.jpg', 300, 200), UploadedFile::fake()->image('b.jpg', 300, 200)]])->assertSessionHasNoErrors()->assertRedirect(route('panel.fat_cattle.show', $u).'#photos');
        $id = DB::table('dairy_cow_photos')->where('livestock_unit_id', $u->id)->value('id');
        $this->clean($this->get(route('panel.fat_cattle.show', $u)))->assertSee(route('panel.fat_cattle.photos.show', [$u, $id]), false)->assertDontSee('/panel/dairy_cows', false);
        $this->get(route('panel.fat_cattle.photos.show', [$u, $id]))->assertOk();
        $this->post(route('panel.fat_cattle.photos.first', [$u, $id]))->assertRedirect();
        $this->post(route('panel.fat_cattle.photos.remove', $u))->assertRedirect();
        $this->post(route('panel.fat_cattle.remove', $u), ['reason' => 'দুইবার লেখা হয়েছে'])->assertSessionHasNoErrors()->assertRedirect(route('panel.fat_cattle.index'));
        $this->assertTrue(FatCattle::all($this->business)->isEmpty());
    }

    public function test_a_helper_sees_no_price_and_a_stranger_nothing(): void
    {
        [$u] = $this->bought($this->haat([['name' => 'কালু', 'price_paisa' => 7654300]], ['toll_paisa' => 12300]));
        $u->fat->forceFill(['price_words' => 'গোপন কথা'])->save();
        $this->only(['agri.livestock.unit.view', 'agri.livestock.unit.manage', 'agri.livestock.record.create']);

        foreach (['panel.fat_cattle.index' => [], 'panel.fat_cattle.show' => [$u], 'panel.fat_cattle.edit' => [$u], 'panel.fat_cattle.print' => []] as $route => $of) {
            $this->clean($this->get(route($route, $of)))->assertDontSee('৭৬,৫৪৩')->assertDontSee('গোপন কথা')->assertDontSee('৳১২৩');
        }

        // What he may not see he cannot wipe out either.
        $this->put(route('panel.fat_cattle.update', $u), ['name' => 'কালু', 'sort' => 'bull', 'price_words' => 'আমার লেখা'])->assertSessionHasNoErrors();
        $this->assertSame('গোপন কথা', $u->fat->fresh()->price_words);
        $this->only(['agri.livestock.unit.view']);
        $this->get(route('panel.fat_cattle.create'))->assertForbidden();
        $this->put(route('panel.fat_cattle.update', $u), ['name' => 'ক'])->assertForbidden();
        $this->get(route('panel.fat_cattle.settings'))->assertForbidden();
        ['business' => $b2] = $this->signInOwner('cattle');
        $this->livestockOn($b2);
        $this->freshAccess();
        $this->get(route('panel.fat_cattle.show', $u))->assertNotFound();
        $this->get(route('panel.fat_cattle.index'))->assertOk()->assertDontSee('কালু');
        // Without M59 the pages are not there.
        ['business' => $b3] = $this->signInOwner('dairy');
        $this->livestockOn($b3);
        $this->freshAccess();
        $this->get(route('panel.fat_cattle.index'))->assertStatus($this->get(route('panel.fat_buys.index'))->getStatusCode());
        $this->assertNotSame(200, $this->get(route('panel.fat_cattle.index'))->getStatusCode());
    }

    public function test_settings_and_a_lot_with_animals_stays(): void
    {
        $this->clean($this->get(route('panel.fat_cattle.settings')));
        $this->put(route('panel.fat_cattle.settings.save'), ['weigh_notice' => '0', 'weigh_days' => '৪৫'])->assertSessionHasNoErrors();
        $this->assertSame(['weigh_notice' => 0, 'weigh_days' => 45], FatSettings::of($this->business->fresh()));
        $this->put(route('panel.fat_cattle.settings.save'), ['weigh_notice' => '1', 'weigh_days' => '3'])->assertSessionHasErrors('weigh_days');
        $lot = $this->lotOf();
        $this->bull('রাজা', ['lot_id' => (string) $lot->id]);
        $this->delete(route('panel.fat_lots.destroy', $lot))->assertSessionHas('error', __('fat_lots.in_use'));
        $this->clean($this->get(route('panel.fat_lots.index')))->assertSee('কোরবানি ২০২৭');
        $this->clean($this->get(route('panel.fat_lots.show', $lot)));
        $this->post(route('panel.fat_lots.store'), ['name' => 'কোরবানি ২০২৭', 'starts_on' => '2026-12-01'])->assertSessionHasErrors('name');
    }

    public function test_every_page_speaks_english(): void
    {
        $this->language('en');
        $lot = $this->lotOf('Eid lot');
        $buy = $this->haat([['name' => 'Kalu', 'price_paisa' => 7500000, 'kg' => 200, 'how' => 'tape', 'girth' => 52, 'length' => 48.8]], ['place_name' => 'Gabtoli', 'party_name' => 'Karim', 'pay' => 'due', 'toll_paisa' => 5000, 'lot_id' => (string) $lot->id]);
        [$u] = $this->bought($buy);
        $this->weigh($u, 190, '2026-12-20');
        $pages = [route('panel.fat_cattle.index'), route('panel.fat_cattle.show', $u), route('panel.fat_cattle.edit', $u), route('panel.fat_cattle.create'), route('panel.fat_cattle.settings'), route('panel.fat_cattle.leave', [$u, 'how' => 'given']), route('panel.fat_lots.index'), route('panel.fat_lots.show', $lot), route('panel.fat_lots.create'),
            route('panel.fat_buys.index'), route('panel.fat_buys.show', $buy), route('panel.fat_buys.create'), route('panel.fat_weights.index'), route('panel.fat_weights.months'), route('panel.fat_weights.tape', ['girth' => 60, 'length' => 66])];

        foreach ($pages as $page) {
            $this->english($page);
        }
    }

    public function test_the_engine_shows_the_tabs_of_this_farm(): void
    {
        $u = $this->bull();
        $this->clean($this->get(route('panel.care_plans.index')))->assertSee(route('panel.fat_cattle.index'), false);
        $this->clean($this->get(route('panel.livestock.records.index', ['of' => 'u-'.$u->id])));
        $this->assertInstanceOf(LivestockUnit::class, FatCattle::find($this->business, (string) $u->id));
    }
}
