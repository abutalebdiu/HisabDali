<?php

namespace App\Modules\DairyCows\Tests;

use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\BusinessModule;
use App\Models\Voucher;
use App\Modules\CarePlans\Models\CareTask;
use App\Modules\CarePlans\Support\CarePlans;
use App\Modules\DairyBreeding\Support\Breeding;
use App\Modules\DairyCows\Models\DairyCow;
use App\Modules\DairyCows\Models\DairyCowPhoto;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\DairyCows\Support\DairySettings;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Heads;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\Sellers\Support\SellerSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M58.01 Cows of a dairy farm: adding, groups, calves, pictures, leaving and coming back, papers, rights, another farm. Added by hand (batch 35). */
class DairyCowsTest extends TestCase
{
    use DairySetup;
    use RefreshDatabase;

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function form(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'kind' => 'cow', 'name' => 'লালী', 'sex' => 'female', 'stage' => 'milking', 'got' => 'had', 'got_on' => '2026-12-01'];
    }

    public function test_a_farmer_adds_a_cow_with_bangla_digits(): void
    {
        $form = $this->form(['name' => '', 'tag' => 'BD-১২', 'got_on' => '২০২৬-১২-০১', 'age_years' => '৪', 'age_months' => '৬', 'calvings_before' => '২', 'in_milk_since' => '২০২৬-১১-১৫', 'birth_kg' => '২৮.৫', 'father' => 'ফ্রিজিয়ান বীজ ১০২', 'breed' => 'শংকর']);
        $this->clean($this->get(route('panel.dairy_cows.create')));
        $this->post(route('panel.dairy_cows.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        // The same form twice is one cow.
        $this->post(route('panel.dairy_cows.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $cow = LivestockUnit::query()->with(['asset', 'dairy'])->sole();
        $this->assertSame(['2022-06-22', true, 'milking', '2026-11-15', 2, 28.5], [$cow->born_on->toDateString(), $cow->born_about, Cows::group($cow), $cow->dairy->in_milk_since->toDateString(), $cow->dairy->calvings_before, $cow->dairy->birth_kg]);
        $this->assertSame(38, Cows::daysInMilk($cow));
        $this->clean($this->get(route('panel.dairy_cows.show', $cow)))->assertSee('আনুমানিক ৪ বছর ৬ মাস')->assertSee('৩৮ দিন')->assertSee('ফ্রিজিয়ান বীজ ১০২');
        $this->clean($this->get(route('panel.dairy_cows.edit', $cow)));
        $this->put(route('panel.dairy_cows.update', $cow), ['name' => 'লালী', 'tag' => 'BD-12', 'sex' => 'female', 'stage' => 'dry', 'dry_since' => '২০২৬-১২-২০', 'born_on' => '2022-06-22', 'calvings_before' => '৩'])->assertSessionHasNoErrors()->assertRedirect();
        $cow = Cows::find($this->business, (string) $cow->id);
        $this->assertSame(['লালী', true, 'dry', '2026-12-20', 3, null], [$cow->asset->name, $cow->born_about, Cows::group($cow), $cow->dairy->dry_since->toDateString(), $cow->dairy->calvings_before, $cow->breed]);
        $this->assertSame(1, AuditLog::query()->where('event', 'agri.livestock.unit.dairy')->count());
        $this->post(route('panel.dairy_cows.store'), $this->form(['name' => '', 'stage' => 'bull', 'got_on' => '2026-12-30', 'sex' => '']))->assertSessionHasErrors(['name', 'stage', 'got_on', 'sex']);
        $this->post(route('panel.dairy_cows.store'), $this->form(['name' => ['x'], 'price' => ['1'], 'got' => ['bought']]))->assertSessionHasErrors(['name', 'got']);
    }

    public function test_a_cow_that_was_bought_stands_in_the_books_once(): void
    {
        $form = $this->form(['name' => 'কালী', 'got' => 'bought', 'got_on' => '2026-12-20', 'price' => '১,২০,০০০', 'pay' => 'part', 'paid' => '১০০০০০', 'payment_account_id' => $this->account('1010'), 'party_name' => 'হাটের রহিম']);
        $this->post(route('panel.dairy_cows.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.dairy_cows.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $cow = LivestockUnit::query()->sole();
        $this->assertSame([12000000, -2000000, -10000000], [$this->balance('5980', $cow->asset_id), $this->balance('2010'), $this->balance('1010')]);
        // Owed without a name: nothing at all is written.
        $this->post(route('panel.dairy_cows.store'), $this->form(['name' => 'সাদা', 'got' => 'bought', 'price' => '500', 'pay' => 'due']))->assertSessionHasErrors('party_id');
        $this->assertSame([1, 1], [LivestockUnit::query()->count(), LivestockTrade::query()->count()]);
        // Without a price the page says that it is still to come.
        $this->post(route('panel.dairy_cows.store'), $this->form(['name' => 'ধলা', 'got' => 'bought', 'price' => '', 'pay' => 'now']))->assertSessionHasNoErrors()->assertRedirect();
        $later = LivestockUnit::query()->whereKeyNot($cow->id)->sole();
        $this->get(route('panel.dairy_cows.show', $later))->assertOk()->assertSee(__('dairy_cows.show.price_later'));
        $this->get(route('panel.dairy_cows.show', $cow))->assertOk()->assertDontSee(__('dairy_cows.show.price_later'));
    }

    public function test_money_for_a_cow_is_not_lost_without_a_word(): void
    {
        $this->post(route('panel.dairy_cows.store'), $this->form(['got' => 'bought', 'price' => '', 'transport' => '৫০০', 'pay' => 'now']))->assertSessionHasErrors('price');
        $this->post(route('panel.dairy_cows.store'), $this->form(['got' => 'bought', 'price' => '', 'pay' => 'part', 'paid' => '৫০০']))->assertSessionHasErrors('price');
        $this->assertSame(0, LivestockUnit::query()->count());

        // Added by mistake, but bought: first the purchase goes back, then the cow. Else its price stays in the books of nobody.
        $this->post(route('panel.dairy_cows.store'), $this->form(['got' => 'bought', 'price' => '50000', 'pay' => 'now', 'payment_account_id' => $this->account('1010')]))->assertSessionHasNoErrors();
        $cow = LivestockUnit::query()->sole();
        $this->post(route('panel.dairy_cows.remove', $cow), ['reason' => 'ভুল করে লেখা'])->assertRedirect();
        $this->assertSame([1, 5000000], [\App\Modules\Livestock\Support\Heads::of($cow)->alive, $this->balance('5980')]);
        \App\Modules\LivestockBooks\Support\Trades::undo(LivestockTrade::query()->sole(), 'ভুল করে লেখা', (string) $this->user->id);
        $this->post(route('panel.dairy_cows.remove', $cow), ['reason' => 'ভুল করে লেখা'])->assertRedirect();
        $this->assertSame([0, 0, 0], [\App\Modules\Livestock\Support\Heads::of($cow)->alive, $this->balance('5980'), $this->balance('1010')]);
    }

    public function test_groups_follow_from_age_and_calving(): void
    {
        $young = ['stage' => null, 'in_milk_since' => null, 'calvings_before' => 0];
        $calf = $this->dairyCow('ছোটন', ['born_on' => '2026-03-01'] + $young);
        $heifer = $this->dairyCow('রানী', ['born_on' => '2025-12-01'] + $young);
        $bull = $this->dairyCow('রাজা', ['sex' => 'male', 'born_on' => '2024-01-01'] + $young);
        $same = $this->dairyCow('মিনি', ['stage' => 'heifer', 'born_on' => '2025-01-01', 'in_milk_since' => null, 'calvings_before' => 0]);
        $said = $this->dairyCow('টুনি', ['stage' => 'calf', 'born_on' => '2025-01-01', 'in_milk_since' => null, 'calvings_before' => 0]);
        $plain = $this->cow(['name' => 'অন্য পাতার গরু', 'born_on' => '2023-01-01']);
        $this->assertSame(['calf', 'heifer', 'bull', 'heifer', 'calf', 'heifer'], array_map(fn ($u) => Cows::group(Cows::find($this->business, (string) $u->id)), [$calf, $heifer, $bull, $same, $said, $plain]));
        // A word that follows from the age is not kept; another one is.
        $this->assertSame([null, 'calf'], [$same->dairy->stage, $said->dairy->stage]);
        $this->put(route('panel.dairy_cows.settings.save'), ['heifer_months' => '৮', 'drop_pct' => '৩০', 'notice' => '0'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(['heifer_months' => 8, 'drop_pct' => 30, 'notice' => 0, 'round_notice' => 1], DairySettings::of($this->business->refresh()));
        $this->assertSame('heifer', Cows::group(Cows::find($this->business, (string) $calf->id)));
        $this->clean($this->get(route('panel.dairy_cows.settings')));
        $this->put(route('panel.dairy_cows.settings.save'), ['heifer_months' => '2', 'drop_pct' => 'x'])->assertSessionHasErrors(['heifer_months', 'drop_pct']);
        $this->assertSame('stage', $this->dairyRefusal(fn () => Cows::change($bull, ['name' => 'রাজা', 'sex' => 'male', 'stage' => 'milking'], null)));
        $this->assertSame('not_female', $this->dairyRefusal(fn () => Cows::inMilk($bull, null, null)));
        $this->assertSame('milk_day', $this->dairyRefusal(fn () => Cows::dry($heifer, '2026-12-23', null)));
    }

    public function test_a_calf_makes_a_heifer_a_cow_and_can_be_taken_back(): void
    {
        $heifer = $this->dairyCow('রানী', ['stage' => 'heifer', 'in_milk_since' => null, 'calvings_before' => 0, 'breed' => 'শাহিওয়াল']);
        $this->clean($this->get(route('panel.dairy_cows.calf', ['mother' => $heifer->id])))->assertSee('রানী');
        $form = ['form_key' => (string) Str::uuid(), 'mother' => (string) $heifer->id, 'born_on' => '২০২৬-১২-২০', 'sex' => 'female', 'fresh' => '1', 'birth_kg' => '২৬'];
        $this->post(route('panel.dairy_cows.calf.store'), $form)->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->post(route('panel.dairy_cows.calf.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $calf = LivestockUnit::query()->with('asset')->where('mother_unit_id', $heifer->id)->sole();
        $mother = Cows::find($this->business, (string) $heifer->id);
        $this->assertSame(['বাছুর (রানী)', 'born', 'শাহিওয়াল', 'calf'], [$calf->asset->name, $calf->got, $calf->breed, Cows::group($calf)]);
        $this->assertSame(['milking', '2026-12-20', 1], [Cows::group($mother), $mother->dairy->in_milk_since->toDateString(), Cows::calvings([(string) $mother->id])[(string) $mother->id]]);
        // The page of breeding knows the calving.
        $this->assertSame([[(string) $calf->id], '2026-12-20'], [Breeding::latest($mother)->calves, Breeding::latest($mother)->result_on->toDateString()]);
        // Twins: a second calf of the day is no second calving.
        $this->post(route('panel.dairy_cows.calf.store'), ['form_key' => (string) Str::uuid(), 'sex' => 'male'] + $form)->assertSessionHasNoErrors()->assertRedirect();
        $twin = LivestockUnit::query()->with('asset')->where('mother_unit_id', $heifer->id)->whereKeyNot($calf->id)->sole();
        $this->assertSame(['বাছুর (রানী) ২', 1], [$twin->asset->name, Cows::calvings([(string) $mother->id])[(string) $mother->id]]);

        foreach ([$twin, $calf] as $wrong) {
            $this->post(route('panel.dairy_cows.remove', $wrong), ['reason' => 'ভুল করে লেখা হয়েছিল'])->assertSessionHasNoErrors()->assertRedirect(route('panel.dairy_cows.index'));
        }

        $mother = Cows::find($this->business, (string) $heifer->id);
        $this->assertSame(['heifer', null, null], [Cows::group($mother), $mother->dairy->in_milk_since, Breeding::latest($mother)]);
        // An older calf that is only put on the list changes nothing for its mother.
        $this->post(route('panel.dairy_cows.calf.store'), ['form_key' => (string) Str::uuid(), 'mother' => (string) $heifer->id, 'born_on' => '2026-05-01', 'sex' => 'male', 'fresh' => '0', 'name' => 'বড় বাছুর'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('heifer', Cows::group(Cows::find($this->business, (string) $heifer->id)));
        $bull = $this->dairyCow('রাজা', ['sex' => 'male', 'stage' => null, 'in_milk_since' => null, 'calvings_before' => 0]);
        $this->post(route('panel.dairy_cows.calf.store'), ['form_key' => (string) Str::uuid(), 'mother' => (string) $bull->id] + $form)->assertSessionHasErrors('form');
    }

    public function test_a_pregnant_cow_calves_on_the_short_form(): void
    {
        $cow = $this->dairyCow('রানী', ['stage' => 'dry', 'got_on' => '2026-01-01']);
        Breeding::serve($cow, ['form_key' => (string) Str::uuid(), 'on' => '2026-03-10', 'way' => 'ai', 'semen' => 'শাহিওয়াল ১৭'], (string) $this->user->id);
        Breeding::check($cow, ['form_key' => (string) Str::uuid(), 'on' => '2026-04-20', 'yes' => true], (string) $this->user->id);
        $this->clean($this->get(route('panel.dairy_cows.index')))->assertSee(__('dairy_cows.card.pregnant'));
        $form = ['form_key' => (string) Str::uuid(), 'mother' => (string) $cow->id, 'born_on' => '2026-12-18', 'sex' => 'male', 'fresh' => '1', 'notes' => 'সুস্থ আছে', 'colour' => 'লাল'];
        $this->post(route('panel.dairy_cows.calf.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.dairy_cows.calf.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $calf = LivestockUnit::query()->with(['asset', 'dairy'])->where('mother_unit_id', $cow->id)->sole();
        $this->assertSame(['শাহিওয়াল ১৭', 'সুস্থ আছে', 'লাল', 'calved'], [$calf->dairy->father, $calf->asset->notes, $calf->colour, Breeding::latest($cow)->result]);
        // Served again: the calf is taken back only on the page of breeding.
        Breeding::heat(Cows::find($this->business, (string) $cow->id), ['form_key' => (string) Str::uuid(), 'on' => '2026-12-21'], (string) $this->user->id);
        $this->post(route('panel.dairy_cows.remove', $calf), ['reason' => 'ভুল করে লেখা হয়েছিল'])->assertSessionHasErrors(['reason' => __('dairy_cows.errors.from_breeding')]);
    }

    public function test_the_vaccine_plan_of_a_new_cow(): void
    {
        $this->get(route('panel.dairy_cows.create'))->assertOk()->assertDontSee('plan_id', false);
        $line = ['kind' => 'vaccine', 'name' => 'ক্ষুরা রোগ', 'at_age' => 6, 'at_unit' => 'month', 'every' => 4, 'every_unit' => 'month', 'how' => null, 'remind_days' => 1, 'note' => null];
        $plan = CarePlans::save($this->business, null, ['name' => 'গাভীর তালিকা', 'used_for' => 'cow', 'is_usual' => true, 'source' => null, 'steps' => [$line]], (string) $this->user->id);
        $this->clean($this->get(route('panel.dairy_cows.create')))->assertSee('গাভীর তালিকা');
        $this->post(route('panel.dairy_cows.store'), $this->form(['name' => 'এক', 'plan_id' => '']))->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.dairy_cows.store'), $this->form(['name' => 'দুই', 'plan_id' => (string) $plan->id]))->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.dairy_cows.store'), $this->form(['name' => 'তিন', 'plan_id' => 'none']))->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.dairy_cows.store'), $this->form(['name' => 'চার', 'plan_id' => 'যা খুশি']))->assertSessionHasErrors('plan_id');
        $this->assertSame([2, 3], [CareTask::query()->count(), LivestockUnit::query()->count()]);
        $this->clean($this->get(route('panel.dairy_cows.index')))->assertSee('ক্ষুরা রোগ');
    }

    public function test_the_list_is_filtered_searched_and_printed(): void
    {
        $this->clean($this->get(route('panel.dairy_cows.index')))->assertSee(__('dairy_cows.none'));
        $a = $this->dairyCow('লালী', ['tag' => 'T-7']);
        $this->dairyCow('কালী', ['stage' => 'dry', 'dry_since' => '2026-12-01']);
        $this->milk($a, '2026-12-22', 'morning', 6.5);
        $this->milk($a, '2026-12-21', 'evening', 4);
        $this->record($a, 'treatment', ['name' => 'মক্সিলিন', 'wait' => ['milk' => 4]]);
        $this->clean($this->get(route('panel.dairy_cows.index')))->assertSee('লালী')->assertSee('কালী')->assertSee('৬.৫ লিটার')->assertSee(__('dairy_cows.card.wait', ['day' => '২৪-১২-২০২৬']));
        $this->get(route('panel.dairy_cows.index', ['group' => 'dry']))->assertOk()->assertSee('কালী')->assertDontSee('লালী');
        $this->get(route('panel.dairy_cows.index', ['q' => 't-৭']))->assertOk()->assertSee('লালী')->assertDontSee('কালী');
        $this->get(route('panel.dairy_cows.index', ['q' => ['x'], 'group' => ['y'], 'page' => 'z']))->assertOk();
        $this->clean($this->get(route('panel.dairy_cows.print')))->assertSee('লালী');
        $this->clean($this->get(route('panel.dairy_cows.card', $a)))->assertSee('T-7')->assertSee('মক্সিলিন')->assertSee('ডিসেম্বর ২০২৬');
        $this->get(route('panel.dairy_cows.export'))->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        // The same tag on another cow: a hint, no stop.
        $this->post(route('panel.dairy_cows.store'), $this->form(['name' => 'ধলা', 'tag' => 't-7']))->assertSessionHasNoErrors()->assertSessionHas('warning', __('dairy_cows.same_tag', ['name' => 'লালী']));
    }

    public function test_a_cow_is_sold_and_comes_back(): void
    {
        $cow = $this->dairyCow();
        $this->record($cow, 'treatment', ['name' => 'ওষুধ', 'wait' => ['meat' => 10]]);
        $this->clean($this->get(route('panel.dairy_cows.leave', $cow)));
        $this->clean($this->get(route('panel.dairy_cows.leave', [$cow, 'how' => 'sold'])))->assertSee('wait_ok', false);
        $form = ['form_key' => (string) Str::uuid(), 'how' => 'sold', 'done_on' => '২০২৬-১২-২২', 'price' => '৯৫,০০০', 'kg' => '২৮০', 'pay' => 'part', 'paid' => '৬০০০০', 'payment_account_id' => $this->account('1010'), 'party_name' => 'কসাই জলিল'];
        $this->post(route('panel.dairy_cows.leave.store', $cow), $form)->assertSessionHasErrors('wait_ok');
        $this->post(route('panel.dairy_cows.leave.store', $cow), $form + ['wait_ok' => '1', 'wait_reason' => 'ডাক্তার বলেছেন ঠিক আছে'])->assertSessionHasNoErrors()->assertRedirect(route('panel.dairy_cows.show', $cow));
        $this->assertSame([-9500000, 6000000, 3500000], [$this->balance('4985', $cow->asset_id), $this->balance('1010'), $this->balance('1100')]);
        $this->assertSame([0, 1], [Cows::all($this->business)->count(), Cows::all($this->business, true)->count()]);
        $this->clean($this->get(route('panel.dairy_cows.index', ['show' => 'gone'])))->assertSee('লালী');
        $this->clean($this->get(route('panel.dairy_cows.show', $cow)))->assertSee(__('dairy_cows.leave.back_title'));
        $this->get(route('panel.dairy_cows.leave', $cow))->assertNotFound();
        $this->post(route('panel.dairy_cows.back', $cow), ['reason' => 'ভুল করে বিক্রি লেখা'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame([0, 0, 0, 1], [$this->balance('4985'), $this->balance('1010'), $this->balance('1100'), Cows::all($this->business)->count()]);
        $this->assertNotNull(LivestockTrade::query()->sole()->undone_at);
        $this->post(route('panel.dairy_cows.back', $cow), ['reason' => 'আবার চাপ দিলাম ভুলে'])->assertSessionHasErrors('reason');
    }

    public function test_a_cow_dies_is_given_or_eaten(): void
    {
        $died = $this->dairyCow('প্রথম');
        $given = $this->dairyCow('দ্বিতীয়');
        $eaten = $this->dairyCow('তৃতীয়');
        $go = fn (LivestockUnit $u, string $how, array $more = []) => $this->post(route('panel.dairy_cows.leave.store', $u), $more + ['form_key' => (string) Str::uuid(), 'how' => $how, 'done_on' => '2026-12-21'])->assertSessionHasNoErrors()->assertRedirect();
        foreach (['died', 'given', 'eaten'] as $how) {
            $this->clean($this->get(route('panel.dairy_cows.leave', [$died, 'how' => $how])));
        }
        $go($died, 'died', ['cause' => 'পেট ফাঁপা']);
        $go($given, 'given', ['party_name' => 'ছোট ভাই']);
        $go($eaten, 'eaten', ['worth' => '৮০০০০']);
        $this->assertSame([Asset::RETIRED, Asset::RETIRED, Asset::RETIRED], [$died->asset->refresh()->status, $given->asset->refresh()->status, $eaten->asset->refresh()->status]);
        $this->assertSame([8000000, -8000000, 1], [$this->balance('3020'), $this->balance('4985'), Voucher::query()->count()]);

        foreach ([$died, $given, $eaten] as $u) {
            $this->clean($this->get(route('panel.dairy_cows.show', $u)));
            $this->post(route('panel.dairy_cows.back', $u), ['reason' => 'ভুল করে লেখা হয়েছে'])->assertSessionHasNoErrors()->assertRedirect();
            $this->assertSame(1, Heads::of($u)->alive);
        }

        $this->assertSame(0, $this->balance('3020'));
    }

    public function test_up_to_six_pictures(): void
    {
        $disk = (string) SellerSettings::get('paper_disk');
        Storage::fake($disk);
        $cow = $this->dairyCow();
        $pics = fn (int $n) => array_map(fn (int $i) => UploadedFile::fake()->image("cow{$i}.png", 900, 600), range(1, $n));
        $this->post(route('panel.dairy_cows.photos.store', $cow), ['photos' => $pics(4)])->assertSessionHasNoErrors()->assertRedirect();
        $cow->refresh();
        $this->assertSame([true, 3], [$cow->photo_path !== null, DairyCowPhoto::query()->count()]);
        $this->post(route('panel.dairy_cows.photos.store', $cow), ['photos' => $pics(3)])->assertSessionHasErrors('photos');
        $this->assertCount(4, Storage::disk($disk)->allFiles());
        $photo = DairyCowPhoto::query()->oldest('id')->first();
        $this->get(route('panel.dairy_cows.photos.show', [$cow, $photo]))->assertOk()->assertHeader('content-type', 'image/jpeg');
        [$old, $new] = [$cow->photo_path, $photo->path];
        $this->post(route('panel.dairy_cows.photos.first', [$cow, $photo]))->assertRedirect();
        $this->assertSame([$new, $old], [$cow->refresh()->photo_path, $photo->refresh()->path]);
        $this->post(route('panel.dairy_cows.photos.remove', $cow))->assertRedirect();
        $this->assertSame([2, false], [DairyCowPhoto::query()->count(), Storage::disk($disk)->exists($new)]);
        $this->assertNotNull($cow->refresh()->photo_path);
        $this->clean($this->get(route('panel.dairy_cows.show', $cow)));
        $this->post(route('panel.dairy_cows.photos.store', $cow), ['photos' => [UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]])->assertSessionHasErrors('photos.0');
        $other = $this->dairyCow('কালী');
        $this->get(route('panel.dairy_cows.photos.show', [$other, DairyCowPhoto::query()->first()]))->assertNotFound();
    }

    public function test_milk_stops_and_starts_with_one_press(): void
    {
        $cow = $this->dairyCow();
        $this->post(route('panel.dairy_cows.milk', $cow), ['to' => 'dry', 'since' => '২০২৬-১২-১৫'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame([0, 'dry'], [Cows::milking($this->business)->count(), DairyCow::query()->sole()->stage]);
        $this->post(route('panel.dairy_cows.milk', $cow), ['to' => 'milking', 'since' => ''])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame([1, null], [Cows::milking($this->business)->count(), DairyCow::query()->sole()->dry_since]);
        $this->post(route('panel.dairy_cows.milk', $cow), ['to' => 'bull', 'since' => '2026-12-30'])->assertSessionHasErrors(['to', 'since']);
    }

    public function test_rights_another_farm_and_the_switch(): void
    {
        $cow = $this->dairyCow();
        $key = fn (string ...$keys) => $this->only($keys);
        $key('agri.livestock.unit.view');
        $this->clean($this->get(route('panel.dairy_cows.show', $cow)))->assertDontSee(route('panel.dairy_cows.leave', $cow));
        $this->get(route('panel.dairy_cows.create'))->assertForbidden();
        $this->get(route('panel.dairy_cows.leave', $cow))->assertForbidden();
        $this->post(route('panel.dairy_cows.leave.store', $cow), ['form_key' => (string) Str::uuid(), 'how' => 'died', 'done_on' => '2026-12-21'])->assertForbidden();
        $key('agri.livestock.unit.view', 'agri.livestock.record.create');
        $this->get(route('panel.dairy_cows.leave', $cow))->assertOk()->assertSee(__('dairy_cows.leave.hows.died'))->assertDontSee(__('dairy_cows.leave.hows.sold'));
        $this->post(route('panel.dairy_cows.leave.store', $cow), ['form_key' => (string) Str::uuid(), 'how' => 'given', 'done_on' => '2026-12-21'])->assertForbidden();
        $this->post(route('panel.dairy_cows.leave.store', $cow), ['form_key' => (string) Str::uuid(), 'how' => 'died', 'done_on' => '2026-12-21'])->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.dairy_cows.back', $cow), ['reason' => 'ভুল করে লেখা হয়েছে'])->assertForbidden();

        [$user, $other] = $this->owner('dairy');
        $this->livestockOn($other);
        $this->get(route('panel.dairy_cows.show', $cow))->assertNotFound();
        $this->get(route('panel.dairy_cows.card', $cow))->assertNotFound();
        $this->post(route('panel.dairy_cows.milk', $cow), ['to' => 'dry'])->assertNotFound();
        BusinessModule::query()->withoutGlobalScopes()->where('business_id', $other->id)->where('module', 'M58')->update(['enabled' => false]);
        $this->assertContains($this->get(route('panel.dairy_cows.index'))->status(), [302, 403, 404]);
    }

    public function test_every_page_in_english(): void
    {
        $cow = $this->dairyCow('Lali', ['tag' => 'T1', 'father' => 'Straw 7', 'birth_kg' => 25]);
        Cows::calf($cow, ['form_key' => (string) Str::uuid(), 'born_on' => '2026-12-10', 'sex' => 'female', 'name' => 'Mini'], null);
        $this->milk($cow, '2026-12-21', 'morning', 5);
        $this->milk($cow, '2026-12-22', 'morning', 6);
        $gone = $this->dairyCow('Kali');
        $this->record($gone, 'death', ['heads' => 1]);
        $this->language('en');

        foreach ([route('panel.dairy_cows.index'), route('panel.dairy_cows.index', ['show' => 'gone']), route('panel.dairy_cows.create'), route('panel.dairy_cows.calf'), route('panel.dairy_cows.settings'), route('panel.dairy_cows.show', $cow), route('panel.dairy_cows.show', $gone), route('panel.dairy_cows.edit', $cow), route('panel.dairy_cows.leave', [$cow, 'how' => 'sold']), route('panel.dairy_cows.leave', [$cow, 'how' => 'died']), route('panel.dairy_cows.print'), route('panel.dairy_cows.card', $cow)] as $url) {
            $this->english($url);
        }
    }
}
