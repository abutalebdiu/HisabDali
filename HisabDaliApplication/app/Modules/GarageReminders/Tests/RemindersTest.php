<?php

namespace App\Modules\GarageReminders\Tests;

use App\Models\Schedule;
use App\Modules\GarageBills\Support\JobMoney;
use App\Modules\GarageReminders\Models\GarageReminder;
use App\Modules\GarageReminders\Support\Reminders;
use App\Modules\GarageReminders\Support\ServiceNews;
use App\Modules\GarageVehicles\Models\GarageVehicle;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Operations\Support\ScheduleLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** M84.05 The next service: a day, km, the guess out of the readings, the first of the two, its schedule, the bill that writes and closes it, the notice of the day. Added by hand (batch 47). */
class RemindersTest extends TestCase
{
    use RefreshDatabase;
    use ReminderSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpReminders();
    }

    private function days(GarageReminder $row): array
    {
        $row->refresh();

        return [$row->due_on?->toDateString(), $row->due_km, $row->likely_on?->toDateString(), $row->look_on?->toDateString()];
    }

    public function test_a_day_and_km_and_a_guess_only_when_there_are_readings(): void
    {
        $this->assertSame(['2027-01-25', null, null, '2027-01-25'], $this->days($this->remind(['days' => 30])));
        // One reading: no day can be named.
        $km = $this->remind(['km' => 1000, 'work' => 'ব্রেক']);
        $this->assertSame([null, 13000, null, null], $this->days($km));
        $this->assertNull($km->schedule_id);
        $this->clean($this->get('/panel/garage_reminders/'.$km->getKey()))->assertSee(__('garage_reminders.no_day'));

        // Read 20 days before at 11,500: 25 km a day, so 1,000 km more take 40 days.
        $this->read('2026-12-06', 11500);
        Reminders::refresh();
        $this->assertSame([null, 13000, '2027-02-04', '2027-02-04'], $this->days($km));
        $this->assertTrue($km->isGuess());
        $this->clean($this->get('/panel/garage_reminders/'.$km->getKey()))->assertSee('অনুমান ০৪-০২-২০২৭ এর দিকে');

        // Both: the first of the two.
        $both = $this->remind(['on' => '2027-03-01', 'at_km' => 12250]);
        $this->assertSame(['2027-03-01', 12250, '2027-01-05', '2027-01-05'], $this->days($both));
        $early = $this->remind(['on' => '2027-01-01', 'at_km' => 12250, 'work' => 'চেইন']);
        $this->assertSame('2027-01-01', $early->refresh()->look_on->toDateString());
        $this->assertFalse($early->isGuess());

        // Reached: no guess any more, the day of the reading.
        $this->clock('2027-01-03 10:00');
        $this->read('2027-01-02', 13100);
        Reminders::refresh();
        $this->assertSame([null, 13000, '2027-01-02', '2027-01-02'], $this->days($km));
        $this->assertSame(['over' => 3, 'today' => 0, 'week' => 0, 'month' => 1], Reminders::counts($this->garage));
        $this->clean($this->get('/panel/garage_reminders?tab=over'))->assertSee('কিমি হয়ে গেছে')->assertSee('ব্রেক');
    }

    public function test_refused(): void
    {
        $this->no('when', fn () => $this->remind([]));
        $this->no('work', fn () => $this->remind(['work' => ' ', 'days' => 3]));
        $this->no('past', fn () => $this->remind(['on' => '2026-12-26']));
        $this->no('km_past', fn () => $this->remind(['at_km' => 12000]));
        $bare = GarageVehicle::query()->findOrFail($this->job(['km' => null])->vehicle_id);
        $this->no('no_meter', fn () => Reminders::write($bare, ['work' => 'ব্রেক', 'km' => 500], $this->by));
        $this->assertSame(15000, Reminders::write($bare, ['work' => 'ব্রেক', 'at_km' => 15000], $this->by)->due_km);
        // The same form twice is one.
        $key = (string) Str::uuid();
        $this->assertTrue($this->remind(['days' => 5, 'form_key' => $key])->is($this->remind(['days' => 9, 'form_key' => $key])));
    }

    public function test_the_schedule_follows_and_rests_while_the_vehicle_is_away(): void
    {
        $row = $this->remind(['days' => 10]);
        $schedule = Schedule::query()->withoutGlobalScope('business')->sole();
        $this->assertSame(['garage_service', '2027-01-05', 'active'], [$schedule->schedule_type, $schedule->starts_on->toDateString(), $schedule->status]);
        $this->assertStringNotContainsString('ঢাকা', $schedule->title);
        $this->assertStringNotContainsString('রহিম', $schedule->title);
        $this->assertSame('/panel/garage_reminders/'.$row->getKey(), ScheduleLinks::url($schedule));
        $this->assertDatabaseHas('schedule_occurrences', ['schedule_id' => $schedule->getKey(), 'due_on' => '2027-01-05', 'status' => 'pending']);
        Reminders::write($this->vehicle, ['work' => 'ইঞ্জিন অয়েল', 'on' => '2027-01-09'], $this->by, $row);
        $this->assertSame(['2027-01-09'], DB::table('schedule_occurrences')->pluck('due_on')->map(fn ($d) => substr($d, 0, 10))->all());
        Reminders::close($row, 'done');
        $this->assertSame('completed', $schedule->refresh()->status);
        $this->assertDatabaseHas('schedule_occurrences', ['schedule_id' => $schedule->getKey(), 'status' => 'done']);
        $this->no('not_open', fn () => Reminders::close($row, 'done'));
        Reminders::reopen($row->refresh());
        $this->assertSame('active', $schedule->refresh()->status);
        GarageVehicle::query()->whereKey($this->vehicle->getKey())->update(['state' => 'away']);
        Reminders::refresh();
        $this->assertSame('cancelled', $schedule->refresh()->status);
        $this->assertSame(0, Reminders::counts($this->garage)['month']);
        GarageVehicle::query()->whereKey($this->vehicle->getKey())->update(['state' => 'on']);
        Reminders::refresh();
        $this->assertSame('active', $schedule->refresh()->status);
        Reminders::close($row->refresh(), 'dropped');
        $this->assertDatabaseCount('schedule_occurrences', 0);
    }

    public function test_the_bill_writes_new_ones_closes_the_ticked_and_takes_both_back(): void
    {
        $old = $this->remind(['days' => 10]);
        $stays = $this->remind(['days' => 20, 'work' => 'ব্রেক']);
        $this->labour($this->job, 300);
        $this->ready($this->job);
        $this->clean($this->get(route('panel.garage_bills.create', $this->job)))->assertSee('value="'.$old->getKey().'"', false);

        // A row with km but no work: the bill does not go through.
        try {
            $this->bill($this->job->refresh(), ['reminder' => ['rows' => [2 => ['km' => 500]]]]);
            $this->fail('no work');
        } catch (ValidationException $e) {
            $this->assertSame(['reminder.rows.2.work'], array_keys($e->errors()));
        }

        $bill = $this->bill($this->job->refresh(), ['reminder' => ['done' => [(string) $old->getKey(), 'x'], 'rows' => [['work' => 'ইঞ্জিন অয়েল', 'days' => 60, 'km' => 1500, 'on' => null], ['work' => '', 'days' => '']]]]);
        $this->assertDatabaseHas('garage_reminders', ['id' => $old->getKey(), 'state' => 'done', 'done_on' => '2026-12-26', 'done_bill_id' => $bill->getKey()]);
        $new = GarageReminder::query()->where('bill_id', $bill->getKey())->sole();
        $this->assertSame(['2027-02-24', 13500], [$new->due_on->toDateString(), $new->due_km]);
        $this->assertSame(['ইঞ্জিন অয়েল: ২৪-০২-২০২৭ বা মিটারে ১৩,৫০০ কিমি হলে'], Reminders::words($this->job));
        // One a bill closed is opened by taking the bill back only.
        $this->no('not_open', fn () => Reminders::reopen($old->refresh()));
        JobMoney::undo($bill, 'ভুল হয়েছিল', $this->by);
        $this->assertSame(['open', 'open', 'dropped'], [$old->refresh()->state, $stays->refresh()->state, $new->refresh()->state]);
    }

    public function test_one_notice_a_day_without_a_name(): void
    {
        $this->remind(['days' => 10]);
        $this->remind(['days' => 10, 'work' => 'ব্রেক']);
        $this->remind(['days' => 5, 'work' => 'চেইন']);
        $this->clock('2027-01-05 08:05');
        $this->assertSame(1, ServiceNews::run());
        ServiceNews::run();
        $news = Notification::query()->where('type', 'garage.service')->where('channel', 'in_app')->get();
        $this->assertCount(1, $news);
        $json = (string) json_encode($news->first()->getAttributes(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('২', $json);
        $this->assertStringNotContainsString('রহিম', $json);
        $this->assertStringNotContainsString('মেট্রো', $json);
        $this->clock('2027-01-06 08:05');
        $this->assertSame(0, ServiceNews::run());
    }
}
