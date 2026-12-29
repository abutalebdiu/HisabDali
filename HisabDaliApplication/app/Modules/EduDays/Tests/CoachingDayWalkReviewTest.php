<?php

namespace App\Modules\EduDays\Tests;

use App\Modules\EduDays\Models\EduPresence;
use App\Modules\EduDays\Models\EduSession;
use App\Modules\EduMessages\Support\MessageSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M74.03 The attendance of a coaching centre on the phone: a form that is refused keeps every mark, midnight, the last day of a month, a big batch, and what an SMS that may not be read says of itself. Review of batch 44. */
class CoachingDayWalkReviewTest extends TestCase
{
    use DaySetup;
    use RefreshDatabase;

    private function at(string $page, mixed $with = []): string
    {
        return route('panel.coaching_days.'.$page, $with);
    }

    public function test_a_refused_form_keeps_every_mark(): void
    {
        $batch = $this->batch('ব্যাচ ক');
        $this->lesson($batch);
        [$a, $b, $c] = array_map(fn (string $n) => $this->admit($batch->group, $n), ['নমুনা রাফি', 'নমুনা মিতু', 'নমুনা সুমন']);
        $lesson = $this->at('lesson', ['group' => $batch->group_id, 'day' => '2027-01-11', 'from' => '17:00']);
        $form = $this->dayForm($batch, '2027-01-11', ['until' => '16:00', 'presences' => [(string) $a->id => 'late', (string) $b->id => 'absent', (string) $c->id => 'told']]);
        $this->from($lesson)->post($this->at('store'), $form)->assertRedirect($lesson)->assertSessionHasErrors();
        $page = (string) $this->get($lesson)->assertOk()->getContent();

        foreach ([[$a, 'late'], [$b, 'absent'], [$c, 'told']] as [$who, $state]) {
            $this->assertMatchesRegularExpression('/name="presences\['.$who->id.'\]" value="'.$state.'"[^>]*checked/', $page, $state);
        }

        $this->assertSame(0, EduSession::query()->count());
    }

    public function test_an_extra_lesson_that_is_refused_stays_an_extra_lesson(): void
    {
        $batch = $this->batch('ব্যাচ ক');
        $this->admit($batch->group, 'নমুনা রাফি');
        $at = $this->at('lesson', ['extra' => '1', 'group' => $batch->group_id, 'day' => '2027-01-12', 'from' => '09:00', 'until' => '10:00']);
        $this->get($at)->assertOk();
        $this->from($at)->post($this->at('store'), $this->dayForm($batch, '2027-01-12', ['extra' => '1', 'from' => '09:00', 'until' => '10:00', 'state' => 'missed']))->assertRedirect($at)->assertSessionHasErrors('why');
        $this->get($at)->assertOk()->assertSee('name="extra" value="1"', false);
        $this->post($this->at('store'), $this->dayForm($batch, '2027-01-12', ['extra' => '1', 'from' => '09:00', 'until' => '10:00', 'presences' => ['absent']]))->assertSessionHasNoErrors();
        // Written: the same address and the one of the day's list both open it.
        $this->get($at)->assertOk();
        $this->get($this->at('lesson', ['group' => $batch->group_id, 'day' => '2027-01-12', 'from' => '09:00']))->assertOk()->assertSee((string) EduSession::query()->sole()->getKey());
    }

    public function test_just_after_midnight_on_the_first_of_the_month(): void
    {
        $batch = $this->batch('ব্যাচ ক');
        $this->lesson($batch, ['sun', 'mon'], '20:00', '21:30');
        $child = $this->admit($batch->group, 'নমুনা রাফি');
        $this->clock('2027-02-01 00:20');
        // Last evening's lesson is written now: it belongs to January.
        $this->get($this->at('index'))->assertOk();
        $this->get($this->at('index', ['day' => '2027-01-31']))->assertOk()->assertSee('হাজিরা নিন');
        $this->post($this->at('store'), $this->dayForm($batch, '2027-01-31', ['from' => '20:00', 'until' => '21:30', 'presences' => [(string) $child->id => 'absent']]))->assertSessionHasNoErrors();
        $this->get($this->at('sheet', ['group' => $batch->group_id, 'month' => '2027-01']))->assertOk()->assertSee('৩১');
        $this->assertSame('2027-01-31', EduSession::query()->sole()->day->toDateString());
    }

    public function test_a_big_batch_asks_the_database_no_more_often(): void
    {
        $batch = $this->batch('ব্যাচ ক');
        $this->lesson($batch);
        $asks = function (string $url): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($url)->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $add = fn (int $n) => array_map(fn (int $i) => $this->admit($batch->group, 'নমুনা '.$i), range(1, $n));
        $add(2);
        $this->writeDay($batch, '2027-01-11', ['presences' => ['present']]);
        $pages = array_map(fn (string $url) => $url, [
            'day' => $this->at('index', ['day' => '2027-01-11']), 'today' => $this->at('index'), 'lesson' => $this->at('lesson', ['group' => $batch->group_id, 'day' => '2027-01-11', 'from' => '17:00']),
            'new' => $this->at('lesson', ['group' => $batch->group_id, 'day' => '2027-01-02', 'from' => '17:00']), 'sheet' => $this->at('sheet', ['group' => $batch->group_id, 'month' => '2027-01']), 'print' => $this->at('sheet.print', ['group' => $batch->group_id, 'month' => '2027-01']), 'profit' => route('panel.coaching_profit.index'), 'home' => route('panel.home'),
        ]);
        array_map($asks, $pages);
        $few = array_map($asks, $pages);
        $add(38);

        foreach (['2027-01-04', '2027-01-06', '2027-01-09'] as $day) {
            $this->writeDay($batch, $day, ['late' => true, 'presences' => ['absent']]);
        }

        $many = array_map($asks, $pages);
        $this->assertSame([], array_filter(array_map(fn (int $a, int $b) => $b > $a + 3 ? $a.' => '.$b : null, $few, $many)));
        // Forty marks are written without a question for each.
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->post($this->at('store'), $this->dayForm($batch, '2027-01-02', ['presences' => ['present']]))->assertSessionHasNoErrors();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertLessThan(90, $n);
        $this->assertGreaterThan(100, EduPresence::query()->count());
    }

    public function test_an_sms_that_may_not_be_read_says_which_kind_it_is(): void
    {
        $kept = [(string) __('edu_messages.hidden'), (string) __('edu_messages.hidden_absent')];
        $this->assertStringContainsString('হাজিরা', $kept[1]);
        $this->assertStringNotContainsString('ফি', $kept[1]);
        $this->assertNotSame(...$kept);
        // Off until somebody turns it on, for both houses.
        $this->assertFalse((bool) (MessageSettings::of($this->coaching, 'coaching')['absent'] ?? false));
        $this->assertArrayNotHasKey('absent', MessageSettings::of($this->school, 'school'));
    }

    public function test_a_day_of_costs_and_the_profit_that_comes_of_it(): void
    {
        $batch = $this->batch('ব্যাচ ক');
        $cash = (string) DB::table('accounts')->where('business_id', $this->coaching->getKey())->where('code', '1010')->value('id') ?: (string) \App\Modules\Ledger\Support\SystemAccounts::ensure($this->coaching, '1010')->getKey();
        $rent = ['kind' => 'rent', 'amount' => '৮,০০০', 'day' => '২০২৭-০১-০৫', 'account_id' => $cash, 'pay' => 'owed', 'who' => '', 'form_key' => (string) Str::uuid(), 'batch' => '', 'words' => ''];
        $at = route('panel.coaching_costs.create', ['kind' => 'rent']);
        $this->from($at)->post(route('panel.coaching_costs.store'), ['amount' => '০'] + $rent)->assertRedirect($at)->assertSessionHasErrors('amount');
        $this->get($at)->assertOk();
        // Rent that is still owed asks for whom: what was typed stays.
        $this->from($at)->post(route('panel.coaching_costs.store'), $rent)->assertRedirect($at)->assertSessionHasErrors();
        $this->get($at)->assertOk()->assertSee('৮,০০০');
        $one = $this->post(route('panel.coaching_costs.store'), $rent = ['who' => 'বাড়িওয়ালা নমুনা'] + $rent);

        $one->assertSessionHasNoErrors();
        $this->post(route('panel.coaching_costs.store'), $rent)->assertSessionHasNoErrors();
        $page = (string) $this->get(route('panel.coaching_profit.index', ['month' => '2027-01']))->assertOk()->getContent();
        $this->assertStringContainsString('৮,০০০', $page);
        $this->assertStringNotContainsString('১৬,০০০', $page);

        foreach (['ভাউচার', 'ডেবিট', 'ক্রেডিট', 'খতিয়ান'] as $word) {
            $this->assertStringNotContainsString($word, strip_tags((string) preg_replace('/<(script|style|header|aside|footer|nav)\b.*?<\/\1>/su', '', (string) strstr($page, '<main'))), $word);
        }
    }
}
