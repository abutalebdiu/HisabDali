<?php

namespace App\Modules\MyDays\Tests;

use App\Modules\MyBills\Support\MyBills;
use App\Modules\MyBills\Tests\MySetup;
use App\Modules\MyDays\Models\MyDay;
use App\Modules\MyDays\Support\DayNews;
use App\Modules\MyDays\Support\Days;
use App\Modules\MyDays\Support\Today;
use App\Modules\MyPapers\Support\Papers;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M56.04 Birthdays and special days. Added by hand (batch 34). */
class MyDaysTest extends TestCase
{
    use MySetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMine();
    }

    /** @param array<string, mixed> $with */
    private function day(array $with = []): MyDay
    {
        return Days::add($this->home, $with + ['kind' => 'birthday', 'name' => 'রাফি মামা', 'day' => 31, 'month' => 12, 'year' => 1996, 'words' => 'চকলেট কেক', 'remind' => [0, 1, 7]], $this->homeUserId);
    }

    public function test_a_day_is_written_with_bangla_digits_and_once_for_a_form(): void
    {
        $form = ['kind' => 'birthday', 'name' => 'রাফি মামা', 'day' => '৩১', 'month' => '১২', 'year' => '১৯৯৬', 'words' => 'চকলেট কেক', 'remind' => ['0', '7'], 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.my_days.store'), $form)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('panel.my_days.store'), $form)->assertRedirect();
        $row = MyDay::query()->sole();
        $this->assertSame([12, 31, [7, 0], 'রাফি মামা', 1996], [$row->month, $row->day, $row->reminds(), $row->content()['name'], $row->content()['year']]);
        $this->get(route('panel.my_days.index'))->assertOk()->assertSee('রাফি মামা')->assertSee('৩১ ডিসেম্বর')->assertSee('৩০ বছর হবে')->assertSee('আর ৭ দিন');
        $this->get(route('panel.my_days.show', $row))->assertOk()->assertSee('শুভ জন্মদিন, রাফি মামা!')->assertDontSee('আল্লাহ');
        $this->get(route('panel.my_days.show', [$row, 'faith' => 1]))->assertOk()->assertSee('আল্লাহ');
        $this->put(route('panel.my_days.update', $row), ['day' => '30', 'name' => 'রাফি'] + $form)->assertRedirect(route('panel.my_days.show', $row));
        $this->assertSame([30, 'রাফি'], [$row->refresh()->day, $row->content()['name']]);
        $this->delete(route('panel.my_days.destroy', $row))->assertRedirect(route('panel.my_days.index'));
        $this->assertSame(0, MyDay::query()->count());
    }

    public function test_a_day_that_does_not_exist_is_refused(): void
    {
        $form = ['kind' => 'wedding', 'name' => 'আমাদের বিয়ে', 'day' => '30', 'month' => '2'];
        $this->from(route('panel.my_days.create'))->post(route('panel.my_days.store'), $form)->assertSessionHasErrors('day');
        $this->post(route('panel.my_days.store'), ['day' => '29', 'year' => '1995'] + $form)->assertSessionHasErrors('day');
        $this->post(route('panel.my_days.store'), ['day' => '5', 'year' => '2027'] + $form)->assertSessionHasErrors('year');
        $this->post(route('panel.my_days.store'), ['day' => '5', 'remind' => ['3']] + $form)->assertSessionHasErrors('remind.0');
        $this->post(route('panel.my_days.store'), ['day' => '5', 'kind' => 'party', 'name' => ''] + $form)->assertSessionHasErrors(['kind', 'name']);
        $this->post(route('panel.my_days.store'), ['day' => '29'] + $form)->assertSessionHasNoErrors();
        $this->assertSame(1, MyDay::query()->count());
    }

    public function test_29_february_and_the_turn_of_the_year(): void
    {
        $next = fn (int $m, int $d, string $from) => Days::next($m, $d, CarbonImmutable::parse($from))->toDateString();
        $this->assertSame('2027-02-28', $next(2, 29, '2026-12-24'));
        $this->assertSame('2028-02-29', $next(2, 29, '2027-03-01'));
        $this->assertSame('2026-12-24', $next(12, 24, '2026-12-24'));
        $this->assertSame('2027-12-23', $next(12, 23, '2026-12-24'));
        $this->day(['day' => 29, 'month' => 2, 'year' => 2000, 'remind' => [0]]);
        $this->assertSame(0, DayNews::run('2027-02-27'));
        $this->assertSame(1, DayNews::run('2027-02-28'));
        $this->assertSame(0, DayNews::run('2027-03-01'));
        $this->assertSame(0, DayNews::run('2028-02-28'));
        $this->assertSame(1, DayNews::run('2028-02-29'));
    }

    public function test_each_step_is_told_once_without_a_name(): void
    {
        $this->day();
        $this->day(['name' => 'নানা', 'kind' => 'death', 'year' => null, 'words' => null]);
        $this->day(['name' => 'চুপচাপ', 'remind' => []]);
        // Two days at the same step are one notice.
        $this->assertSame(1, DayNews::run('2026-12-24'));
        $this->assertSame(0, DayNews::run('2026-12-24'));
        $this->assertSame(0, DayNews::run('2026-12-26'));
        $this->homeClock('2026-12-30 08:30');
        $this->assertSame(1, DayNews::run());
        $this->homeClock('2026-12-31 08:30');
        $this->assertSame(1, DayNews::run());
        $this->assertSame(0, DayNews::run());
        $this->homeClock('2027-01-01 08:30');
        $this->assertSame(0, DayNews::run());
        $this->assertSame(['সামনে একটা বিশেষ দিন আসছে, দেখুন।', 'আগামীকাল একটা বিশেষ দিন আছে, দেখুন।', 'আজ একটা বিশেষ দিন আছে, দেখুন।'], $this->told('my.day'));
        $this->get(url((string) DB::table('notifications')->where('type', 'my.day')->value('url')))->assertOk();
        // The next year again.
        $this->homeClock('2027-12-24 08:30');
        $this->assertSame(1, DayNews::run());

        foreach (['রাফি', 'নানা', 'চকলেট', '1996', 'চুপচাপ'] as $word) {
            $this->assertStringNotContainsString($word, $this->stored(['my_days']), $word);
        }
    }

    public function test_a_closed_business_or_a_missed_morning(): void
    {
        $this->day(['remind' => [1]]);
        // The job did not run on the 30th; on the day itself "one day before" is still worth telling.
        $this->assertSame(1, DayNews::run('2026-12-31'));
        $this->assertSame(['আজ একটা বিশেষ দিন আছে, দেখুন।'], $this->told('my.day'));
        $this->day(['name' => 'আরেকজন']);
        $this->home->forceFill(['status' => 'closed'])->save();
        $this->assertSame(0, DayNews::run('2026-12-31'));
    }

    public function test_the_calendar_puts_everything_on_its_day(): void
    {
        $this->day();
        $this->day(['name' => 'গত সপ্তাহ', 'day' => 10]);
        MyBills::save($this->home, null, ['name' => 'বাসার গ্যাস', 'kind' => 'gas', 'amount_kind' => 'fixed', 'paisa' => 1080_00, 'day' => 28, 'remind' => 3, 'frequency' => 'monthly'], $this->homeUserId);
        Papers::save($this->home, null, ['kind' => 'visa', 'expires_on' => '2026-12-29'], [], [], $this->homeUserId);
        $this->get(route('panel.my_days.calendar'))->assertOk()->assertSee('বিল: বাসার গ্যাস')->assertSee('ভিসা: মেয়াদ শেষ')->assertDontSee('১,০৮০');
        $html = $this->get(route('panel.my_days.calendar'))->assertOk()->assertSee('ডিসেম্বর ২০২৬')->assertSee('রাফি মামা')->assertSee('গত সপ্তাহ')->getContent();
        $this->assertStringContainsString('id="d2026-12-31"', $html);
        $this->get(route('panel.my_days.calendar', ['month' => '2027-12']))->assertOk()->assertSee('রাফি মামা')->assertSee('৩১ বছর');
        $this->get(route('panel.my_days.calendar', ['month' => '2027-02']))->assertOk()->assertSee('বাসার গ্যাস');
        $this->get(route('panel.my_days.calendar', ['month' => '2026-11']))->assertOk()->assertSee('এই মাসে কিছু লেখা নেই');
        $this->get(route('panel.my_days.calendar', ['month' => '1900-02']))->assertOk()->assertSee('ডিসেম্বর ২০২৫');
        $this->get(route('panel.my_days.calendar', ['month' => ['x']]))->assertOk();
    }

    public function test_the_rows_of_today_and_who_may_see_them(): void
    {
        $row = $this->day();
        $this->assertSame([], Today::rows($this->home, $this->homeOwner, '2026-12-30'));
        $this->assertSame([['day' => '2026-12-31', 'time' => null, 'title' => 'জন্মদিন: রাফি মামা (৩০ বছর)', 'url' => route('panel.my_days.show', $row), 'late' => false, 'kind' => 'day']], Today::rows($this->home, $this->homeOwner, '2026-12-31'));

        $staff = $this->asMyStaff([]);
        $this->assertSame([], Today::rows($this->home, $staff, '2026-12-31'));
        $this->get(route('panel.my_days.index'))->assertForbidden();
        $this->get(route('panel.my_days.calendar'))->assertForbidden();
        $this->asMyStaff(['home.assistant.day.view']);
        $this->get(route('panel.my_days.show', $row))->assertOk()->assertDontSee(route('panel.my_days.edit', $row));
        $this->post(route('panel.my_days.store'), [])->assertForbidden();
        $this->delete(route('panel.my_days.destroy', $row))->assertForbidden();
        // Another person's day does not exist here.
        $this->signInOwner('assistant');
        $this->get(route('panel.my_days.show', $row))->assertNotFound();
        $this->put(route('panel.my_days.update', $row), [])->assertNotFound();
    }

    public function test_every_page_in_english(): void
    {
        $row = $this->day();
        $death = $this->day(['kind' => 'death', 'day' => 29, 'month' => 2, 'year' => null]);

        foreach ([route('panel.my_days.index'), route('panel.my_days.create'), route('panel.my_days.show', $row), route('panel.my_days.show', [$death, 'faith' => 1]), route('panel.my_days.edit', $row), route('panel.my_days.calendar')] as $url) {
            $this->assertEnglish($url, 'my_days');
        }
    }
}
