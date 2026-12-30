<?php

namespace App\Modules\SystemHealth\Tests;

use App\Models\AuditLog;
use App\Modules\LaunchReview\Support\LaunchChecks;
use App\Modules\SystemHealth\Models\BackupRun;
use App\Modules\SystemHealth\Models\RestoreTest;
use App\Modules\SystemHealth\Models\SystemAlert;
use App\Modules\SystemHealth\Support\AlertNotifier;
use App\Modules\SystemHealth\Support\BackupCheck;
use App\Modules\SystemHealth\Support\BackupCrypt;
use App\Modules\SystemHealth\Support\BackupException;
use App\Modules\SystemHealth\Support\BackupRuns;
use App\Modules\SystemHealth\Support\Backups;
use App\Modules\SystemHealth\Support\BackupStore;
use App\Modules\SystemHealth\Support\MonitorSettings;
use App\Modules\SystemHealth\Support\RestoreChecks;
use App\Modules\SystemHealth\Support\RestoreRun;
use App\Modules\SystemHealth\Support\RestoreTests;
use App\Support\Security\SensitiveData;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\ExecutableFinder;
use Tests\TestCase;

/**
 * M26.02 (batch 49) This server's own backup: a real night with pg_dump, the
 * lock, the second place and a real restore test (left out where pg_dump is
 * missing), and with pretended programs what goes wrong: too old, stopped,
 * no key, no second place; which copies stay; which database may be dropped;
 * the wish of an admin; alerts, pages and the launch check. Hand-written.
 */
class ServerBackupTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        MonitorSettings::flush();
        AlertNotifier::$sent = [];
        $this->dir = sys_get_temp_dir().'/hisab-backup-'.Str::lower(Str::random(10));
        mkdir($this->dir, 0700);
        config([
            'hisabdali.system_health.disks' => [],
            'hisabdali.system_health.backup_dir' => $this->dir,
            'hisabdali.system_health.backup.on' => true,
            'hisabdali.system_health.backup.free_mb' => 1,
            'hisabdali.system_health.backup.key' => 'base64:'.base64_encode(random_bytes(32)),
        ]);
    }

    protected function tearDown(): void
    {
        MonitorSettings::flush();
        \Illuminate\Support\Facades\File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /** A storage service of another company, pretended. */
    private function far(): void
    {
        config(['filesystems.disks.far' => ['driver' => 's3', 'bucket' => 'x'], 'hisabdali.system_health.backup.far_disk' => 'far']);
        Storage::fake('far');
    }

    /** pg_dump writes a file, the others answer as they should. */
    private function pretend(string $version = '99.1', int $exit = 0, string $said = ''): void
    {
        Process::fake(function (PendingProcess $process) use ($version, $exit, $said) {
            $command = (array) $process->command;
            if (in_array('--version', $command, true)) {
                return Process::result('pg_dump (PostgreSQL) '.$version);
            }
            if (in_array('--list', $command, true)) {
                return Process::result('; 215; TABLE DATA public users postgres');
            }

            $file = collect($command)->first(fn ($x) => str_starts_with((string) $x, '--file=') && $x !== '--file=-');
            $file !== null && file_put_contents(substr($file, 7), 'a dump with names in it');

            return Process::result('', $said, $exit);
        });
    }

    private function why(callable $do): ?string
    {
        try {
            $do();
        } catch (BackupException $e) {
            return $e->reason;
        }

        return null;
    }

    /** @return list<string> */
    private function throwaway(): array
    {
        return DB::table('pg_database')->whereRaw("starts_with(datname, 'hisab_restore_test_')")->orderBy('datname')->pluck('datname')->all();
    }

    public function test_a_real_night_and_a_real_restore(): void
    {
        if ((new ExecutableFinder)->find('pg_dump') === null || (new ExecutableFinder)->find('tar') === null) {
            $this->markTestSkipped('No pg_dump or tar on this machine.');
        }

        $this->far();
        config(['database.connections.beside' => config('database.connections.pgsql')]);
        $beside = DB::connection('beside');
        $before = $this->throwaway();
        [$user, $business, $first, $second] = [(string) Str::uuid(), (string) Str::uuid(), (string) Str::uuid(), (string) Str::uuid()];
        $paper = fn (string $id, string $bytes, bool $sealed = false) => ['id' => $id, 'business_id' => $business, 'documentable_type' => 'test', 'documentable_id' => $business, 'file_path' => 'backup-test/'.$id, 'mime' => 'image/webp', 'sha256' => hash('sha256', $bytes), 'sealed' => $sealed];
        $root = storage_path('app/private/backup-test');
        is_dir($root) || mkdir($root, 0700, true);

        try {
            // Written for good, beside the transaction of the test: pg_dump sees only that.
            $beside->table('users')->insert(['id' => $user, 'name' => 'ব্যাকআপের মানুষ', 'mobile' => '+8801'.random_int(300000000, 999999999), 'password' => 'x']);
            $beside->table('businesses')->insert(['id' => $business, 'owner_id' => $user, 'name' => 'ব্যাকআপের দোকান', 'type' => 'farm', 'district' => 'ঢাকা', 'upazila' => 'সাভার']);
            $beside->table('documents')->insert($paper($first, 'first paper'));
            file_put_contents($root.'/'.$first, 'first paper');

            // The first night: everything.
            $this->travelTo($night = CarbonImmutable::parse('2027-03-01 01:10', 'Asia/Dhaka'));
            $this->artisan('hisab:backup', ['--scheduled' => true])->assertSuccessful();
            $base = BackupRun::query()->where('kind', 'base')->sole();
            $files = BackupRun::query()->where('kind', 'files')->sole();
            $this->assertSame(['ok', 'base-2027-03-01-0110.dump.enc', true, 'far'], [$base->status, $base->file_name, $base->encrypted, $base->far_disk]);
            $this->assertSame(['ok', null, true], [$files->status, $files->full_run_id, $files->encrypted]);
            $this->assertEqualsCanonicalizing([$base->file_name, $files->file_name], array_values(array_diff(scandir($this->dir), ['.', '..'])));
            $this->assertSame(0600, fileperms($this->dir.'/'.$base->file_name) & 0777);
            $this->assertStringNotContainsString('PGDMP', (string) file_get_contents($this->dir.'/'.$base->file_name));
            $this->assertSame($base->size_bytes, Storage::disk('far')->size('hisabdali-backup/'.$base->file_name));
            $this->assertSame(1, $base->facts['counts']['businesses']);

            // The second night: only the new paper, a sealed one.
            $sealed = SensitiveData::encrypt('second paper');
            $beside->table('documents')->insert($paper($second, 'second paper', true));
            file_put_contents($root.'/'.$second, $sealed);
            touch($root.'/'.$second, $night->addHours(12)->getTimestamp());
            $this->travelTo($night->addDay());
            $this->assertSame('ok', Backups::run()['status']);
            $more = BackupRun::query()->where('kind', 'files')->orderByDesc('started_at')->first();
            $this->assertSame((string) $files->id, (string) $more->full_run_id);
            $this->assertSame([1, $files->facts['files'] + 1], [$more->facts['files'], $more->facts['all']]);

            // Brought back from the second place, because the file here is gone.
            $newest = BackupRun::query()->where('kind', 'base')->orderByDesc('started_at')->first();
            unlink($this->dir.'/'.$newest->file_name);
            $result = RestoreRun::run();
            $this->assertSame('passed', $result['status'], json_encode($result, JSON_UNESCAPED_UNICODE).json_encode($result['test']->checks, JSON_UNESCAPED_UNICODE));
            $test = RestoreTest::query()->sole();
            $this->assertSame([$newest->backup_label, 'monthly_auto', 'isolated'], [$test->backup_label, $test->kind, $test->environment]);
            $this->assertNotNull($test->destroyed_at);
            $this->assertSame(array_fill_keys(RestoreTests::CHECKS, 'pass'), array_map(fn ($c) => $c['result'], array_replace(array_flip(RestoreTests::CHECKS), $test->checks)));
            $this->assertStringContainsString('২ কাগজ', $test->checks['files_sample']['note']);
            $this->assertStringNotContainsString('ব্যাকআপের মানুষ', json_encode($test->toArray(), JSON_UNESCAPED_UNICODE));
            $this->assertSame($before, $this->throwaway());
            $this->assertSame([], glob($this->dir.'/restore-*'));

            // A paper that is not in the copy of the files is found out; the database is dropped all the same.
            $beside->table('documents')->insert($paper((string) Str::uuid(), 'never saved'));
            $this->travelTo($night->addDays(2));
            $this->assertSame('ok', Backups::run()['status']);
            $result = RestoreRun::run();
            $this->assertSame('failed', $result['status']);
            $this->assertSame('fail', $result['test']->checks['files_sample']['result']);
            $this->assertSame('pass', $result['test']->checks['row_counts']['result']);
            $this->assertSame(1, SystemAlert::query()->where('rule_key', 'backup.restore_failed')->count());

            // A file somebody changed is not brought back at all.
            $newest = BackupRun::query()->where('kind', 'base')->orderByDesc('started_at')->first();
            $path = $this->dir.'/'.$newest->file_name;
            $bytes = file_get_contents($path);
            $bytes[1000] = $bytes[1000] === 'x' ? 'y' : 'x';
            file_put_contents($path, $bytes);
            $this->artisan('hisab:backup-restore-test', ['--run' => $newest->backup_label])->expectsOutput(__('backup_jobs.errors.broken'))->assertFailed();
            $this->assertSame($before, $this->throwaway());
        } finally {
            $beside->table('documents')->where('business_id', $business)->delete();
            $beside->table('businesses')->where('id', $business)->delete();
            $beside->table('users')->where('id', $user)->delete();
            DB::purge('beside');
            array_map(unlink(...), glob($root.'/*') ?: []);
            rmdir($root);
        }
    }

    public function test_only_a_database_of_the_test_may_be_dropped(): void
    {
        $good = 'hisab_restore_test_20270301_0123456789ab';
        $this->assertTrue(RestoreRun::mayDrop($good));

        foreach ([(string) config('database.connections.pgsql.database'), 'hisabdali', 'postgres', '', 'hisab_restore_test_', 'hisab_restore_test_live', 'hisab_restore_test_20270301_0123456789AB', "{$good}\n", " {$good}", "{$good}\"; DROP DATABASE hisabdali; --", 'x'.$good, 'hisab_restore_test_20270301_0123456789abc', 'hisab_restore_test_২০২৭০৩০১_0123456789ab'] as $name) {
            $this->assertFalse(RestoreRun::mayDrop($name), $name);
        }

        // Even with the right shape: not when the application itself works in it.
        config(['database.connections.other' => ['driver' => 'pgsql', 'url' => 'pgsql://a:b@localhost:5432/'.$good]]);
        $this->assertFalse(RestoreRun::mayDrop($good));
        config(['database.connections.other' => ['driver' => 'pgsql', 'database' => $good]]);
        $this->assertFalse(RestoreRun::mayDrop($good));
    }

    public function test_a_restore_test_without_a_backup_or_with_a_broken_program_says_so(): void
    {
        $this->assertSame('no_backup', RestoreRun::run()['error_code']);
        $this->assertSame(0, RestoreTest::query()->count());

        $this->pretend();
        $this->assertSame('ok', Backups::run(only: 'base')['status']);
        $before = $this->throwaway();
        $this->pretend(exit: 3, said: 'pg_restore: error: could not extend file "base/1/2": No space left on device at db.internal');
        $result = RestoreRun::run();
        $this->assertSame(['failed', 'no_space'], [$result['status'], $result['error_code']]);
        $test = RestoreTest::query()->sole();
        $this->assertSame(['fail', 'not_run'], [$test->checks['restore_completed']['result'], $test->checks['ledger_balanced']['result']]);
        $this->assertStringNotContainsString('db.internal', json_encode($test->toArray()));
        $this->assertNotNull($test->destroyed_at);
        $this->assertSame($before, $this->throwaway());

        // One that was cut off gets its result at the next one, and its database goes; one of another installation stays.
        $mark = (new \ReflectionMethod(RestoreRun::class, 'mark'))->invoke(null);
        $home = \App\Modules\SystemHealth\Support\BackupTools::open('beside');
        $home->statement('CREATE DATABASE hisab_restore_test_20270101_aaaaaaaaaaaa');
        $home->statement("COMMENT ON DATABASE hisab_restore_test_20270101_aaaaaaaaaaaa IS '{$mark}'");
        $home->statement('CREATE DATABASE hisab_restore_test_20270101_bbbbbbbbbbbb');
        $cut = RestoreTests::record(['kind' => 'monthly_auto', 'environment' => 'isolated', 'backup_label' => 'b', 'restore_point' => CarbonImmutable::now(), 'started_at' => CarbonImmutable::now(), 'checks' => []]);

        try {
            RestoreRun::run();
            $this->assertSame([...$before, 'hisab_restore_test_20270101_bbbbbbbbbbbb'], $this->throwaway());
        } finally {
            $home->statement('DROP DATABASE IF EXISTS hisab_restore_test_20270101_aaaaaaaaaaaa');
            $home->statement('DROP DATABASE hisab_restore_test_20270101_bbbbbbbbbbbb');
            DB::purge('beside');
        }

        $this->assertSame('failed', $cut->refresh()->status);
        $this->assertNotNull($cut->destroyed_at);
    }

    public function test_the_checks_find_what_is_wrong(): void
    {
        $db = DB::connection();
        $user = \App\Models\User::factory()->create();
        $business = (string) Str::uuid();
        DB::table('businesses')->insert(['id' => $business, 'owner_id' => $user->id, 'name' => 'ক', 'type' => 'farm', 'district' => 'ঢাকা', 'upazila' => 'সাভার']);

        $facts = json_decode(json_encode(RestoreChecks::facts($db)), true);
        foreach ([RestoreChecks::rowCounts($db, $facts), RestoreChecks::ledger($db), RestoreChecks::parties($db), RestoreChecks::stock($db), RestoreChecks::audit($db, $facts), RestoreChecks::keys($db)] as $check) {
            $this->assertTrue($check[0], $check[1]);
        }

        \App\Models\User::factory()->create();
        $this->assertFalse(RestoreChecks::rowCounts($db, $facts)[0]);
        $facts['audit'][now('UTC')->toDateString()] = [1, 'x'];
        $this->assertFalse(RestoreChecks::audit($db, $facts)[0]);

        // What could never be written with the triggers on: an entry that does not balance.
        DB::statement('SET LOCAL session_replication_role = replica');
        $entry = (string) Str::uuid();
        DB::table('ledger_entries')->insert(['id' => $entry, 'business_id' => $business, 'entry_date' => '2027-01-01', 'entry_kind' => 'original', 'source_type' => 't', 'source_id' => '1', 'total' => 500, 'posting_rule' => 't']);
        DB::table('ledger_lines')->insert(['id' => (string) Str::uuid(), 'entry_id' => $entry, 'business_id' => $business, 'entry_date' => '2027-01-01', 'line_no' => 1, 'account_id' => (string) Str::uuid(), 'debit' => 500, 'party_id' => (string) Str::uuid()]);
        $this->assertFalse(RestoreChecks::ledger($db)[0]);
        $this->assertFalse(RestoreChecks::parties($db)[0]);
        DB::statement('SET LOCAL session_replication_role = origin');

        DB::table('admin_mfa')->insert(['user_id' => $user->id, 'secret' => 'open to everybody']);
        $this->assertFalse(RestoreChecks::keys($db)[0]);
    }

    public function test_the_lock(): void
    {
        [$a, $b] = [$this->dir.'/a', $this->dir.'/b'];

        foreach ([0, 5, 1048576, 2097152 + 7] as $size) {
            file_put_contents($a, $plain = $size === 0 ? '' : random_bytes($size));
            BackupCrypt::lock($a, $b, BackupCrypt::key());
            $this->assertSame(hash('sha256', $plain), BackupCrypt::hashInside($b));
        }

        // Cut short, added to, and with another key.
        $whole = file_get_contents($b);
        file_put_contents($b, substr($whole, 0, 40 + 1048576 + 17));
        $this->assertSame('broken', $this->why(fn () => BackupCrypt::hashInside($b)));
        file_put_contents($b, $whole.'x');
        $this->assertSame('broken', $this->why(fn () => BackupCrypt::hashInside($b)));
        file_put_contents($b, $whole);
        $old = config('hisabdali.system_health.backup.key');
        config(['hisabdali.system_health.backup.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->assertSame('wrong_key', $this->why(fn () => BackupCrypt::hashInside($b)));
        config(['hisabdali.system_health.backup.old_keys' => ' '.$old.' ,']);
        $this->artisan('hisab:backup-open', ['file' => $b, 'to' => $this->dir.'/c'])->assertSuccessful();
        $this->assertSame(hash('sha256', $plain), hash_file('sha256', $this->dir.'/c'));
        $this->artisan('hisab:backup-open', ['file' => $b, 'to' => $this->dir.'/c'])->assertFailed();

        config(['hisabdali.system_health.backup.key' => null, 'hisabdali.system_health.backup.old_keys' => null]);
        $this->assertSame('no_key', $this->why(fn () => BackupCrypt::hashInside($b)));
        config(['hisabdali.system_health.backup.key' => config('app.key')]);
        $this->assertSame('same_key', $this->why(fn () => BackupCrypt::key()));
    }

    public function test_what_goes_wrong_leaves_a_code_and_nothing_else_and_the_admins_hear_of_it(): void
    {
        $try = function (): BackupRun {
            $this->assertSame('failed', Backups::run(only: 'base')['status']);
            $this->assertSame([], array_values(array_diff(scandir($this->dir), ['.', '..'])));

            return BackupRun::query()->orderByDesc('created_at')->orderByDesc('backup_label')->firstOrFail();
        };

        $this->pretend('9.6');
        $this->assertSame('tool_too_old', $try()->error_code);

        $this->travel(1)->minutes();
        $this->pretend(exit: 1, said: 'pg_dump: error: connection to server at "db.internal" failed: FATAL: password authentication failed for user "hisab"');
        $run = $try();
        $this->assertSame('db_login', $run->error_code);
        $this->assertStringNotContainsString('db.internal', json_encode($run->toArray()));

        $this->travel(1)->minutes();
        config(['hisabdali.system_health.backup.free_mb' => PHP_INT_MAX >> 24]);
        $this->pretend();
        $this->assertSame('no_space', $try()->error_code);
        config(['hisabdali.system_health.backup.free_mb' => 1]);

        // A key that is wrong: rather no copy than one that only seems locked.
        $this->travel(1)->minutes();
        $key = config('hisabdali.system_health.backup.key');
        config(['hisabdali.system_health.backup.key' => 'base64:c2hvcnQ=']);
        $this->assertSame('bad_key', $try()->error_code);
        config(['hisabdali.system_health.backup.key' => $key]);

        $this->assertContains('backup.run_failed', BackupCheck::evaluate());
        $alert = SystemAlert::query()->where('rule_key', 'backup.run_failed')->sole();
        $this->assertSame('critical', $alert->severity);
        $this->assertStringStartsWith('ব্যাকআপ নেওয়া যায়নি (base-', $alert->title('bn'));
        $this->assertContains('backup.files_late', BackupCheck::evaluate());

        // A good one ends it; one that was cut off is told as such.
        $this->travel(1)->minutes();
        $stuck = BackupRuns::start('base', 'base-stuck');
        $this->assertSame('ok', Backups::run()['status']);
        $this->assertSame('stopped', $stuck->refresh()->error_code);
        $this->assertNull(Backups::lastFailed('base'));
        $this->assertSame([], array_intersect(BackupCheck::evaluate(), ['backup.run_failed', 'backup.files_late', 'backup.base_age']));
    }

    public function test_the_password_goes_only_into_the_environment(): void
    {
        config(['database.connections.src' => ['password' => 'never-in-a-row-9x7'] + config('database.connections.pgsql'), 'hisabdali.system_health.backup_connection' => 'src']);
        $this->pretend();
        $this->assertSame('ok', Backups::run(only: 'base')['status']);
        Process::assertRan(fn (PendingProcess $p) => ($p->environment['PGPASSWORD'] ?? null) === 'never-in-a-row-9x7' && in_array('--format=custom', (array) $p->command, true) && in_array('--no-password', (array) $p->command, true));
        Process::assertDidntRun(fn (PendingProcess $p) => str_contains(implode(' ', (array) $p->command), 'never-in-a-row-9x7'));
        $this->assertStringNotContainsString('never-in-a-row-9x7', json_encode(BackupRun::query()->sole()->toArray()).file_get_contents($this->dir.'/'.BackupRun::query()->sole()->file_name));
    }

    public function test_the_second_place(): void
    {
        $this->pretend();
        $this->assertSame('far_none', BackupStore::far()['problem']);

        // A folder on this same disk, and one that is not mounted, are no second place.
        mkdir($this->dir.'/mount');
        config(['hisabdali.system_health.backup.far_disk' => 'backup_mount', 'filesystems.disks.backup_mount.root' => $this->dir.'/mount']);
        $this->assertSame('far_same_disk', BackupStore::far()['problem']);
        config(['filesystems.disks.backup_mount.root' => $this->dir.'/not-there']);
        $this->assertSame('far_not_there', BackupStore::far()['problem']);
        $this->assertSame('ok', Backups::run(only: 'base')['status']);
        $this->assertDirectoryDoesNotExist($this->dir.'/not-there');
        $this->assertSame('far_not_there', BackupRun::query()->sole()->far_error);
        $this->assertContains('backup.copy_missing', BackupCheck::evaluate());
        config(['hisabdali.system_health.backup.far_disk' => 'public']);
        $this->assertSame('far_public', BackupStore::far()['problem']);
        rmdir($this->dir.'/mount');

        // To another company nothing goes unlocked.
        $this->far();
        $key = config('hisabdali.system_health.backup.key');
        config(['hisabdali.system_health.backup.key' => null]);
        $this->assertSame('far_needs_key', BackupStore::far()['problem']);
        $this->travel(1)->minutes();
        Backups::run(only: 'base');
        $this->assertSame([], Storage::disk('far')->allFiles());

        // With the key again: the new one goes, the unlocked one of before stays here.
        config(['hisabdali.system_health.backup.key' => $key]);
        $this->travel(1)->days();
        Backups::run(only: 'base');
        $this->assertCount(2, $there = Storage::disk('far')->allFiles());
        $this->assertCount(2, array_filter($there, fn ($f) => str_ends_with($f, '.enc')));

        // A night when it did not answer is made good the next night.
        config(['hisabdali.system_health.backup.far_disk' => 'nobody']);
        $this->travel(1)->days();
        Backups::run(only: 'base');
        config(['hisabdali.system_health.backup.far_disk' => 'far']);
        $this->travel(1)->days();
        Backups::run(only: 'base');
        $this->assertCount(4, Storage::disk('far')->allFiles());
        $this->assertNotContains('backup.copy_missing', BackupCheck::evaluate());
        $far = fn () => collect(LaunchChecks::all())->firstWhere('key', 'far_copy');
        $this->assertTrue($far()['ok']);
        config(['hisabdali.system_health.backup.far_disk' => null]);
        $this->assertFalse($far()['ok']);
        $this->assertStringContainsString('HISAB_BACKUP_DISK', LaunchChecks::words($far(), 'bad'));
    }

    public function test_which_copies_stay(): void
    {
        $this->far();
        config(['hisabdali.system_health.backup.keep' => ['daily' => 14, 'weekly' => 0, 'monthly' => 3], 'hisabdali.system_health.backup.files_keep_days' => 5]);
        $this->travelTo(CarbonImmutable::parse('2027-06-20 02:00', 'Asia/Dhaka'));
        $make = function (string $kind, int $days, ?string $full = null): string {
            $at = now()->subDays($days);
            $name = $kind.'-'.$days;
            file_put_contents($this->dir.'/'.$name, 'x');
            Storage::disk('far')->put('hisabdali-backup/'.$name, 'x');
            $run = BackupRuns::record(['kind' => $kind, 'status' => 'ok', 'source' => 'command', 'backup_label' => $name, 'size_bytes' => 1, 'started_at' => $at, 'finished_at' => $at]);
            $run->forceFill(['file_name' => $name, 'far_disk' => 'far', 'far_at' => $at, 'full_run_id' => $full])->save();

            return (string) $run->id;
        };
        for ($d = 160; $d >= 0; $d--) {
            $make('base', $d);
        }
        $full = $make('files', 12);
        $make('files', 11, $full);
        $make('files', 4, $full);
        $old = $make('files', 30);

        BackupStore::prune();

        // 14 days, and the first copies of April, May and June still inside three months (those begin on March 20).
        $kept = fn (string $kind) => BackupRun::query()->where('kind', $kind)->whereNull('removed_at')->orderByDesc('started_at')->pluck('backup_label')->map(fn ($l) => (int) Str::afterLast($l, '-'))->all();
        $this->assertSame([...range(0, 13), 19, 50, 80, 92], $kept('base'));
        // The full copy stays as long as a smaller one needs it.
        $this->assertSame([4, 12], $kept('files'));
        $this->assertNotNull(BackupRun::query()->find($old)->removed_at);
        $this->assertCount(20, glob($this->dir.'/*'));
        $this->assertCount(20, Storage::disk('far')->allFiles());

        // Never the last good one, however old.
        $this->travel(400)->days();
        BackupStore::prune();
        $this->assertSame([[0], [4, 12]], [$kept('base'), $kept('files')]);

        // A name that leads out of the folder is no file of ours.
        $this->assertNull(BackupStore::path((new BackupRun)->forceFill(['file_name' => '../../.env'])));
    }

    public function test_an_admin_asks_and_the_scheduler_makes_it(): void
    {
        $this->pretend();
        $this->signInAdmin(['finance']);
        $this->post(route('admin.backup_runs.ask'))->assertForbidden();

        $admin = $this->signInAdmin(['operations']);
        $this->get(route('admin.backup_runs.index'))->assertOk()->assertSee(__('backup_jobs.page.ask'))
            ->assertSee('HISAB_BACKUP_DISK')->assertSee('HISAB_RESTORE_TEST')->assertDontSee(__('backup_jobs.page.no_key'));
        $this->post(route('admin.backup_runs.ask'))->assertSessionHas('success', __('backup_jobs.page.asked'));
        $this->post(route('admin.backup_runs.ask'))->assertSessionHas('success', __('backup_jobs.page.asked_before'));
        Process::assertNothingRan();
        $this->assertSame(1, AuditLog::query()->where('event', 'admin.backup.asked')->count());
        $this->get(route('admin.backup_runs.index'))->assertOk()->assertSee(__('backup_jobs.page.waiting'));

        $this->artisan('hisab:backup', ['--wanted' => true])->assertSuccessful();
        $this->assertSame([(string) $admin->id, 'ok'], array_values(BackupRun::query()->where('kind', 'base')->sole()->only(['recorded_by', 'status'])));
        $this->assertFalse(Backups::wanted());
        $this->artisan('hisab:backup', ['--wanted' => true])->assertSuccessful();
        $this->assertSame(2, BackupRun::query()->count());

        foreach (['bn', 'en'] as $locale) {
            $this->withSession(['locale' => $locale]);
            $page = $this->get(route('admin.backup_runs.index'))->assertOk()->getContent();
            $page .= $this->get(route('admin.backup_runs.show', BackupRun::query()->where('kind', 'base')->sole()))->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/(backup_jobs|backup_runs)\.[a-z_]+\.?[a-z_]*(?=[<\s])/', strip_tags($page));
        }
        $this->assertStringContainsString('Copy in a second place', $page);

        $bn = require app_path('Modules/SystemHealth/lang/bn/backup_jobs.php');
        $en = require app_path('Modules/SystemHealth/lang/en/backup_jobs.php');
        $this->assertSame(array_keys(\Illuminate\Support\Arr::dot($bn)), array_keys(\Illuminate\Support\Arr::dot($en)));
    }

    public function test_a_folder_that_is_open_or_out_of_reach(): void
    {
        $this->pretend();

        // Where the web server hands files out no backup is written, and the second place may not lie there.
        foreach ([public_path('copies'), storage_path('app/public/copies')] as $open) {
            config(['hisabdali.system_health.backup_dir' => $open]);
            $result = Backups::run(only: 'base');
            $this->assertSame('folder_public', $result['runs'][0]['error_code']);
            $this->assertDirectoryDoesNotExist($open);
        }

        // cron and the website are two users: the page opens all the same.
        config(['hisabdali.system_health.backup_dir' => '/proc/hisab/backups', 'hisabdali.system_health.backup.far_disk' => 'backup_mount', 'filesystems.disks.backup_mount.root' => $this->dir]);
        $this->signInAdmin(['operations']);
        $this->get(route('admin.backup_runs.index'))->assertOk()->assertSee(__('backup_jobs.errors.folder_public'));
        BackupCheck::evaluate();
        $this->assertSame('folder', Backups::run(only: 'base')['runs'][0]['error_code']);
        config(['filesystems.disks.backup_mount.root' => storage_path('app/public')]);
        $this->assertSame('far_public', BackupStore::far()['problem']);
    }

    public function test_copies_and_opened_files_are_for_nobody_else(): void
    {
        $this->pretend();
        umask(0022);
        $this->assertSame('ok', Backups::run(only: 'base')['status']);
        $run = BackupRun::query()->sole();
        config(['filesystems.disks.beside' => ['driver' => 'local', 'root' => $this->dir.'/far']]);
        (new \ReflectionMethod(BackupStore::class, 'copy'))->invoke(null, $run, 'beside');
        $this->assertSame(0644, fileperms($this->dir.'/far/hisabdali-backup/'.$run->file_name) & 0777, 'without the mask');

        config(['hisabdali.system_health.backup.far_disk' => 'far', 'filesystems.disks.far' => ['driver' => 's3', 'bucket' => 'x']]);
        Storage::set('far', Storage::build(['driver' => 'local', 'root' => $this->dir.'/service']));
        BackupStore::copyWaiting();
        $this->assertSame(0600, fileperms($this->dir.'/service/hisabdali-backup/'.$run->file_name) & 0777);
        $this->assertSame(0022, umask());

        // While a large file is being opened it is already closed to others.
        $locked = $this->dir.'/'.$run->file_name;
        BackupCrypt::unlock($locked, $this->dir.'/open');
        $this->assertSame([0600, 0022], [fileperms($this->dir.'/open') & 0777, umask()]);

        // Its first bytes were changed: not taken for a file that was never locked.
        file_put_contents($locked, 'X'.substr(file_get_contents($locked), 1));
        $this->assertSame('broken', $this->why(fn () => BackupCrypt::unlock($locked, $this->dir.'/open2')));
        $this->assertFileDoesNotExist($this->dir.'/open2');
    }

    public function test_a_log_that_cannot_be_written_does_not_end_the_night(): void
    {
        // On a full disk both fail: the copy and the line in the log.
        config(['logging.channels.monitor' => ['driver' => 'single', 'path' => '/proc/hisab/monitor.log']]);
        $this->pretend(exit: 1, said: 'pg_dump: error: could not write to file: No space left on device');
        $result = Backups::run();
        $this->assertSame(['failed', ['base', 'files']], [$result['status'], array_column($result['runs'], 'kind')]);
        $this->assertSame('no_space', $result['runs'][0]['error_code']);
    }

    public function test_a_wish_is_not_lost_while_another_backup_runs(): void
    {
        $this->pretend();
        $admin = $this->signInAdmin(['operations']);
        Backups::ask($admin);
        $lock = \Illuminate\Support\Facades\Cache::lock('backup:run', 60);
        $lock->get();
        $this->artisan('hisab:backup', ['--wanted' => true])->assertSuccessful();
        $this->assertTrue(Backups::wanted());
        $lock->release();
        $this->artisan('hisab:backup', ['--wanted' => true])->assertSuccessful();
        $this->assertFalse(Backups::wanted());
        $this->assertSame((string) $admin->id, BackupRun::query()->where('kind', 'base')->sole()->recorded_by);
    }

    public function test_the_nightly_backup_takes_away_what_a_cut_off_restore_test_left(): void
    {
        $this->pretend();
        $before = $this->throwaway();
        $mark = (new \ReflectionMethod(RestoreRun::class, 'mark'))->invoke(null);
        $home = \App\Modules\SystemHealth\Support\BackupTools::open('beside');
        $home->statement('CREATE DATABASE hisab_restore_test_20270101_cccccccccccc');
        $home->statement("COMMENT ON DATABASE hisab_restore_test_20270101_cccccccccccc IS '{$mark}'");
        mkdir($this->dir.'/restore-abc');
        file_put_contents($this->dir.'/restore-abc/base.dump', 'x');

        try {
            // Not while a test runs.
            $lock = \Illuminate\Support\Facades\Cache::lock('backup:restore_test', 60);
            $lock->get();
            Backups::run(only: 'base');
            $this->assertCount(count($before) + 1, $this->throwaway());
            $lock->release();
            $this->travel(1)->minutes();
            $this->assertSame('ok', Backups::run(only: 'base')['status']);
            $this->assertSame($before, $this->throwaway());
            $this->assertDirectoryDoesNotExist($this->dir.'/restore-abc');
        } finally {
            $home->statement('DROP DATABASE IF EXISTS hisab_restore_test_20270101_cccccccccccc');
            DB::purge('beside');
        }
    }

    public function test_the_new_database_has_the_letters_of_the_real_one(): void
    {
        $home = \App\Modules\SystemHealth\Support\BackupTools::open('beside');
        $said = [];
        $home->listen(function ($q) use (&$said) {
            $said[] = $q->sql;
        });
        $name = (new \ReflectionMethod(RestoreRun::class, 'make'))->invoke(null, $home);

        try {
            $of = fn (string $db) => (array) DB::table('pg_database')->where('datname', $db)->first(['encoding', 'datcollate', 'datctype']);
            $this->assertSame($of((string) $home->getDatabaseName()), $of($name));
            // Said out loud: the default of the server may be SQL_ASCII, where a Bangla name is too long for its column.
            $this->assertStringContainsString("ENCODING 'UTF8'", implode("\n", $said));
        } finally {
            (new \ReflectionMethod(RestoreRun::class, 'drop'))->invoke(null, $home, $name);
            DB::purge('beside');
        }
    }

    public function test_when_it_runs_by_itself(): void
    {
        $events = collect(app(Schedule::class)->events())->keyBy('description');
        $this->assertSame(['10 1 * * *', 'Asia/Dhaka', true], [$events['backup-nightly']->expression, $events['backup-nightly']->timezone, $events['backup-nightly']->runInBackground]);
        $this->assertTrue($events->has('backup-wanted') && $events->has('backup-restore-test'));

        config(['hisabdali.system_health.backup.on' => null]);
        $this->assertFalse(Backups::on());
        $this->artisan('hisab:backup', ['--scheduled' => true])->expectsOutput(__('backup_jobs.console.disabled'))->assertSuccessful();
        $this->assertSame(0, BackupRun::query()->count());
        $this->app['env'] = 'production';
        $this->assertTrue(Backups::on());
        config(['hisabdali.system_health.backup.on' => false]);
        $this->assertFalse(Backups::on());
        $this->app['env'] = 'testing';

        // The restore test: the first Sunday, and only when somebody switched it on.
        $this->travelTo(CarbonImmutable::parse('2027-02-07 04:00', 'Asia/Dhaka'));
        $this->assertFalse(RestoreRun::due());
        config(['hisabdali.system_health.backup.restore_test' => 'true']);
        $this->assertTrue(RestoreRun::due());
        $this->travelTo(CarbonImmutable::parse('2027-02-14 04:00', 'Asia/Dhaka'));
        $this->assertFalse(RestoreRun::due());
    }
}
