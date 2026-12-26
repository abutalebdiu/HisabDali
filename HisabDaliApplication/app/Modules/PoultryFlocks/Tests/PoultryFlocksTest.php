<?php

namespace App\Modules\PoultryFlocks\Tests;

use App\Models\BusinessModule;
use App\Models\User;
use App\Modules\CarePlans\Support\CarePlans;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Heads;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\PoultryFlocks\Database\Seeders\PoultryDemoSeeder;
use App\Modules\PoultryFlocks\Models\PoultryFlock;
use App\Modules\PoultryFlocks\Support\FlockCards;
use App\Modules\PoultryFlocks\Support\Flocks;
use App\Modules\PoultryFlocks\Support\PoultrySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M57.01 The batches of a poultry farm. Added by hand (batch 35). */
class PoultryFlocksTest extends TestCase
{
    use PoultrySetup;
    use RefreshDatabase;

    public function test_new_chicks_are_one_form_with_bangla_digits(): void
    {
        $form = ['form_key' => (string) Str::uuid(), 'shed' => '১ নং শেড', 'use' => 'broiler', 'starts_on' => '২০২৬-১২-০১', 'age_days' => '১', 'bought' => '১,০০০', 'free' => '২০', 'dead' => '৫', 'rate' => '৪০', 'pay' => 'part', 'paid' => '১০,০০০', 'payment_account_id' => $this->account('1010'),
            'party_name' => 'কাজী হ্যাচারি', 'transport' => '৫০০', 'breed' => 'Cobb 500', 'target_days' => '৩২', 'room' => 'পূর্ব পাশ'];
        $this->get(route('panel.poultry_flocks.create'))->assertOk()->assertSee('Cobb 500');
        $this->post(route('panel.poultry_flocks.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.poultry_flocks.store'), $form)->assertSessionHasNoErrors();
        $batch = LivestockBatch::query()->with(['operation', 'flock'])->sole();
        $heads = Heads::of($batch);
        $this->assertSame([1015, 1020, 5, 'ব্রয়লার, ডিসেম্বর ২০২৬', 'Cobb 500', 'কাজী হ্যাচারি'], [$heads->alive, $heads->in, $heads->dead, $batch->operation->title, $batch->breed, $batch->source]);
        $this->assertSame(['broiler', 1000, 20, 5, 32, 'পূর্ব পাশ', false], [$batch->flock->use, $batch->flock->bought, $batch->flock->free, $batch->flock->dead_arrival, $batch->flock->target_days, $batch->flock->room, $batch->flock->was_there]);
        // ৳40,000 for the chicks, ৳10,000 paid, the rest owed, ৳500 carriage in cash.
        $op = (string) $batch->operation_id;
        $this->assertSame([4000000, -3000000, -1050000], [$this->balance('5980', operation: $op), $this->balance('2010'), $this->balance('1010')]);
        $this->assertSame([1, 1], [LivestockTrade::query()->count(), LivestockUnit::query()->count()]);
        $this->assertSame([1, 22], [Flocks::age($batch, '2026-12-01'), Flocks::age($batch)]);
        $this->get(route('panel.poultry_flocks.index'))->assertOk()->assertSee('১ নং শেড')->assertSee('বয়স ২২ দিন')->assertSee('১০১৫টা আছে')->assertSee('বেচার আর ১০ দিন')->assertSee(__('poultry_flocks.now.today_not'));
        $this->get(route('panel.poultry_flocks.show', $batch))->assertOk()->assertSee('Cobb 500')->assertSee('১০১৫টা')->assertDontSee(__('poultry_flocks.now.no_price'));

        // A second flock in the same shed, with the total and no price of one.
        $this->get(route('panel.poultry_flocks.create'))->assertSee(__('poultry_flocks.form.busy_hint'));
        $second = ['form_key' => (string) Str::uuid(), 'shed' => '', 'unit_id' => $batch->livestock_unit_id, 'use' => 'sonali', 'bought' => '500', 'free' => '', 'dead' => '', 'rate' => '', 'amount' => '', 'paid' => '', 'pay' => 'now', 'transport' => '', 'party_name' => ''] + $form;
        $this->post(route('panel.poultry_flocks.store'), $second)->assertSessionHasNoErrors();
        $this->assertSame([2, 1, 1], [Flocks::running($this->business)->count(), LivestockUnit::query()->count(), LivestockTrade::query()->count()]);
        $this->assertSame(['sonali'], Flocks::layers($this->business)->map(fn ($b) => Flocks::use($b))->all());
        $late = Flocks::running($this->business)->last();
        $this->get(route('panel.poultry_flocks.show', $late))->assertOk()->assertSee(__('poultry_flocks.now.no_price'));
    }

    public function test_what_the_form_refuses(): void
    {
        $post = fn (array $with) => $this->post(route('panel.poultry_flocks.store'), $with + ['form_key' => (string) Str::uuid(), 'shed' => 'ক শেড', 'use' => 'broiler', 'starts_on' => '2026-12-01', 'bought' => '100', 'pay' => 'now', 'payment_account_id' => $this->account('1010')]);
        $post(['shed' => ''])->assertSessionHasErrors('shed');
        $post(['shed' => '', 'unit_id' => (string) Str::uuid()])->assertSessionHasErrors('unit_id');
        $post(['use' => 'cow'])->assertSessionHasErrors('use');
        $post(['use' => ['broiler']])->assertSessionHasErrors('use');
        $post(['starts_on' => '2026-12-30'])->assertSessionHasErrors('starts_on');
        $post(['bought' => ''])->assertSessionHasErrors('bought');
        $post(['bought' => '0', 'free' => '0'])->assertSessionHasErrors('bought');
        $post(['dead' => '101'])->assertSessionHasErrors('dead');
        $post(['rate' => '40', 'amount' => '5000'])->assertSessionHasErrors('amount');
        $post(['amount' => '4000', 'pay' => 'due'])->assertSessionHasErrors('party_id');
        $post(['amount' => '4000', 'pay' => 'part', 'paid' => '5000'])->assertSessionHasErrors('paid');
        $post(['plan_id' => 'যেটা খুশি'])->assertSessionHasErrors('plan_id');
        $post(['plan_id' => (string) Str::uuid()])->assertSessionHasErrors('plan_id');
        $post(['bought' => '0', 'free' => '50', 'amount' => '4000'])->assertSessionHasErrors('bought');
        // Carriage or money paid without a price would be in no book.
        $post(['transport' => '৫০০'])->assertSessionHasErrors('amount');
        $post(['pay' => 'part', 'paid' => '300'])->assertSessionHasErrors('amount');
        $this->assertSame([0, 0, 0], [LivestockBatch::query()->count(), LivestockUnit::query()->count(), PoultryFlock::query()->count()]);
        $post([])->assertSessionHasNoErrors();
        $post([])->assertSessionHasErrors('shed'); // the name is taken: choose it from the list
    }

    public function test_birds_that_were_there_before(): void
    {
        $this->get(route('panel.poultry_flocks.create', ['there' => 1]))->assertOk()->assertSee(__('poultry_flocks.fields.heads'));
        $this->post(route('panel.poultry_flocks.store'), ['form_key' => (string) Str::uuid(), 'was_there' => '1', 'shed' => 'লেয়ার ঘর', 'use' => 'layer', 'starts_on' => '2026-12-20', 'heads' => '৪৮০', 'age_days' => '২১০', 'before' => '৩,৫০,০০০'])->assertSessionHasNoErrors();
        $batch = LivestockBatch::query()->sole();
        $this->assertSame([480, 212, 35000000, true], [Heads::of($batch)->alive, Flocks::age($batch), $batch->flock->before_paisa, $batch->flock->was_there]);
        // A note, no money.
        $this->assertSame(0, DB::table('vouchers')->where('business_id', $this->business->id)->count());
        $this->get(route('panel.poultry_flocks.show', $batch))->assertOk()->assertSee('৳৩,৫০,০০০')->assertSee(__('poultry_flocks.now.before_note'));
        $edit = ['title' => 'ডিমের ব্যাচ', 'use' => 'layer', 'breed' => 'Hy-Line', 'age_days' => '২১১', 'before' => '4000', 'note' => 'ভালো আছে'];
        $this->put(route('panel.poultry_flocks.update', $batch), $edit)->assertSessionHasNoErrors();
        $batch = Flocks::find($this->business, (string) $batch->id);
        $this->assertSame(['ডিমের ব্যাচ', 'Hy-Line', 213, 400000, 'ভালো আছে'], [$batch->operation->title, $batch->breed, Flocks::age($batch), $batch->flock->before_paisa, $batch->flock->note]);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'agri.livestock.unit.flock_updated')->count());
    }

    public function test_counting_finishing_and_opening_again(): void
    {
        $batch = $this->flock();
        $this->post(route('panel.poultry_flocks.count', $batch), ['found' => '১০১০'])->assertSessionHasNoErrors();
        $this->assertSame(1010, Heads::of($batch)->alive);
        $this->trade('sale', $batch, ['heads' => 990, 'qty' => '1800', 'amount_paisa' => 27000000]);
        $close = fn (array $with) => $this->post(route('panel.poultry_flocks.close', $batch), $with + ['on' => '2026-12-22']);
        $this->get(route('panel.poultry_flocks.finish', $batch))->assertOk()->assertSee('২০টা');
        $close([])->assertSessionHasErrors('left_reason');
        $close(['home' => '21'])->assertSessionHasErrors('home');
        $close(['on' => '2026-12-20', 'left_reason' => 'পরীক্ষা'])->assertSessionHasErrors('on');
        $this->assertSame(20, Heads::of($batch)->alive);
        $close(['home' => '৬', 'given' => '৪', 'dead' => '৩', 'left_reason' => 'গুনতে ভুল হয়েছিল'])->assertSessionHasNoErrors();
        $heads = Heads::of($batch);
        $this->assertSame([0, 6, 4, 8, 7], [$heads->alive, $heads->home, $heads->given, $heads->dead, $heads->other]);
        $this->assertSame([0, 1], [Flocks::running($this->business)->count(), Flocks::all($this->business)->count()]);
        $this->get(route('panel.poultry_flocks.index'))->assertOk()->assertSee(__('poultry_flocks.finished'));
        $this->get(route('panel.poultry_flocks.finish', $batch))->assertRedirect(route('panel.poultry_flocks.show', $batch));
        $this->get(route('panel.poultry_flocks.show', $batch))->assertOk()->assertSee(__('poultry_flocks.do.reopen'));
        $this->post(route('panel.poultry_flocks.reopen', $batch), ['reason' => 'ভুল করে শেষ করা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame(7, Heads::of($batch)->alive);
        $this->assertCount(1, Flocks::running($this->business));
    }

    public function test_eating_the_last_ones_while_a_medicine_still_waits(): void
    {
        $batch = $this->flock(['bought' => 20, 'free' => 0, 'dead' => 0, 'amount_paisa' => 80000]);
        $this->record($batch, 'treatment', ['name' => 'ওষুধ (নমুনা)', 'source' => 'none', 'wait' => ['meat' => 7]]);
        $this->get(route('panel.poultry_flocks.finish', $batch))->assertOk()->assertSee('name="wait_ok"', false);
        $close = fn (array $with) => $this->post(route('panel.poultry_flocks.close', $batch), $with + ['on' => '2026-12-22', 'home' => '20']);
        $close([])->assertSessionHasErrors('wait_ok');
        $close(['wait_ok' => '1'])->assertSessionHasErrors('wait_reason');
        $this->assertSame(20, Heads::of($batch)->alive);
        $close(['wait_ok' => '1', 'wait_reason' => 'ডাক্তার অনুমতি দিয়েছেন'])->assertSessionHasNoErrors();
        $this->assertSame([0, 20], [Heads::of($batch)->alive, Heads::of($batch)->home]);
    }

    public function test_another_farm_and_rights(): void
    {
        $batch = $this->flock();
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.poultry_flocks.show', $batch))->assertOk()->assertDontSee('৪০,০০০')->assertDontSee(route('panel.poultry_flocks.finish', $batch));
        $this->get(route('panel.poultry_flocks.create'))->assertForbidden();
        $this->post(route('panel.poultry_flocks.count', $batch), ['found' => '1'])->assertForbidden();
        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.poultry_flocks.index'))->assertOk()->assertDontSee(route('panel.poultry_flocks.create'));

        [, $other] = $this->owner('poultry');
        $this->livestockOn($other);

        foreach (['show', 'edit', 'finish'] as $page) {
            $this->get(route('panel.poultry_flocks.'.$page, $batch))->assertNotFound();
        }

        $this->put(route('panel.poultry_flocks.update', $batch), ['title' => 'ক', 'use' => 'layer'])->assertNotFound();
        $this->post(route('panel.poultry_flocks.close', $batch), ['on' => '2026-12-22', 'left_reason' => 'পরীক্ষা'])->assertNotFound();
        $this->post(route('panel.poultry_flocks.store'), ['form_key' => (string) Str::uuid(), 'unit_id' => $batch->livestock_unit_id, 'use' => 'broiler', 'starts_on' => '2026-12-20', 'bought' => '10'])->assertSessionHasErrors('unit_id');
        BusinessModule::query()->where('business_id', $other->id)->where('module', 'M57')->update(['enabled' => false]);
        $this->freshAccess();
        $this->assertNotSame(200, $this->get(route('panel.poultry_flocks.index'))->getStatusCode());
    }

    public function test_pages_in_both_languages_and_few_queries(): void
    {
        $batch = $this->flock(['note' => 'নোট']);
        $done = $this->flock(['use' => 'duck']);
        Flocks::finish($this->business, $done, '2026-12-22', ['left_reason' => 'পরীক্ষা'], (string) $this->user->id);

        foreach (['bn', 'en'] as $locale) {
            $this->language($locale);
            $this->get(route('panel.poultry_flocks.index'))->assertSee($locale === 'en' ? 'Batches of birds' : 'মুরগির ব্যাচ');

            foreach ([route('panel.poultry_flocks.index'), route('panel.poultry_flocks.create'), route('panel.poultry_flocks.create', ['there' => 1]), route('panel.poultry_flocks.show', $batch), route('panel.poultry_flocks.show', $done), route('panel.poultry_flocks.edit', $batch), route('panel.poultry_flocks.finish', $batch)] as $url) {
                $this->clean($this->get($url));
            }
        }

        $count = function (): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            FlockCards::of(Flocks::all($this->business));

            return count(DB::getQueryLog());
        };
        $few = $count();
        $this->flock();
        $this->flock();
        $this->assertSame($few, $count());
    }

    public function test_a_plan_of_vaccines_begins_with_the_flock(): void
    {
        $plan = CarePlans::save($this->business, null, ['name' => 'ব্রয়লারের তালিকা', 'used_for' => 'broiler', 'is_usual' => true, 'steps' => [['kind' => 'vaccine', 'name' => 'গামবোরো', 'at_age' => 24, 'at_unit' => 'day', 'remind_days' => 1]]], (string) $this->user->id);
        $this->get(route('panel.poultry_flocks.create'))->assertOk()->assertSee('ব্রয়লারের তালিকা');
        $usual = $this->flock(['plan_id' => null]);
        $chosen = $this->flock(['plan_id' => (string) $plan->id, 'use' => 'layer']);
        $none = $this->flock();
        $cards = FlockCards::of(Flocks::running($this->business));
        $this->assertSame([['name' => 'গামবোরো', 'on' => '2026-12-24'], ['name' => 'গামবোরো', 'on' => '2026-12-24'], null], array_map(fn ($b) => $cards[(string) $b->id]['next'], [$usual, $chosen, $none]));
        $this->get(route('panel.poultry_flocks.index'))->assertOk()->assertSee('সামনের টিকা: গামবোরো');
    }

    public function test_the_demo_farm_can_be_made_twice(): void
    {
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(PoultryDemoSeeder::class);
        $farm = PoultryDemoSeeder::business();
        $made = fn () => DB::table('livestock_records')->where('business_id', $farm->id)->count();
        $before = $made();
        $this->seed(PoultryDemoSeeder::class);
        $this->assertSame([$before, 3, 2], [$made(), Flocks::all($farm)->count(), Flocks::running($farm)->count()]);
        $this->assertSame([210, 24], Flocks::running($farm)->map(fn ($b) => Flocks::age($b))->sortDesc()->values()->all());
    }

    public function test_the_words_and_the_settings_agree(): void
    {
        $words = fn (string $locale) => require app_path('Modules/PoultryFlocks/lang/'.$locale.'/poultry_flocks.php');
        $this->assertSame(array_keys(Arr::dot($words('bn'))), array_keys(Arr::dot($words('en'))));
        $this->assertStringNotContainsString('—', implode(' ', Arr::flatten([$words('bn'), $words('en')])));
        $this->assertSame((array) PoultrySettings::get('uses'), array_keys($words('bn')['uses']));
    }
}
