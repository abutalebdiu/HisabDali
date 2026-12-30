<?php

namespace App\Modules\FishDaily\Tests;

use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\FishDaily\Support\EveningNotice;
use App\Modules\FishDaily\Support\FarmChoices;
use App\Modules\FishDaily\Support\FishBook;
use App\Modules\FishDaily\Support\FishDailySettings;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Notifications\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M85.03 The report, the notice of the evening, who sees what, and the words of every page. Added by hand (batch 47). */
class FishDailyPagesTest extends TestCase
{
    use FishDailySetup;
    use PageWalk;
    use RefreshDatabase;

    private const PAGES = ['index', 'together', 'care', 'care.create', 'weights', 'deaths', 'costs', 'costs.create', 'report'];

    public function test_the_report_by_pond_by_thing_and_by_month(): void
    {
        FarmChoices::save($this->business, ['bag_kg' => 25]);
        $big = $this->fish('বড় পুকুর', 20, ['starts_on' => '2026-11-10']);
        $small = $this->fish('ছোট পুকুর', 10);
        $cash = ['source' => 'bought', 'pay' => 'now', 'payment_account_id' => $this->account('1010')];
        $this->record($big, 'feed', ['done_on' => '2026-11-20', 'name' => 'স্টার্টার', 'qty' => '50', 'unit' => 'kg']);
        $this->record($big, 'feed', ['name' => 'গ্রোয়ার', 'qty' => '75', 'unit' => 'kg', 'cost_paisa' => 450000] + $cash);
        $this->record($small, 'feed', ['name' => 'গ্রোয়ার', 'qty' => '25', 'unit' => 'kg']);
        $this->record($small, 'treatment', ['name' => 'পটাশ', 'qty' => '200', 'unit' => 'gram', 'cost_paisa' => 5000] + $cash);
        $this->record($big->unit, 'water', ['done_on' => '2026-11-05', 'work' => 'lime', 'qty' => '20', 'unit' => 'kg']);
        $this->record($small, 'death', ['heads' => 5]);
        $this->record($big, 'weight', ['qty' => '0.4', 'sample' => 10]);

        $december = FishBook::of($this->business, '2026-12-01', '2026-12-31');
        $this->assertSame([100.0, 4.0, 5, ['feed' => 450000, 'care' => 5000, 'other' => 0]], array_values($december['sum']));
        $this->assertSame(['গ্রোয়ার', 'পটাশ'], array_column($december['goods'], 'name'));
        $this->assertSame([100.0, 4.0, 2], [$december['goods'][0]['qty'], $december['goods'][0]['bags'], $december['goods'][0]['times']]);
        $whole = FishBook::of($this->business, '2026-11-10', '2026-12-31', $big);
        $this->assertSame([125.0, ['2026-11', '2026-12']], [$whole['sum']['feed'], array_keys($whole['months'])]);
        $november = FishBook::of($this->business, '2026-11-01', '2026-11-30');
        $this->assertStringContainsString('২০ কেজি', implode(' ', array_map(fn ($r) => FishBook::careText($r, ['lime']), $november['rows'])));

        $this->get(route('panel.fish_daily.report'))->assertOk()->assertSee('গ্রোয়ার')->assertSee('৳৪,৫০০')->assertSee('৪০০ গ্রাম');
        $this->get(route('panel.fish_daily.report', ['batch' => $big->id]))->assertOk()->assertSee('স্টার্টার')->assertSee('১২৫ কেজি');
        $this->get(route('panel.fish_daily.report', ['export' => 'xlsx']))->assertOk();
        $this->get(route('panel.fish_daily.report', ['batch' => $big->id, 'export' => 'pdf']))->assertOk();
        // What is taken back is out of it.
        $this->post(route('panel.livestock.records.cancel', $this->there('treatment')->sole()), ['reason' => 'ভুল করে লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame(0, FishBook::of($this->business, '2026-12-01', '2026-12-31')['sum']['money']['care']);
    }

    public function test_the_notice_of_the_evening_comes_once(): void
    {
        $all = fn () => Notification::query()->where('type', EveningNotice::TYPE)->where('channel', Notification::IN_APP)->get();
        $this->water('খালি পুকুর');
        $this->fish('আজকের পুকুর', 10, ['starts_on' => $this->today]);
        $this->assertSame(0, EveningNotice::run());
        $batch = $this->fish();
        $this->assertSame(1, EveningNotice::run());
        EveningNotice::run();
        $this->assertCount(1, $all());
        $this->assertStringContainsString('বড় পুকুর', $all()->first()->body);

        $this->clockAt('2026-12-23 20:00');
        $this->record($batch, 'treatment', ['name' => 'ঔষধ', 'done_on' => '2026-12-23']);
        $this->assertSame(1, EveningNotice::run()); // the other pond
        $this->clockAt('2026-12-24 20:00');
        $this->post(route('panel.fish_daily.choices'), ['bag_kg' => '২০'])->assertSessionHasNoErrors();
        $this->assertSame(['bag_kg' => 20.0, 'notice' => false], FarmChoices::of($this->business));
        $this->assertSame(0, EveningNotice::run());
    }

    public function test_a_helper_sees_no_money_and_changes_only_his_own(): void
    {
        $batch = $this->fish();
        $feed = $this->record($batch, 'feed', ['done_on' => $this->today, 'name' => 'গ্রোয়ার', 'qty' => '10', 'unit' => 'kg', 'source' => 'bought', 'cost_paisa' => 77700, 'pay' => 'now', 'payment_account_id' => $this->account('1010')]);
        $this->signInStaff($this->business, 'data_entry');

        foreach (['index', 'care', 'weights', 'deaths', 'report'] as $page) {
            $this->get(route('panel.fish_daily.'.$page))->assertOk()->assertDontSee('৳')->assertDontSee('৭৭৭');
        }

        $this->get(route('panel.fish_daily.costs'))->assertForbidden();
        $this->post(route('panel.fish_daily.costs.store'))->assertForbidden();
        $this->post(route('panel.fish_daily.choices'), ['bag_kg' => '5'])->assertForbidden();
        $id = (string) $batch->id;
        $this->sheet([$id => ['feed' => '11', 'was' => ['feed' => (string) $feed->id]]])->assertSessionHasErrors('rows.'.$id);
        $this->sheet([$id => ['feed' => '1', 'from' => 'bought', 'cost' => '10']])->assertSessionHasErrors("rows.{$id}.from");
        $this->sheet([$id => ['dead' => '1']])->assertSessionHasNoErrors();
        $this->sheet([$id => ['dead' => '2', 'was' => ['dead' => (string) $this->there('death')->sole()->id]]])->assertSessionHasNoErrors();
        $this->assertSame(398, Heads::of($batch)->alive);

        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.fish_daily.index'))->assertOk()->assertDontSee('name="rows[', false);
        $this->sheet([$id => ['dead' => '1']])->assertForbidden();
        $this->post(route('panel.fish_daily.care.store'))->assertForbidden();
    }

    public function test_another_farm_sees_nothing_and_without_the_module_nothing_opens(): void
    {
        $batch = $this->fish();
        [, $other] = $this->owner('fish');
        $this->livestockOn($other);
        $this->get(route('panel.fish_daily.index'))->assertOk()->assertDontSee('বড় পুকুর');
        $this->get(route('panel.fish_daily.blank', $batch->id))->assertNotFound();
        $this->get(route('panel.fish_daily.report', ['batch' => $batch->id]))->assertOk()->assertDontSee('বড় পুকুর');
        $this->sheet([(string) $batch->id => ['dead' => '1']])->assertSessionHasErrors('rows');
        $this->post(route('panel.fish_daily.care.join', $batch->id))->assertSessionHasErrors();
        $this->assertSame(400, Heads::of($batch)->alive);

        $this->owner('dairy');
        $this->assertContains($this->get(route('panel.fish_daily.index'))->status(), [302, 403, 404]);
    }

    public function test_every_page_in_both_languages(): void
    {
        foreach (self::PAGES as $page) {
            $this->get(route('panel.fish_daily.'.$page))->assertOk(); // without any data
        }

        FarmChoices::save($this->business, ['bag_kg' => 25]);
        $big = $this->fish('Big pond', 20, ['title' => 'Winter', 'rows' => [['name' => 'Rui', 'heads' => 300, 'kg' => 6], ['name' => 'Katla', 'heads' => 100, 'kg' => 3]]]);
        $small = $this->fish('Small pond', 10, ['title' => 'Winter two', 'rows' => [['name' => 'Rui', 'heads' => 50]]]);
        $this->water('Empty pond', 5);
        $this->record($small->unit, 'water', ['done_on' => '2026-11-28', 'work' => 'lime', 'name' => 'Lime', 'qty' => '5', 'unit' => 'kg', 'by_whom' => 'Office']);
        $this->sheet([(string) $big->id => ['feed' => '5', 'morning' => '2', 'name' => 'Starter', 'dead' => '30', 'cause' => 'Heat', 'look' => 'clear', 'note' => 'fine']])->assertSessionHasNoErrors();
        $this->record($big, 'weight', ['done_on' => '2026-12-10', 'qty' => '0.1', 'sample' => 5]);
        $this->record($big, 'weight', ['qty' => '0.2', 'sample' => 5]);
        $this->record($big, 'treatment', ['done_on' => $this->today, 'name' => 'Powder', 'wait' => ['fish' => 3]]);
        $this->post(route('panel.fish_daily.costs.store'), ['form_key' => (string) Str::uuid(), 'done_on' => $this->today, 'kind' => 'power', 'words' => 'Pump', 'cost' => '90', 'pay' => 'now', 'payment_account_id' => $this->account('1010'), 'ponds' => [(string) $big->livestock_unit_id], 'how' => 'alike'])->assertSessionHasNoErrors();
        $names = ['Big pond', 'Small pond', 'Empty pond', 'Winter two', 'Winter', 'Rui', 'Katla', 'Starter', 'Lime', 'Office', 'Heat', 'fine', 'Powder', 'Pump', (string) $this->business->name, (string) $this->user->name];

        $this->get(route('panel.fish_daily.index')); // the word after the last form is read

        foreach (['en', 'bn'] as $locale) {
            $this->user->forceFill(['locale' => $locale])->save();
            $walk = $this->walkPages([route('panel.fish_daily.index'), route('panel.fish_daily.together'), route('panel.fish_daily.blank', $big), route('panel.fish_daily.report', ['batch' => $big->id])], '#^/panel/fish_daily#', $locale, $names);
            $this->assertSame([], $walk['faults']);
            $this->assertGreaterThan(9, $walk['pages']);
        }
    }

    public function test_the_words_agree(): void
    {
        $read = fn (string $l) => Arr::dot(require app_path("Modules/FishDaily/lang/{$l}/fish_daily.php"));
        $this->assertSame(array_keys($read('bn')), array_keys($read('en')));

        foreach ($read('bn') as $key => $text) {
            preg_match_all('/:[a-z]+/', $text, $bn);
            preg_match_all('/:[a-z]+/', $read('en')[$key], $en);
            $this->assertSame(collect($bn[0])->sort()->values()->all(), collect($en[0])->sort()->values()->all(), $key);
        }
        foreach ((array) FishDailySettings::get('looks') as $look) {
            $this->assertStringNotContainsString('fish_daily.', __('fish_daily.looks.'.$look));
        }
    }
}
