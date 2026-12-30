<?php

namespace App\Modules\DataRetention\Tests;

use App\Models\Business;
use App\Models\Setting;
use App\Models\User;
use App\Modules\DataRetention\Database\Seeders\DataClassSeeder;
use App\Modules\DataRetention\Models\DataClass;
use App\Modules\DataRetention\Models\DataClassChange;
use App\Modules\DataRetention\Models\RetentionRun;
use App\Modules\DataRetention\Support\ClosedBusinesses;
use App\Modules\DataRetention\Support\Holds;
use App\Modules\DataRetention\Support\Keepers;
use App\Modules\DataRetention\Support\Periods;
use App\Modules\DataRetention\Support\RetentionJob;
use App\Modules\DataRetention\Support\RetentionMode;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\CropPhotos\Support\PlantPictures;
use App\Modules\SystemHealth\Models\SystemAlert;
use App\Support\Privacy\Retention;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M26.06 (batch 49) The job of the night: a rehearsal deletes nothing; switched on, a row goes the day after its period and not the day
 * before; books, consents and what is on hold stay; a table that fails does not stop the others; one run at a time; files go with their
 * rows; the jobs of other modules follow a shorter class only once the deleting is on and after a day.
 */
class RetentionJobTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Business $shop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DataClassSeeder::class);
        ['user' => $this->owner, 'business' => $this->shop] = $this->signInOwner();
        $this->travelTo(CarbonImmutable::parse('2027-06-15 03:30', 'Asia/Dhaka'));
        // The classes were loaded long ago: no period waits.
        DataClassChange::query()->update(['created_at' => now()->subYear()]);
        Retention::flush();
    }

    protected function tearDown(): void
    {
        Retention::flush();
        parent::tearDown();
    }

    private function real(): void
    {
        Setting::query()->updateOrCreate(['key' => RetentionMode::KEY], ['value' => ['mode' => 'real']]);
    }

    private function sms(string $at, array $more = []): string
    {
        $id = (string) Str::uuid7();
        DB::table('sms_messages')->insert($more + ['id' => $id, 'business_id' => $this->shop->id, 'mobile' => '+8801711000001', 'body' => 'বাকি আছে', 'segments' => 1, 'unicode' => true, 'purpose' => 'dues', 'status' => 'sent', 'charged' => 1, 'gateway' => 'log', 'created_at' => $at, 'updated_at' => $at]);

        return $id;
    }

    private function line(RetentionRun $run, string $table): object
    {
        return $run->lines()->where('table_name', $table)->sole();
    }

    private function setMonths(string $class, ?int $months, string $end = 'delete', ?\DateTimeInterface $when = null): void
    {
        $row = DataClass::query()->where('key', $class)->sole();
        $before = $row->only(DataClass::TRACKED);
        $row->forceFill(['retention_months' => $months, 'end_action' => $end])->save();
        (new DataClassChange)->forceFill(['data_class_id' => $row->id, 'action' => 'updated', 'reason' => 'পরীক্ষা', 'before' => $before, 'after' => $row->only(DataClass::TRACKED), 'created_at' => $when ?? now()])->save();
        Retention::flush();
    }

    public function test_a_rehearsal_counts_and_deletes_nothing(): void
    {
        $this->sms('2026-06-14 10:00:00');
        $this->sms('2026-06-20 10:00:00');
        $this->sms('2027-06-01 10:00:00');

        $run = RetentionJob::run();

        $this->assertSame(['rehearsal', 'done', 1, 0, 0], [$run->mode, $run->state, $run->due, $run->removed, $run->errors]);
        $line = $this->line($run, 'sms_messages');
        $this->assertSame([1, 0, 1, 0, '2026-06-14'], [$line->due, $line->held, $line->soon, $line->removed, $line->oldest->toDateString()]);
        $this->assertSame(3, DB::table('sms_messages')->count());
        // Counting by hand never deletes, also when the deleting is on.
        $this->real();
        $this->assertSame('rehearsal', RetentionJob::count($this->owner->id)->mode);
        $this->assertSame(3, DB::table('sms_messages')->count());
    }

    public function test_switched_on_a_row_goes_after_its_period_and_not_before(): void
    {
        // 12 months before 15 June 2027 03:30 in Dhaka is 14 June 2026 21:30 UTC.
        $old = $this->sms('2026-06-14 21:29:59');
        $young = $this->sms('2026-06-14 21:30:01');
        $waiting = $this->sms('2026-01-01 00:00:00', ['status' => 'queued']);
        $this->real();

        $run = RetentionJob::run();

        $this->assertSame(['real', 'done', 1, 1], [$run->mode, $run->state, $run->due, $run->removed]);
        $this->assertEqualsCanonicalizing([$young, $waiting], DB::table('sms_messages')->pluck('id')->all());
        $this->assertNull(DB::table('sms_messages')->find($old));
        $this->assertDatabaseHas('audit_logs', ['event' => 'core.security.retention.run']);
        $this->assertStringNotContainsString('01711000001', (string) DB::table('audit_logs')->get()->toJson());
    }

    /** Every table this job deletes from: one row the day before its day, one the day after. */
    public function test_each_table_of_this_job_loses_the_old_row_and_keeps_the_young_one(): void
    {
        $this->real();
        // The rows stand alone here: what they point to is tested in their own modules.
        $made = [];

        foreach (Keepers::lines() as $class => $lines) {
            foreach ($lines as $table => $keeper) {
                if ($keeper->kind !== 'night' || $keeper->way !== null) {
                    continue;
                }

                $this->alone($table);
                $months = (int) Periods::of($class);
                $cut = Periods::cut($months);
                $made[$table] = [$this->row($table, $cut->subDays(1)), $this->row($table, $cut->addDays(1))];
            }
        }

        $this->assertCount(12, $made);
        $run = RetentionJob::run();
        $this->assertSame([], $run->lines()->whereNotNull('error')->pluck('error', 'table_name')->all());

        foreach ($made as $table => [$old, $young]) {
            $this->assertSame([$young], DB::table($table)->pluck('id')->map(strval(...))->all(), $table);
            $this->assertSame(1, $this->line($run, $table)->removed, $table);
        }
    }

    /** In this test only: a row of this table needs no other row and any word will do. */
    private function alone(string $table): void
    {
        foreach (DB::select("select conname from pg_constraint where contype in ('c', 'f') and conrelid = ?::regclass", [$table]) as $c) {
            DB::statement("alter table {$table} drop constraint {$c->conname}");
        }
    }

    /** A row with only what the table insists on. */
    private function row(string $table, CarbonImmutable $day, array $more = []): string
    {
        $id = (string) Str::uuid7();
        $row = ['id' => $id];

        foreach (DB::table('information_schema.columns')->whereRaw('table_schema = current_schema()')->where('table_name', $table)->where('is_nullable', 'NO')->whereNull('column_default')->where('column_name', '<>', 'id')->get(['column_name', 'data_type', 'character_maximum_length']) as $c) {
            $row[$c->column_name] = match (true) {
                $c->data_type === 'uuid' => (string) Str::uuid7(),
                in_array($c->data_type, ['smallint', 'integer', 'bigint', 'numeric'], true) => 1,
                $c->data_type === 'boolean' => false,
                in_array($c->data_type, ['json', 'jsonb'], true) => '[]',
                $c->data_type === 'date' => $day->toDateString(),
                str_starts_with($c->data_type, 'timestamp') => $day->utc()->toDateTimeString(),
                default => substr(md5($id.$c->column_name), 0, min(8, (int) ($c->character_maximum_length ?: 8))),
            };
        }

        $moment = $day->utc()->toDateTimeString();
        $row = array_replace($row, match ($table) {
            'farm_cases' => ['state' => 'closed', 'closed_at' => $moment],
            'flat_notices' => ['until_on' => $day->toDateString(), 'from_on' => $day->subDays(3)->toDateString()],
            'sms_messages' => ['created_at' => $moment, 'status' => 'sent'],
            'chamber_messages', 'diag_messages', 'mess_messages', 'rent_messages', 'edu_messages', 'flat_messages', 'meeting_messages', 'coop_statements', 'coop_saving_reminders' => ['created_at' => $moment],
            default => [],
        }, $more);

        DB::table($table)->insert($row);

        return $id;
    }

    public function test_books_consents_and_the_audit_log_of_a_running_business_are_never_touched(): void
    {
        // Even when an admin gives the books a short period and says "delete".
        $this->setMonths('financial_records', 1, 'delete', now()->subWeek());
        $this->setMonths('account', 1, 'delete', now()->subWeek());
        $this->real();
        $long = '2019-01-01 00:00:00';
        DB::table('businesses')->where('id', $this->shop->id)->update(['created_at' => $long]);
        $this->alone('consents');
        $this->row('consents', CarbonImmutable::parse($long), ['user_id' => $this->owner->id]);
        $counts = fn () => collect(['vouchers', 'ledger_entries', 'stock_movements', 'accounts', 'consents', 'businesses', 'users', 'audit_logs'])->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->except('audit_logs')->all();
        $before = $counts();

        $run = RetentionJob::run();

        $this->assertSame($before, $counts());
        $this->assertSame(0, $run->errors);
        $this->assertSame(0, $run->lines()->where('table_name', 'vouchers')->where('removed', '>', 0)->count());
        $this->assertSame('law', Keepers::of('financial_records', 'vouchers')->kind);
        $this->assertNull(Keepers::of('financial_records', 'vouchers')->cut(1, false, now()));
        $this->assertSame('guarded', $this->line($run, 'audit_logs')->kind);
        $this->assertSame(0, $this->line($run, 'audit_logs')->removed);
    }

    public function test_what_is_on_hold_stays(): void
    {
        $this->real();
        $other = Business::query()->create(['owner_id' => $this->owner->id, 'name' => 'আরেক দোকান', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার', 'status' => 'active']);
        $mine = $this->sms('2025-01-01 00:00:00');
        $this->sms('2025-01-01 00:00:00', ['business_id' => $other->id]);
        $hold = Holds::place('business', $this->shop->id, 'থানার চিঠি ১২', '2027-06-01', '2027-06-10', $this->owner);

        $run = RetentionJob::run();
        $line = $this->line($run, 'sms_messages');
        $this->assertSame([1, 1, 1], [$line->due, $line->held, $line->removed]);
        $this->assertSame([$mine], DB::table('sms_messages')->pluck('id')->all());
        // Its day to look again is over: it holds on, and an alert says so.
        $this->assertDatabaseHas('system_alerts', ['rule_key' => 'retention.holds', 'status' => 'firing']);

        // A person by mobile, and a whole class.
        Holds::release($hold, 'মামলা শেষ হয়েছে', $this->owner);
        DB::table('sms_messages')->update(['mobile' => $this->owner->mobile]);
        $person = Holds::place('user', $this->owner->id, 'থানার চিঠি ১৩', '2027-06-01', '2027-07-10', $this->owner);
        $this->assertSame(0, RetentionJob::run()->removed);
        Holds::release($person, 'মামলা শেষ হয়েছে', $this->owner);
        $class = Holds::place('class', 'messages', 'থানার চিঠি ১৪', '2027-06-01', '2027-07-10', $this->owner);
        $run = RetentionJob::run();
        $this->assertSame([0, 1, 0], [$this->line($run, 'sms_messages')->due, $this->line($run, 'sms_messages')->held, $run->removed]);
        Holds::release($class, 'মামলা শেষ হয়েছে', $this->owner);
        $this->assertSame(1, RetentionJob::run()->removed);
    }

    public function test_the_jobs_of_other_modules_leave_out_what_is_on_hold_and_the_time_around_a_breach(): void
    {
        $this->alone('notifications');
        $row = fn (string $user) => $this->row('notifications', CarbonImmutable::parse('2025-01-01'), ['business_id' => $this->shop->id, 'user_id' => $user, 'created_at' => '2025-01-01 00:00:00']);
        $row($this->owner->id);
        $row(User::factory()->create()->id);
        Holds::place('user', $this->owner->id, 'থানার চিঠি ১৩', '2027-06-01', '2027-07-10', $this->owner);

        $this->assertSame(1, \App\Modules\Notifications\Support\Notify::purgeOld());
        $this->assertSame([$this->owner->id], DB::table('notifications')->pluck('user_id')->all());
    }

    /** Each job that deletes by age asks for the holds in SQL of its own: with a business and a person on hold none of them fails. */
    public function test_every_job_that_deletes_by_age_runs_while_something_is_on_hold(): void
    {
        Holds::place('business', $this->shop->id, 'থানার চিঠি ১২', '2027-06-01', '2027-07-10', $this->owner);
        Holds::place('user', $this->owner->id, 'থানার চিঠি ১৩', '2027-06-01', '2027-07-10', $this->owner);
        $jobs = collect(Keepers::lines())->flatMap(fn (array $lines) => collect($lines)->where('kind', 'job')->pluck('by'))->push('edu-names', 'chamber-names')->unique();
        $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->filter(fn ($e) => $jobs->contains($e->description));
        $this->assertCount($jobs->count(), $events);

        foreach ([false, true] as $real) {
            $real && $this->real();

            foreach ($events as $event) {
                $event->run($this->app);
                $this->assertSame(0, $event->exitCode, (string) $event->description);
            }
        }
    }

    public function test_names_of_students_and_patients_of_a_business_on_hold_are_not_taken_off_by_night(): void
    {
        foreach (['edu_students', 'chamber_patients'] as $table) {
            $this->alone($table);
        }

        $long = CarbonImmutable::parse('2020-01-01');
        $this->row('edu_students', $long, ['business_id' => $this->shop->id, 'house' => 'coaching', 'left_on' => '2020-01-01']);
        $this->row('chamber_patients', $long, ['business_id' => $this->shop->id, 'house' => 'chamber', 'last_on' => '2020-01-01']);
        $asked = [];
        DB::listen(function ($q) use (&$asked) {
            preg_match('/from "(edu_students|chamber_patients)"/', $q->sql) === 1 && $asked[] = $q->sql;
        });
        Holds::place('business', $this->shop->id, 'থানার চিঠি ১২', '2027-06-01', '2027-07-10', $this->owner);

        $this->assertSame(0, \App\Modules\EduStudents\Support\Wiping::run());
        $this->assertCount(1, $asked);
        $this->assertStringContainsString('"business_id" not in', $asked[0]);
        $this->assertSame(1, DB::table('edu_students')->whereNull('wiped_at')->count());
        \App\Modules\ChamberPatients\Support\Patients::wipeOld();
        $this->assertSame(1, DB::table('chamber_patients')->whereNull('wiped_at')->count());
    }

    /** Before batch 49 the rows of the codes were kept as long as the class said, also when an admin had made that longer. */
    public function test_codes_are_kept_as_long_as_the_class_says_and_a_period_of_nothing_deletes_nothing(): void
    {
        $code = fn (string $at) => DB::table('otp_requests')->insert(['id' => (string) Str::uuid7(), 'kind' => 'code', 'purpose' => 'sign_up', 'mobile_hash' => str_repeat('a', 64), 'state' => 'sent', 'segments' => 1, 'gateway' => 'log', 'created_at' => $at]);
        $code('2027-04-01 00:00:00');
        $code('2026-01-01 00:00:00');
        $this->setMonths('otp', 6);
        $this->assertSame(1, \App\Modules\AccountSecurity\Support\CodeSms::tidy());
        $this->assertSame(1, DB::table('otp_requests')->count());
        $this->setMonths('otp', 1);
        $this->travel(2)->days();
        $this->assertSame(1, \App\Modules\AccountSecurity\Support\CodeSms::tidy());

        // 0 or empty in the settings is a slip, not "all of it".
        $this->assertSame('1970', Retention::before('messages', now())->format('Y'));
        $none = (new \App\Modules\DataRetention\Support\Keeper('night', 'messages', 'sms_messages', 'created_at'))->own(fn () => ['days', 0]);
        $this->assertNull($none->cut(12, false, now()));
    }

    /** An admin who asks for "anonymise" does not get whole rows deleted. */
    public function test_anonymise_never_deletes_whole_rows(): void
    {
        $this->real();
        $this->sms('2020-01-01 00:00:00');
        $this->setMonths('messages', 12, 'anonymise', now()->subWeek());
        $run = RetentionJob::run();
        $this->assertSame([0, 0], [$run->removed, (int) $this->line($run, 'sms_messages')->due]);
        $this->assertSame(1, DB::table('sms_messages')->count());
    }

    /** "Keep for the law" today does not bring back what went last night: a phone from before that loads everything again. */
    public function test_a_phone_that_was_away_for_long_loads_all_again_whatever_the_class_says(): void
    {
        $days = (int) \App\Modules\Sync\Support\SyncSettings::get('tombstone_days');
        $this->setMonths('sync_changes', 3, 'keep_for_law');
        $this->assertSame(now()->subDays($days)->toDateString(), \App\Modules\Sync\Support\Tombstones::horizon()->toDateString());
        $this->assertSame(3, Keepers::leastMonths('sync_changes'));
    }

    public function test_a_table_that_fails_does_not_stop_the_others_and_tells(): void
    {
        $this->real();
        $sms = $this->sms('2025-01-01 00:00:00');
        // A row another row insists on.
        DB::statement('create table keeps_sms (id bigserial primary key, sms_message_id uuid not null references sms_messages(id))');
        DB::table('keeps_sms')->insert(['sms_message_id' => $sms]);
        $this->alone('rent_messages');
        $this->row('rent_messages', CarbonImmutable::parse('2025-01-01'));

        $run = RetentionJob::run();

        $this->assertSame(['failed', 1, 1], [$run->state, $run->errors, $run->removed]);
        $this->assertSame('QueryException 23503', $this->line($run, 'sms_messages')->error);
        $this->assertSame(1, DB::table('sms_messages')->count());
        $this->assertSame(0, DB::table('rent_messages')->count());
        $alert = SystemAlert::query()->where('rule_key', 'retention.failed')->sole();
        $this->assertSame('sms_messages', $alert->context['tables']);
    }

    public function test_two_at_once_and_a_run_that_was_cut_off(): void
    {
        config(['database.connections.second' => config('database.connections.'.config('database.default'))]);
        $second = DB::connection('second');
        $this->assertTrue($second->selectOne("select pg_try_advisory_lock(hashtext('retention.run')) as ok")->ok);
        $this->assertNull(RetentionJob::run());
        $second->select("select pg_advisory_unlock(hashtext('retention.run'))");
        $second->disconnect();

        (new RetentionRun)->forceFill(['mode' => 'real', 'state' => 'running', 'started_at' => now()->subDay()])->save();
        $this->assertSame('done', RetentionJob::run()->state);
        $this->assertSame(['done', 'failed'], RetentionRun::query()->orderBy('state')->pluck('state')->all());
    }

    public function test_small_batches_until_all_is_gone_and_a_stop_when_the_time_is_up(): void
    {
        $this->real();
        config(['hisabdali.data_retention.batch' => 2, 'hisabdali.data_retention.pause_ms' => 0]);
        foreach (range(1, 5) as $i) {
            $this->sms('2025-01-0'.$i.' 00:00:00');
        }
        config(['hisabdali.data_retention.limit_minutes' => 0]);
        $this->assertSame('partial', RetentionJob::run()->state);
        config(['hisabdali.data_retention.limit_minutes' => 120]);
        $this->assertGreaterThan(0, DB::table('sms_messages')->count());
        $this->assertSame('done', RetentionJob::run()->state);
        $this->assertSame(0, DB::table('sms_messages')->count());
    }

    public function test_a_shorter_period_waits_a_day_and_other_jobs_follow_it_only_when_the_deleting_is_on(): void
    {
        $own = now()->subDays(180);
        $same = fn ($a) => $this->assertSame($own->toDateString(), Retention::before('messages', $own)->toDateString(), $a);
        $this->sms('2027-03-01 00:00:00');
        $this->setMonths('messages', 2);

        $same('only counting');
        $this->real();
        $same('it waits');
        $this->assertSame(12, Periods::of('messages'));
        $this->assertSame(0, RetentionJob::run()->removed);

        $this->travel(25)->hours();
        $this->assertSame(2, Periods::of('messages'));
        $this->assertSame(now('Asia/Dhaka')->subMonthsNoOverflow(2)->toDateString(), Retention::before('messages', now()->subDays(180))->setTimezone('Asia/Dhaka')->toDateString());
        // The module's own shorter number stays shorter.
        $this->assertSame(now()->subDays(20)->toDateString(), Retention::before('messages', now()->subDays(20))->toDateString());
        $this->assertSame(1, RetentionJob::run()->removed);

        // Longer, or for the law: at once.
        $this->setMonths('messages', 24);
        $this->assertSame(24, Periods::of('messages'));
        $this->setMonths('messages', 2, 'keep_for_law');
        $this->assertSame('1970', Retention::before('messages', now()->subDays(180))->format('Y'));
        $this->sms('2020-01-01 00:00:00');
        $this->assertSame(0, RetentionJob::run()->removed);
        // And back from the law to deleting waits again.
        $this->setMonths('messages', 2);
        $this->assertNull(Periods::of('messages'));
        $this->assertSame(0, RetentionJob::run()->removed);
    }

    public function test_a_table_taken_off_the_list_or_a_class_that_is_gone_is_left_alone(): void
    {
        $this->real();
        $this->sms('2020-01-01 00:00:00');
        DataClass::query()->where('key', 'messages')->update(['tables' => 'notifications, some_new_table, businesses']);
        $run = RetentionJob::run();
        $this->assertSame(0, $run->removed);
        // A name without a rule is unknown, never deleted; one that is not there is absent.
        $this->assertSame(['absent', 'unknown'], [$this->line($run, 'some_new_table')->kind, $this->line($run, 'businesses')->kind]);
        $this->assertSame(1, DB::table('sms_messages')->count());
    }

    public function test_pictures_of_a_question_and_files_of_papers_thrown_away_go_too(): void
    {
        $this->real();
        array_map($this->alone(...), ['farm_cases', 'farm_case_messages']);
        $case = $this->row('farm_cases', now()->toImmutable()->subMonths(13));
        $message = $this->row('farm_case_messages', now()->toImmutable()->subMonths(13), ['farm_case_id' => $case]);
        // What hangs on a question goes with it, by the keys of these tables.
        DB::statement('alter table farm_case_messages add foreign key (farm_case_id) references farm_cases (id) on delete cascade');
        $this->row('farm_case_photos', now()->toImmutable()->subMonths(13), ['farm_case_id' => $case, 'farm_case_message_id' => $message, 'path' => 'farm_cases/x.jpg']);
        PlantPictures::disk()->put('farm_cases/x.jpg', 'x');

        $paper = (string) Str::uuid7();
        DocumentStore::disk()->put('documents/old.pdf', 'x');
        DB::table('documents')->insert(['id' => $paper, 'business_id' => $this->shop->id, 'documentable_type' => 'business', 'documentable_id' => $this->shop->id, 'kind' => 'other', 'title' => 'পুরনো দলিল', 'file_path' => 'documents/old.pdf', 'original_name' => 'old.pdf', 'mime' => 'application/pdf', 'size_bytes' => 1, 'sha256' => str_repeat('a', 64), 'status' => 'archived', 'archived_at' => now()->subDays(31), 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00']);

        $run = RetentionJob::run();
        $this->assertSame([], $run->lines()->whereNotNull('error')->pluck('error', 'table_name')->all());
        $this->assertSame([0, 0, 0], [DB::table('farm_cases')->count(), DB::table('farm_case_messages')->count(), DB::table('farm_case_photos')->count()]);
        $this->assertFalse(PlantPictures::disk()->exists('farm_cases/x.jpg'));
        $this->assertNotNull(DB::table('documents')->find($paper)->purged_at);
        $this->assertFalse(DocumentStore::disk()->exists('documents/old.pdf'));
    }

    public function test_closed_businesses_are_only_listed(): void
    {
        $this->real();
        $gone = Business::query()->create(['owner_id' => $this->owner->id, 'name' => 'পুরনো দোকান', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার', 'status' => 'closed']);
        $gone->forceFill(['closed_at' => '2021-06-13 00:00:00'])->save();
        $young = Business::query()->create(['owner_id' => $this->owner->id, 'name' => 'নতুন বন্ধ', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার', 'status' => 'closed']);
        $young->forceFill(['closed_at' => '2021-06-20 00:00:00'])->save();

        RetentionJob::run();
        $due = ClosedBusinesses::due();
        $this->assertSame([[$gone->id], '2027-06-13', 2], [array_column($due['rows'], 'id'), $due['rows'][0]->due_on, $due['closed']]);
        $this->assertSame(3, Business::query()->count());
        Holds::place('business', $gone->id, 'থানার চিঠি ১২', '2027-06-01', '2027-07-10', $this->owner);
        $this->assertSame([], ClosedBusinesses::due()['rows']);
    }
}
