<?php

namespace App\Modules\PoultryEggs\Tests;

use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\PoultryEggs\Models\PoultryEggMove;
use App\Modules\PoultryEggs\Support\EggSheet;
use App\Modules\PoultryEggs\Support\EggStore;
use App\Modules\PoultryEggs\Support\HeadDays;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M57.04 Eggs by day and in hand. Added by hand (batch 35). */
class PoultryEggsTest extends TestCase
{
    use PoultrySetup;
    use RefreshDatabase;

    private const DAY = '2026-12-22';

    public function test_a_day_is_written_in_trays_and_put_right_in_one_step(): void
    {
        $layer = $this->flock('layer', 500);
        $this->flock('broiler', 900);
        $page = fn () => $this->get(route('panel.poultry_eggs.index'))->assertOk();
        $page()->assertSee('২ নং শেড: লেয়ার শীত')->assertDontSee('১ নং শেড: ব্রয়লার ডিসেম্বর')->assertSee('মুরগি ৫০০টি');

        $send = fn (array $morning, array $evening = []) => $this->from(route('panel.poultry_eggs.index'))->post(route('panel.poultry_eggs.store'), ['day' => self::DAY, 'rows' => [$layer->id => ['morning' => $morning, 'evening' => $evening]]]);
        $send(['trays' => '১২', 'loose' => '৭', 'broken' => '৩', 'small' => '৫', 'seen' => ''], ['loose' => '৪০'])->assertSessionHasNoErrors()->assertRedirect(route('panel.poultry_eggs.index', ['day' => self::DAY]));
        $rows = LivestockRecord::query()->where('kind', 'eggs')->standing()->get()->keyBy(fn ($r) => $r->detail('time'));
        $this->assertSame([367, 3, 5, 40], [(int) $rows['morning']->qty, $rows['morning']->detail('broken'), $rows['morning']->detail('small'), (int) $rows['evening']->qty]);
        $page()->assertSee('৪০৭টি (১৩ ট্রে ১৭টি)')->assertSee('১০০টায় ৮২টি')->assertSee('ভাঙা ৩টি');

        // The same form once more, then only the evening is changed: the morning keeps its row.
        $send(['trays' => '12', 'loose' => '7', 'broken' => '3', 'small' => '5', 'seen' => ''], ['loose' => '40'])->assertSessionHasNoErrors();
        $this->assertSame(2, LivestockRecord::query()->where('kind', 'eggs')->count());
        $send(['trays' => '12', 'loose' => '7', 'broken' => '3', 'small' => '5', 'seen' => $rows['morning']->id], ['loose' => '45', 'seen' => $rows['evening']->id])->assertSessionHasNoErrors();
        $this->assertSame([412, 2, 3], [EggStore::hand($this->business)['left'], LivestockRecord::query()->where('kind', 'eggs')->standing()->count(), LivestockRecord::query()->where('kind', 'eggs')->count()]);
        $this->assertNull($rows['morning']->fresh()->cancelled_at);
        $this->assertSame('পাতা থেকে ঠিক করা', $rows['evening']->fresh()->cancel_reason);

        // Emptied again: taken away.
        $now = LivestockRecord::query()->where('kind', 'eggs')->standing()->get()->first(fn ($r) => $r->detail('time') === 'evening');
        $send(['trays' => '12', 'loose' => '7', 'broken' => '3', 'small' => '5', 'seen' => $rows['morning']->id], ['loose' => '', 'seen' => $now->id])->assertSessionHasNoErrors();
        $this->assertSame(367, EggStore::hand($this->business)['left']);
        $send(['loose' => '10', 'small' => '11', 'seen' => $rows['morning']->id])->assertSessionHasErrors('rows.'.$layer->id.'.morning.small');
        $send(['loose' => 'abc'])->assertSessionHasErrors('rows.'.$layer->id.'.morning.loose');
        $send(['loose' => ['5']])->assertSessionHasErrors();
        $this->post(route('panel.poultry_eggs.store'), ['day' => '2026-12-10', 'rows' => [$layer->id => ['morning' => ['loose' => '5']]]])->assertSessionHasErrors('day');
        $this->post(route('panel.poultry_eggs.store'), ['day' => '2026-12-23', 'rows' => [$layer->id => ['morning' => ['loose' => '5']]]])->assertSessionHasErrors('day');
    }

    public function test_two_people_at_the_same_sheet(): void
    {
        $layer = $this->flock('layer', 200);
        $id = (string) $layer->id;
        $row = fn (?int $good, string $seen = '') => ['good' => $good, 'broken' => 0, 'small' => 0, 'seen' => $seen];
        $save = fn (array $times) => EggSheet::save($this->business, self::DAY, [$id => $times], (string) $this->user->id);
        $this->assertSame(1, $save(['morning' => $row(100), 'evening' => $row(null)]));
        $first = LivestockRecord::query()->where('kind', 'eggs')->sole()->id;

        // The other one had the empty page open: his evening goes in, his empty morning takes nothing away.
        $this->assertSame(1, $save(['morning' => $row(null), 'evening' => $row(50)]));
        // He wrote another number for the same morning: he is told.
        $this->assertSame('poultry_eggs.errors.changed', $this->no(fn () => $save(['morning' => $row(90), 'evening' => $row(null)])));
        $this->assertSame(1, $save(['morning' => $row(110, $first), 'evening' => $row(null)]));
        // The page still showed 100 and he did not touch it: 110 stays.
        $this->assertSame(0, $save(['morning' => $row(100, $first), 'evening' => $row(null)]));
        $this->assertSame(160, EggStore::hand($this->business)['left']);
    }

    public function test_hens_of_each_day_and_the_list_by_day(): void
    {
        $layer = $this->flock('layer', 100);
        $this->record($layer, 'death', ['heads' => 10, 'done_on' => '2026-12-20', 'cause' => 'জানা নেই']);
        $this->trade('sale', $layer, ['heads' => 50, 'amount_paisa' => 1000000], ['done_on' => '2026-12-21']);
        $this->assertSame(['2026-12-19' => 100, '2026-12-20' => 100, '2026-12-21' => 90, '2026-12-22' => 40], HeadDays::of([(string) $layer->id], '2026-12-19', self::DAY)[(string) $layer->id]);
        $this->eggs($layer, '2026-12-20', 50);
        $this->eggs($layer, '2026-12-21', 40, 23);
        $this->eggs($layer, self::DAY, 50);

        $this->get(route('panel.poultry_eggs.index'))->assertOk()->assertSee('মুরগির চেয়ে ডিম বেশি লেখা হয়েছে')->assertSee('<svg', false);
        $this->get(route('panel.poultry_eggs.days'))->assertOk()->assertSee('১৬৩টি (৫ ট্রে ১৩টি)')->assertSee('৭০')->assertSee('২১-১২-২০২৬');
        $this->get(route('panel.poultry_eggs.days', ['period' => 'last_month']))->assertOk()->assertSee('এই সময়ে কোনো ডিম লেখা নেই');
        $this->get(route('panel.poultry_eggs.days', ['flock' => $layer->id, 'export' => 'pdf']))->assertOk()->assertSee('লেয়ার শীত');
        $this->assertStringContainsString('লেয়ার শীত', (string) $this->get(route('panel.poultry_eggs.days', ['export' => 'csv']))->assertOk()->getContent());
        $this->get(route('panel.poultry_eggs.days', ['export' => 'xlsx']))->assertOk();
        $this->get(route('panel.poultry_eggs.index', ['day' => '2026-12-05']))->assertOk()->assertSee('এখানে শুধু দেখা যাবে')->assertDontSee('[loose]', false);
        $this->get('/panel/poultry_eggs?day[]=x&day[]=y')->assertOk();
    }

    public function test_eggs_eaten_given_broken_and_counted(): void
    {
        $layer = $this->flock('layer', 200);
        $this->eggs($layer, self::DAY, 100);
        $send = fn (array $d) => $this->post(route('panel.poultry_eggs.gone'), $d + ['form_key' => (string) Str::uuid(), 'done_on' => self::DAY]);
        $key = (string) Str::uuid();
        $send(['what' => 'broken', 'loose' => '৪', 'form_key' => $key])->assertSessionHasNoErrors();
        $send(['what' => 'broken', 'loose' => '৪', 'form_key' => $key])->assertSessionHasNoErrors();
        $send(['what' => 'home', 'loose' => '6'])->assertSessionHasNoErrors();
        $send(['what' => 'give', 'loose' => '10', 'note' => 'পাশের বাড়ি'])->assertSessionHasNoErrors();
        $this->assertSame(['picked' => 100, 'sold' => 0, 'home' => 6, 'given' => 10, 'broken' => 4, 'counted' => 0, 'left' => 80], EggStore::hand($this->business));
        $this->assertSame([2, null], [LivestockTrade::query()->count(), LivestockTrade::query()->first()->voucher_id]);
        $send(['what' => 'broken', 'loose' => '81'])->assertSessionHasErrors('pieces');
        $send(['what' => 'home'])->assertSessionHasErrors('pieces');
        $send(['what' => 'count', 'trays' => '2', 'loose' => '15'])->assertSessionHasNoErrors();
        $this->assertSame(75, EggStore::hand($this->business)['left']);
        $send(['what' => 'count', 'loose' => '75'])->assertSessionHasNoErrors()->assertSessionHas('success', 'গোনা মিলে গেছে। কিছু বদলাতে হয়নি।');
        $this->get(route('panel.poultry_eggs.index'))->assertOk()->assertSee('৭৫টি (২ ট্রে ১৫টি)')->assertSee('৫টি কম');

        $move = PoultryEggMove::query()->where('kind', 'broken')->sole();
        $this->post(route('panel.poultry_eggs.gone.cancel', $move))->assertRedirect();
        $this->post(route('panel.poultry_eggs.gone.cancel', $move))->assertRedirect();
        $this->assertSame(79, EggStore::hand($this->business)['left']);
    }

    public function test_the_days_after_a_medicine_stand_on_the_sheet(): void
    {
        $layer = $this->flock('layer', 200);
        $this->eggs($layer, self::DAY, 100);
        $this->record($layer, 'treatment', ['done_on' => '2026-12-21', 'name' => 'নমুনা ঔষধ', 'wait' => ['eggs' => 5]]);
        $this->get(route('panel.poultry_eggs.index'))->assertOk()->assertSee('২৬-১২-২০২৬ পর্যন্ত')->assertSee('name="wait_ok"', false);
        $send = fn (array $d) => $this->post(route('panel.poultry_eggs.gone'), $d + ['form_key' => (string) Str::uuid(), 'done_on' => self::DAY, 'what' => 'home', 'loose' => '3']);
        $send([])->assertSessionHasErrors('wait_ok');
        $send(['wait_ok' => '1', 'wait_reason' => 'ওষুধের আগের দিনের ডিম'])->assertSessionHasNoErrors();
        $this->assertSame(97, EggStore::hand($this->business)['left']);
    }

    public function test_every_page_in_english(): void
    {
        $layer = $this->flock('layer', 200);
        $this->eggs($layer, self::DAY, 100, 20, 3);
        $this->eggs($layer, '2026-12-21', 100);
        $this->record($layer, 'treatment', ['done_on' => '2026-12-21', 'name' => 'x', 'wait' => ['eggs' => 5]]);
        $this->record($layer, 'eggs', ['done_on' => self::DAY, 'qty' => 10]);
        EggStore::write($this->business, ['form_key' => (string) Str::uuid(), 'what' => 'count', 'pieces' => 200, 'done_on' => self::DAY], (string) $this->user->id);
        $this->get(route('panel.poultry_eggs.index'))->assertOk()->assertSee('অন্য পাতায় লেখা: ১০টি');
        $this->english([route('panel.poultry_eggs.index'), route('panel.poultry_eggs.days'), route('panel.poultry_eggs.index', ['day' => '2026-12-05']), route('panel.livestock.records.index')]);
    }

    public function test_rights_and_other_farms(): void
    {
        $layer = $this->flock('layer', 200);
        $this->eggs($layer, self::DAY, 100);
        $move = EggStore::write($this->business, ['form_key' => (string) Str::uuid(), 'what' => 'broken', 'pieces' => 2, 'done_on' => self::DAY], (string) $this->user->id);

        $farm = $this->business;
        $this->signInStaff($farm, 'data_entry');
        $this->get(route('panel.poultry_eggs.index'))->assertOk()->assertDontSee('value="home"', false)->assertSee('value="broken"', false);
        $this->post(route('panel.poultry_eggs.gone'), ['form_key' => (string) Str::uuid(), 'what' => 'home', 'loose' => 1, 'done_on' => self::DAY])->assertForbidden();

        [$this->user, $this->business] = $this->owner('poultry');
        $this->livestockOn($this->business);
        $this->get(route('panel.poultry_eggs.index'))->assertOk()->assertDontSee('২ নং শেড');
        $this->post(route('panel.poultry_eggs.store'), ['day' => self::DAY, 'rows' => [$layer->id => ['morning' => ['loose' => '5']]]])->assertNotFound();
        $this->post(route('panel.poultry_eggs.gone.cancel', $move))->assertNotFound();
        $this->assertSame(98, EggStore::hand($farm)['left']);
    }
}
