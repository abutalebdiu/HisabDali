<?php

namespace App\Modules\MyTasks\Tests;

use App\Models\Schedule;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\MyBills\Tests\MySetup;
use App\Modules\MyTasks\Database\Seeders\MyTasksDemo;
use App\Modules\MyTasks\Models\MyTask;
use App\Modules\MyTasks\Support\Board;
use App\Modules\MyTasks\Support\Moments;
use App\Modules\MyTasks\Support\Reminders;
use App\Modules\MyTasks\Support\TaskException;
use App\Modules\MyTasks\Support\Tasks;
use App\Modules\Operations\Support\ReminderJob;
use App\Modules\Operations\Support\ScheduleEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M56.03 The to-do list: writing, days, regular work, reminders. Thursday 24 December 2026, 11:00 in Dhaka (MySetup). Added by hand (batch 34). */
class MyTasksTest extends TestCase
{
    use MySetup, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMine();
    }

    /** @param array<string, mixed> $data */
    private function task(array $data): MyTask
    {
        return Tasks::add($this->home, $data + ['title' => 'ছাদের ট্যাংক'], $this->homeUserId);
    }

    /** @return list<string> "title day late" */
    private function open(string $until = '2027-02-20'): array
    {
        return array_map(fn (array $r) => trim($r['title'].' '.substr((string) $r['day'], 5).($r['late'] ? ' late' : '')), Board::open($this->home, $until, undated: true));
    }

    private function remindAt(MyTask $t): ?string
    {
        return $t->fresh()->remind_at?->timezone('Asia/Dhaka')->format('m-d H:i');
    }

    public function test_one_line_is_enough_and_the_words_are_encrypted_everywhere(): void
    {
        $this->post('/panel/my_tasks', ['title' => 'গোপন ডাক্তারের কথা', 'when' => 'friday', 'time' => '১৭:৩০', 'remind' => 'hour', 'repeat' => 'none', 'list' => 'গোপন তালিকা', 'words' => 'গোপন নোট', 'steps' => "প্রথম গোপন ধাপ\nদ্বিতীয়", 'important' => '1', 'form_key' => $key = (string) Str::uuid()])
            ->assertRedirect('/panel/my_tasks')->assertSessionHasNoErrors();
        $t = MyTask::query()->sole();
        $this->assertSame(['2026-12-25', '17:30', 'hour', 'important'], [$t->day->toDateString(), $t->time, $t->remind, $t->priority]);
        $this->assertSame('12-25 16:30', $this->remindAt($t));
        $this->assertSame(['title' => 'গোপন ডাক্তারের কথা', 'words' => 'গোপন নোট', 'list' => 'গোপন তালিকা', 'steps' => [['প্রথম গোপন ধাপ', false], ['দ্বিতীয়', false]]], array_replace(array_fill_keys(['title', 'words', 'list', 'steps'], null), $t->content()));
        // The same form again makes no second one.
        $this->post('/panel/my_tasks', ['title' => 'গোপন ডাক্তারের কথা', 'form_key' => $key]);
        $this->assertSame(1, MyTask::query()->count());
        $this->post("/panel/my_tasks/{$t->id}/step", ['n' => '0', 'done' => 1])->assertRedirect("/panel/my_tasks/{$t->id}");
        $this->assertTrue($t->fresh()->content()['steps'][0][1]);
        // Changing the title keeps the tick of a step.
        $this->put("/panel/my_tasks/{$t->id}", ['title' => 'গোপন বদল', 'when' => 'date', 'day' => '2026-12-30', 'repeat' => 'none', 'steps' => "প্রথম গোপন ধাপ\nনতুন"])->assertRedirect("/panel/my_tasks/{$t->id}")->assertSessionHasNoErrors();
        $this->assertSame([['প্রথম গোপন ধাপ', true], ['নতুন', false]], $t->fresh()->content()['steps']);
        $this->assertSame('plain', $t->fresh()->priority);
        $this->homeClock('2026-12-25 16:31');
        Reminders::run();
        $this->assertStringNotContainsString('গোপন', $this->stored(['my_tasks', 'schedules']));
    }

    public function test_what_is_refused(): void
    {
        $this->post('/panel/my_tasks', ['title' => '  '])->assertSessionHasErrors('title');
        $this->post('/panel/my_tasks', ['title' => str_repeat('ক', 121)])->assertSessionHasErrors('title');
        $this->post('/panel/my_tasks', ['title' => 'কাজ', 'time' => '২৫:৯০'])->assertSessionHasErrors('time');
        $this->post('/panel/my_tasks', ['title' => 'কাজ', 'when' => 'date'])->assertSessionHasErrors('day');
        $this->post('/panel/my_tasks', ['title' => 'কাজ', 'repeat' => 'weekly', 'days' => ['xyz']])->assertSessionHasErrors('days.0');
        $this->post('/panel/my_tasks', ['title' => 'কাজ', 'repeat' => 'daily', 'every' => '0'])->assertSessionHasErrors('every');
        $this->post('/panel/my_tasks', ['title' => ['x'], 'when' => ['x'], 'time' => ['x'], 'days' => 'x'])->assertSessionHasErrors(['title', 'when', 'time', 'days']);
        $this->get('/panel/my_tasks/create')->assertOk();
        $this->assertSame(0, MyTask::query()->count());
        config(['hisabdali.my_tasks.open_max' => 1]);
        $this->task([]);
        $this->expectException(TaskException::class);
        $this->task([]);
    }

    public function test_done_put_off_taken_off_and_back(): void
    {
        $t = $this->task(['day' => '2026-12-22', 'time' => '10:00', 'remind' => 'at']);
        $this->assertNull($t->remind_at, 'gone already');
        $this->assertSame(['ছাদের ট্যাংক 12-22 late'], $this->open());
        $this->post("/panel/my_tasks/{$t->id}/put_off", ['to' => 'week'])->assertRedirect('/panel/my_tasks');
        $this->assertSame(['2026-12-31', '12-31 10:00'], [$t->fresh()->day->toDateString(), $this->remindAt($t)]);
        $this->post("/panel/my_tasks/{$t->id}/put_off", ['to' => 'tomorrow', 'from' => 'day'])->assertRedirect('/panel/my_day');
        $this->assertSame('2026-12-25', $t->fresh()->day->toDateString());
        $this->post("/panel/my_tasks/{$t->id}/done")->assertSessionHas('task_undo');
        $this->post("/panel/my_tasks/{$t->id}/done")->assertSessionHasNoErrors();
        $this->assertSame([[], 1], [$this->open(), count(Board::done($this->home))]);
        $this->get('/panel/my_tasks')->assertSee('ছাদের ট্যাংক');
        // What is done is not put off any more.
        $this->post("/panel/my_tasks/{$t->id}/put_off", ['to' => 'week'])->assertSessionHasErrors('form');
        $this->get("/panel/my_tasks/{$t->id}/edit")->assertRedirect("/panel/my_tasks/{$t->id}");
        $this->put("/panel/my_tasks/{$t->id}", ['title' => 'x'])->assertSessionHasErrors('form');
        $this->post("/panel/my_tasks/{$t->id}/reopen")->assertSessionHasNoErrors();
        $this->assertSame(['ছাদের ট্যাংক 12-25'], $this->open());
        $this->post("/panel/my_tasks/{$t->id}/drop");
        $this->assertSame([MyTask::DROPPED, []], [$t->fresh()->state, $this->open()]);
        // Done long ago is not listed.
        Tasks::done(Tasks::reopen($t));
        $this->homeClock('2027-02-10 11:00');
        $this->assertSame([], Board::done($this->home));
    }

    public function test_regular_work_is_ticked_day_by_day(): void
    {
        $walk = $this->task(['title' => 'হাঁটা', 'time' => '06:30', 'rule' => ['freq' => 'daily']]);
        $garden = $this->task(['title' => 'গাছ', 'rule' => ['freq' => 'weekly', 'by_weekday' => ['thu', 'sun']]]);
        $this->assertSame(['নিয়মিত কাজ'], Schedule::query()->withoutGlobalScope('business')->distinct()->pluck('title')->all());
        // Daily work shows today only; the garden today, on Sunday and on Thursday.
        $this->assertSame(['গাছ 12-24', 'হাঁটা 12-24', 'গাছ 12-27', 'গাছ 12-31'], collect($this->open('2026-12-31'))->sortBy(fn ($x) => substr($x, -5).$x)->values()->all());
        $this->post("/panel/my_tasks/{$walk->id}/done", ['day' => '2026-12-24'])->assertSessionHasNoErrors();
        $this->assertNotContains('হাঁটা 12-24', $this->open('2026-12-24'));
        $this->assertCount(1, Board::done($this->home));

        foreach (['2026-12-25', '2026-12-26'] as $day) {
            $this->homeClock($day.' 11:00');
            Tasks::done($walk, $day);
        }

        $this->homeClock('2026-12-28 11:00');
        ScheduleEngine::markMissed();
        // Of the walk nothing is late; of the garden only the last day that went by.
        $this->assertSame(['গাছ 12-27 late', 'হাঁটা 12-28'], $this->open('2026-12-28'));
        $this->assertSame([3, 4], [Board::history($walk)['done'], Board::history($walk)['all']]);
        $this->post("/panel/my_tasks/{$walk->id}/done", ['day' => '2026-12-27', 'from' => 'task'])->assertRedirect("/panel/my_tasks/{$walk->id}");
        $this->assertSame([4, 4], [Board::history($walk)['done'], Board::history($walk)['all']]);
        $this->post("/panel/my_tasks/{$walk->id}/reopen", ['day' => '2026-12-27', 'from' => 'task']);
        $this->post("/panel/my_tasks/{$garden->id}/skip", ['day' => '2026-12-27']);
        $this->assertSame(['হাঁটা 12-28'], $this->open('2026-12-28'));
        $this->assertSame([3, 4, 0, 1], [Board::history($walk)['done'], Board::history($walk)['all'], Board::history($garden)['done'], Board::history($garden)['all']]);
        $this->get("/panel/my_tasks/{$walk->id}")->assertOk()->assertSee('গত ৩০ দিনে ৪ বারের মধ্যে ৩ বার হয়েছে।');
        // A day that is not there, or none, is refused.
        $this->post("/panel/my_tasks/{$garden->id}/done", ['day' => '2026-12-26'])->assertSessionHasErrors('form');
        $this->post("/panel/my_tasks/{$garden->id}/done")->assertSessionHasErrors('form');
        $this->post("/panel/my_tasks/{$garden->id}/put_off", ['to' => 'week'])->assertSessionHasErrors('form');
    }

    public function test_changing_the_days_keeps_what_was_ticked_and_stopping_ends_it(): void
    {
        $walk = $this->task(['title' => 'হাঁটা', 'rule' => ['freq' => 'daily']]);
        Tasks::done($walk, '2026-12-24');
        $this->homeClock('2026-12-26 11:00');
        $this->put("/panel/my_tasks/{$walk->id}", ['title' => 'হাঁটা', 'when' => 'today', 'repeat' => 'weekly', 'every' => '১', 'days' => ['mon']])->assertSessionHasNoErrors();
        $walk = $walk->fresh();
        $this->assertSame(['2026-12-28', 1], [$walk->day->toDateString(), Schedule::query()->withoutGlobalScope('business')->count()]);
        $this->assertSame(1, Board::history($walk)['done']);
        $this->assertSame(['হাঁটা 12-28'], array_values(array_filter($this->open('2026-12-30'), fn ($x) => ! str_ends_with($x, 'late'))));
        $this->put("/panel/my_tasks/{$walk->id}", ['title' => 'হাঁটা', 'repeat' => 'none'])->assertSessionHasErrors('repeat');
        $this->post("/panel/my_tasks/{$walk->id}/drop");
        $this->assertSame([[], 'cancelled'], [$this->open(), $walk->fresh()->schedule->status]);
        $this->assertSame(1, Board::history($walk)['done']);
        $this->post("/panel/my_tasks/{$walk->id}/reopen", ['from' => 'task'])->assertRedirect("/panel/my_tasks/{$walk->id}");
        $this->assertSame(['active', 'হাঁটা 12-28'], [$walk->fresh()->schedule->status, collect($this->open('2026-12-30'))->last()]);
    }

    public function test_every_way_of_repeating(): void
    {
        $days = fn (array $data) => array_slice(DB::table('schedule_occurrences')->where('schedule_id', $this->task($data)->schedule_id)->orderBy('due_on')->pluck('due_on')->map(fn ($d) => substr((string) $d, 5, 5))->all(), 0, 3);
        $this->assertSame(['01-05', '02-05'], $days(['day' => '2027-01-05', 'rule' => ['freq' => 'monthly']]));
        $this->assertSame(['12-31', '01-31'], $days(['day' => '2026-12-31', 'rule' => ['freq' => 'monthly']]));
        $this->assertSame(['12-24', '12-27', '12-30'], $days(['rule' => ['freq' => 'daily', 'interval' => 3]]));
        $this->assertSame(['01-10'], $days(['day' => '2027-01-10', 'rule' => ['freq' => 'yearly']]));
        $this->assertSame(['02-01'], $days(['day' => '2027-02-01', 'rule' => ['freq' => 'monthly', 'interval' => 3]]));
        $this->assertSame('প্রতি ৩ মাসে একবার, ১ তারিখে', Board::ruleWords(['freq' => 'monthly', 'interval' => 3], '2027-02-01'));
        $this->assertSame('প্রতি সপ্তাহে: সোমবার, বুধবার', Board::ruleWords(['freq' => 'weekly', 'interval' => 1, 'by_weekday' => ['mon', 'wed']], '2027-02-01'));
        $this->assertSame('প্রতি বছর ১০ জানুয়ারি', Board::ruleWords(['freq' => 'yearly', 'interval' => 1], '2027-01-10'));
        $this->expectException(TaskException::class);
        Tasks::rule(['freq' => 'once']);
    }

    public function test_when_a_reminder_comes(): void
    {
        $at = fn (string $day, ?string $time, ?string $remind) => Moments::of($day, $time, $remind)?->format('m-d H:i');
        $this->assertSame([null, '12-30 09:00', '12-30 17:30', '12-30 16:30', '12-29 20:00'], [$at('2026-12-30', '17:30', null), $at('2026-12-30', null, 'at'), $at('2026-12-30', '17:30', 'at'), $at('2026-12-30', '17:30', 'hour'), $at('2026-12-30', '17:30', 'evening')]);
        // A time the person chose is kept, also at night; an hour before is moved out of the night.
        $this->assertSame(['12-30 02:00', '12-30 06:00', '12-29 22:30', '12-29 22:30', '12-30 22:30'], [$at('2026-12-30', '02:00', 'at'), $at('2026-12-30', '06:30', 'hour'), $at('2026-12-30', '05:00', 'hour'), $at('2026-12-30', '00:15', 'hour'), $at('2026-12-30', '23:30', 'hour')]);
        $this->assertSame('12-24 11:30', $this->remindAt($this->task(['day' => '2026-12-24', 'time' => '11:30', 'remind' => 'hour'])), 'an hour before is gone, so at the time');
        $this->assertNull($this->task(['remind' => 'at'])->remind, 'no day, no reminder');
        // A time without a day: today, or tomorrow when it is gone.
        $this->assertSame(['2026-12-24', '2026-12-25'], [$this->task(['time' => '15:00'])->day->toDateString(), $this->task(['time' => '09:00'])->day->toDateString()]);
    }

    public function test_reminders_come_once_and_say_nothing(): void
    {
        $once = $this->task(['title' => 'গোপন', 'day' => '2026-12-24', 'time' => '15:00', 'remind' => 'at']);
        $this->task(['title' => 'গোপন', 'time' => '15:00', 'remind' => 'at', 'rule' => ['freq' => 'daily']]);
        Reminders::run();
        $this->assertSame([], $this->told('my_tasks.due'));
        $this->homeClock('2026-12-24 15:03');
        $this->assertSame(['tasks' => 2, 'notices' => 1], Reminders::run());
        $this->assertSame(['tasks' => 0, 'notices' => 0], Reminders::run());
        $this->assertSame(['২টা কাজের সময় হয়েছে, দেখুন।'], $this->told('my_tasks.due'));
        $this->assertSame('/panel/my_day', DB::table('notifications')->where('type', 'my_tasks.due')->value('url'));
        // Changed to a new time: told again. Done before its time: not told.
        Tasks::update($once, ['time' => '16:00', 'day' => '2026-12-24'], $this->homeUserId);
        $quiet = $this->task(['day' => '2026-12-24', 'time' => '16:00', 'remind' => 'at']);
        Tasks::done($quiet);
        $this->homeClock('2026-12-24 16:01');
        $this->assertSame(1, Reminders::run()['tasks']);
        // The next day of the regular one; the morning job of M41.03 says nothing of it.
        $this->homeClock('2026-12-25 07:00');
        $this->assertSame(0, ReminderJob::run()['due']);
        $this->homeClock('2026-12-25 15:00');
        $this->assertSame(1, Reminders::run()['tasks']);
        $this->assertCount(3, $this->told('my_tasks.due'));
    }

    public function test_reminders_late_at_night_and_without_a_right(): void
    {
        $this->task(['day' => '2026-12-25', 'time' => '09:00', 'remind' => 'at']);
        // The server stood still: after six hours it is too late.
        $this->homeClock('2026-12-25 15:01');
        $this->assertSame(0, Reminders::run()['tasks']);
        $this->task(['day' => '2026-12-25', 'time' => '22:58', 'remind' => 'at']);
        $this->homeClock('2026-12-25 23:05');
        $this->assertSame(0, Reminders::run()['tasks'], 'not at night');
        $this->task(['day' => '2026-12-25', 'time' => '23:30', 'remind' => 'at']);
        $this->homeClock('2026-12-25 23:31');
        $this->assertSame(1, Reminders::run()['tasks'], 'chosen');
        // Written after the moment of today: the first reminder is tomorrow's.
        $this->homeClock('2026-12-26 11:00');
        $this->task(['time' => '10:00', 'remind' => 'at', 'rule' => ['freq' => 'daily']]);
        $this->assertSame(0, Reminders::run()['tasks']);
        // The evening before.
        $this->task(['day' => '2026-12-27', 'remind' => 'evening', 'rule' => ['freq' => 'yearly']]);
        $this->homeClock('2026-12-26 20:00');
        $this->assertSame(1, Reminders::run()['tasks']);
    }

    public function test_another_persons_tasks_and_rights(): void
    {
        $t = $this->task([]);
        $this->asMyStaff(['home.assistant.task.view']);
        $this->get('/panel/my_tasks')->assertOk()->assertSee('ছাদের ট্যাংক')->assertDontSee('my_tasks/create');
        $this->get("/panel/my_tasks/{$t->id}")->assertOk()->assertDontSee('/drop');
        $this->get('/panel/my_tasks/create')->assertForbidden();

        foreach (['', "/{$t->id}/done", "/{$t->id}/drop", "/{$t->id}/reopen", "/{$t->id}/put_off", "/{$t->id}/skip", "/{$t->id}/step"] as $path) {
            $this->post('/panel/my_tasks'.$path, ['title' => 'x'])->assertForbidden();
        }

        $this->asMyStaff(['home.assistant.bill.view']);
        $this->get('/panel/my_tasks')->assertForbidden();
        $this->get('/panel/my_day')->assertOk()->assertDontSee('ছাদের ট্যাংক');
        $this->asMyStaff(['home.personal.money.view']);
        $this->get('/panel/my_day')->assertForbidden();
        // Another assistant cannot reach it by its address.
        $this->signInOwner('assistant');
        $this->get("/panel/my_tasks/{$t->id}")->assertNotFound();
        $this->post("/panel/my_tasks/{$t->id}/done")->assertNotFound();
        $this->assertTrue($t->fresh()->isOpen());
        // Of a shop there is no such page.
        $this->signInOwner('shop');
        $this->assertNotSame(200, $this->get('/panel/my_tasks')->status());
    }

    public function test_the_page_of_today_and_the_list(): void
    {
        $this->get('/panel/my_day')->assertOk()->assertSee('শুভ সকাল')->assertSee('আজ মনে রাখার মতো কিছু লেখা নেই।')->assertSee('কী মনে রাখতে হবে?');
        $this->get('/panel/my_tasks')->assertOk()->assertSee('এখন কোনো কাজ নেই');
        MyTasksDemo::fill($this->home, $this->homeUserId);
        MyTasksDemo::fill($this->home, $this->homeUserId);
        $this->assertSame(8, MyTask::query()->count());
        $this->get('/panel/my_day')->assertOk()->assertSeeInOrder(['ব্যাংক থেকে চেক বই আনা', '২২-১২-২০২৬', 'সকালে হাঁটা', 'সকাল ৬:৩০', 'ছোট মামাকে ফোন', 'রাত ৮:৩০', 'কাল', 'গাছে পানি ও সার', 'ছাদের পানির ট্যাংক পরিষ্কার', 'সোমবার', 'অফিসের ছুটির দরখাস্ত'])->assertDontSee('বারান্দার');
        $this->get('/panel/my_tasks')->assertOk()->assertSeeInOrder(['বাকি পড়ে আছে', 'ব্যাংক থেকে', 'ছোট মামাকে', 'দিন ঠিক নেই', 'বারান্দার'])->assertSee('ধাপ ০/৩');
        $this->get('/panel/my_tasks?list=অফিস')->assertOk()->assertSee('অফিসের ছুটির')->assertDontSee('ছোট মামাকে');
        $this->get('/panel/my_tasks?list[]=x')->assertOk();
        $walk = Board::regular($this->home)->first();
        $this->post("/panel/my_tasks/{$walk->id}/done", ['day' => '2026-12-24', 'from' => 'day'])->assertRedirect('/panel/my_day');
        $this->get('/panel/my_day')->assertSee('ফিরিয়ে আনুন');

        foreach (['/panel/my_day', '/panel/my_tasks', '/panel/my_tasks/create', "/panel/my_tasks/{$walk->id}", "/panel/my_tasks/{$walk->id}/edit"] as $url) {
            $this->assertEnglish($url, '(my_day|my_tasks)');
        }
    }

    public function test_the_owners_own_copy_has_the_words(): void
    {
        $this->task(['title' => 'নিজের কথা', 'day' => '2026-12-30']);
        $set = collect(ExportSets::business($this->home->fresh())['sets'])->keyBy('key')['my_tasks'];
        $this->assertStringContainsString('নিজের কথা', $set['query']->get()->map(fn ($row) => ExportSets::clean($set, (array) $row, 'business'))->toJson(JSON_UNESCAPED_UNICODE));
    }

    public function test_an_account_that_is_deleted_leaves_no_words(): void
    {
        $t = $this->task([]);
        Tasks::forget($this->homeUserId);
        $this->assertSame('ছাদের ট্যাংক', $t->fresh()->title());
        DB::table('businesses')->where('id', $this->home->getKey())->update(['status' => 'closed']);
        Tasks::forget($this->homeUserId);
        $this->assertNull(DB::table('my_tasks')->value('data_enc'));
    }
}
