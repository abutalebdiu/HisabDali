<?php

namespace App\Modules\PoultryDaily\Tests;

use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Notifications\Models\Notification;
use App\Modules\PoultryDaily\Support\Cards\FarmTodayCard;
use App\Modules\PoultryDaily\Support\EveningNotice;
use App\Modules\PoultryDaily\Support\FarmChoices;
use App\Modules\PoultryDaily\Support\FlockDays;
use App\Modules\PoultryFlocks\Support\Flocks;
use App\Modules\PoultryFlocks\Tests\PoultrySetup;
use App\Modules\Reports\Support\ReportPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M57.02 The book of a flock by day, deaths, the empty sheet, the notice in the evening. Added by hand (batch 35). */
class PoultryBookTest extends TestCase
{
    use PoultrySetup;
    use RefreshDatabase;

    public function test_the_book_by_day_on_the_page_on_paper_and_in_excel(): void
    {
        $batch = $this->flock();
        $this->record($batch, 'feed', ['qty' => 60, 'unit' => 'kg', 'source' => 'none']);
        $this->record($batch, 'feed', ['qty' => 1, 'unit' => 'bag', 'source' => 'none']);
        $this->record($batch, 'weight', ['qty' => 0.5, 'sample' => 10, 'done_on' => '2026-12-14']);
        $this->record($batch, 'weight', ['qty' => 1, 'sample' => 10]);
        $this->record($batch, 'weight', ['qty' => 1.4, 'sample' => 30]);
        $rows = FlockDays::of($batch);
        $this->assertSame([22, '2026-12-01', 60.0, ['bag' => 1.0], 1.3, false], [count($rows), array_key_first($rows), $rows['2026-12-20']['feed'], $rows['2026-12-20']['feed_other'], $rows['2026-12-20']['weight'], $rows['2026-12-19']['written']]);
        $this->get(route('panel.poultry_daily.show', $batch))->assertOk()->assertSee('৬০ কেজি + ১ বস্তা')->assertSee(__('poultry_daily.table.weights'));
        $this->get(route('panel.poultry_daily.show', ['batch' => $batch, 'export' => 'pdf']))->assertOk()->assertSee('৬০ কেজি + ১ বস্তা');
        $file = $this->get(route('panel.poultry_daily.show', ['batch' => $batch, 'export' => 'xlsx']))->assertOk();
        $this->assertStringContainsString('.xlsx', (string) $file->headers->get('content-disposition'));
        $this->get(route('panel.poultry_daily.blank', $batch))->assertOk()->assertSee(__('poultry_daily.blank.feed_am'))->assertDontSee('<th>'.__('poultry_daily.blank.eggs').'</th>', false);
        $layers = $this->flock(['use' => 'layer']);
        $this->get(route('panel.poultry_daily.blank', $layers))->assertOk()->assertSee('<th>'.__('poultry_daily.blank.eggs').'</th>', false);

        // A finished flock ends on its last day.
        $this->clockAt('2026-12-25 12:00');
        Flocks::finish($this->business, $batch, '2026-12-23', ['left_reason' => 'পরীক্ষা'], (string) $this->user->id);
        $this->assertSame('2026-12-23', array_key_last(FlockDays::of(Flocks::find($this->business, (string) $batch->id))));
        $this->get(route('panel.poultry_daily.blank', $batch))->assertNotFound();
    }

    public function test_deaths_with_causes(): void
    {
        $batch = $this->flock();
        $form = ['form_key' => (string) Str::uuid(), 'batch' => (string) $batch->id, 'done_on' => '২০২৬-১২-২১', 'heads' => '৪', 'cause' => 'গরমে'];
        $this->post(route('panel.poultry_deaths.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.poultry_deaths.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.poultry_deaths.store'), ['form_key' => (string) Str::uuid(), 'heads' => '2', 'lost' => '1', 'cause' => ''] + $form)->assertSessionHasNoErrors();
        $this->assertSame([1009, 11], [Heads::of($batch)->alive, Heads::of($batch)->dead]);
        $page = $this->get(route('panel.poultry_deaths.index'))->assertOk()->assertSee('গরমে')->assertSee(__('poultry_daily.deaths.lost'))->assertSee(__('poultry_daily.deaths.bury'));
        $page->assertSee(__('poultry_daily.deaths.dead_of', ['in' => '১০২০', 'dead' => '১১', 'pct' => '১.১']));
        $this->get(route('panel.poultry_deaths.index', ['export' => 'xlsx']))->assertOk();
        $this->get(route('panel.poultry_deaths.index', ['export' => 'pdf', 'batch' => $batch->id]))->assertOk()->assertSee('গরমে');
        $this->post(route('panel.poultry_deaths.store'), ['form_key' => (string) Str::uuid(), 'heads' => '5000'] + $form)->assertSessionHasErrors('heads');
        $this->post(route('panel.poultry_deaths.store'), ['form_key' => (string) Str::uuid(), 'batch' => (string) Str::uuid()] + $form)->assertSessionHasErrors('batch');
        // Many at once: tell the office.
        $this->post(route('panel.poultry_deaths.store'), ['form_key' => (string) Str::uuid(), 'heads' => '30', 'done_on' => '2026-12-22'] + $form)->assertSessionHasNoErrors();
        $this->get(route('panel.poultry_deaths.index'))->assertOk()->assertSee('প্রাণিসম্পদ অফিসে');
        $this->get(route('panel.poultry_flocks.show', $batch))->assertOk()->assertSee('প্রাণিসম্পদ অফিসে');

        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.poultry_deaths.index'))->assertOk()->assertDontSee('name="heads"', false);
        $this->post(route('panel.poultry_deaths.store'), $form)->assertForbidden();
        [, $other] = $this->owner('poultry');
        $this->livestockOn($other);
        $this->get(route('panel.poultry_deaths.index'))->assertOk()->assertDontSee('গরমে</span>', false);
        $this->get(route('panel.poultry_deaths.index', ['batch' => $batch->id]))->assertOk()->assertDontSee('উত্তর শেড');
        $this->post(route('panel.poultry_deaths.store'), ['form_key' => (string) Str::uuid()] + $form)->assertSessionHasErrors('batch');
    }

    public function test_the_notice_of_the_evening_comes_once(): void
    {
        $all = fn () => Notification::query()->where('type', EveningNotice::TYPE)->where('channel', Notification::IN_APP)->get();
        $this->clockAt('2026-12-22 20:00');
        $this->assertSame(0, EveningNotice::run());
        $this->flock(['starts_on' => '2026-12-22']); // came today
        $this->assertSame(0, EveningNotice::run());
        $batch = $this->flock();
        $this->assertSame(1, EveningNotice::run());
        EveningNotice::run();
        $this->assertCount(1, $all());
        $this->assertStringContainsString(Flocks::name(Flocks::find($this->business, (string) $batch->id)), $all()->first()->body);

        $this->clockAt('2026-12-23 20:00');
        Flocks::running($this->business)->each(fn ($b) => $this->record($b, 'drink', ['qty' => 5, 'done_on' => '2026-12-23']));
        $this->assertSame(0, EveningNotice::run());
        $this->clockAt('2026-12-24 20:00');
        FarmChoices::save($this->business, ['bag_kg' => null, 'notice' => false]);
        $this->assertSame(0, EveningNotice::run());
        FarmChoices::save($this->business, ['bag_kg' => null, 'notice' => true]);
        $this->assertSame(1, EveningNotice::run());
        $this->assertStringContainsString('২টা', $all()->last()->body);
    }

    public function test_the_dashboard_of_a_poultry_farm(): void
    {
        $this->get(route('panel.home'))->assertOk()->assertSee(__('panel.dashboard.first.poultry_flocks'))->assertSee(route('panel.poultry_flocks.create'));
        $batch = $this->flock();
        $this->record($batch, 'death', ['heads' => 2, 'done_on' => '2026-12-22']);
        $card = (new FarmTodayCard)->card($this->business, $this->user, ReportPeriod::make('today'), true);
        $this->assertSame(['১০১৩', '২', '০'], array_column($card['figures'], 'value'));
        $this->get(route('panel.home'))->assertOk()->assertSee(__('poultry_daily.card.alive'));
    }

    public function test_pages_in_both_languages(): void
    {
        $batch = $this->flock(['use' => 'layer']);
        $this->record($batch, 'drink', ['qty' => 200, 'done_on' => '2026-12-22']);
        $this->record($batch, 'eggs', ['qty' => 100, 'done_on' => '2026-12-22']);
        $this->record($batch, 'death', ['heads' => 1, 'done_on' => '2026-12-22']);

        foreach (['bn', 'en'] as $locale) {
            $this->language($locale);
            $this->get(route('panel.poultry_daily.index'))->assertSee($locale === 'en' ? 'Daily sheet' : 'রোজের খাতা');

            foreach ([route('panel.poultry_daily.index'), route('panel.poultry_daily.show', $batch), route('panel.poultry_daily.blank', $batch), route('panel.poultry_daily.show', ['batch' => $batch, 'export' => 'pdf']), route('panel.poultry_deaths.index'), route('panel.poultry_deaths.index', ['export' => 'pdf']), route('panel.poultry_flocks.show', $batch),
                route('panel.livestock.records.show', LivestockRecord::query()->where('kind', 'drink')->first()), route('panel.livestock.records.create', ['of' => 'b-'.$batch->id, 'kind' => 'drink'])] as $url) {
                $this->clean($this->get($url));
            }
        }
    }

    public function test_the_words_agree(): void
    {
        $words = fn (string $locale) => require app_path('Modules/PoultryDaily/lang/'.$locale.'/poultry_daily.php');
        $this->assertSame(array_keys(Arr::dot($words('bn'))), array_keys(Arr::dot($words('en'))));
        $this->assertStringNotContainsString('—', implode(' ', Arr::flatten([$words('bn'), $words('en')])));
    }
}
