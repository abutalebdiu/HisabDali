<?php

namespace App\Modules\SystemHealth\Tests;

use App\Modules\SystemHealth\Database\Seeders\SystemHealthSeeder;
use App\Modules\SystemHealth\Models\BackupRun;
use App\Modules\SystemHealth\Models\RestoreTest;
use App\Modules\SystemHealth\Models\SystemAlert;
use App\Modules\SystemHealth\Support\AlertNotifier;
use App\Modules\SystemHealth\Support\BackupCheck;
use App\Modules\SystemHealth\Support\BackupRuns;
use App\Modules\SystemHealth\Support\Heartbeat;
use App\Modules\SystemHealth\Support\MonitorSettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * M26.02 backup runs and backup.check: the backup command is off unless
 * configured and never keeps the password, labels lose addresses and
 * secrets, AC-M26.02-02 (WAL 10 minutes late is a warning, 15 is critical),
 * no full backup at all is critical (MSG-M26.02-02), the sample seeder runs
 * twice safely, and the backup and status pages show the ages. Hand-written.
 */
class BackupMonitoringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        MonitorSettings::flush();
        AlertNotifier::$sent = [];
        config(['hisabdali.system_health.disks' => []]);
    }

    protected function tearDown(): void
    {
        MonitorSettings::flush();
        parent::tearDown();
    }

    public function test_the_backup_command_is_off_by_default(): void
    {
        Process::fake();

        $this->assertSame(['status' => 'disabled'], BackupRuns::runCommand());
        $this->assertSame(0, BackupRun::query()->count());
        Process::assertNothingRan();
    }

    public function test_a_configured_command_records_the_run_without_the_password(): void
    {
        config([
            'hisabdali.system_health.backup_command' => ['pg_dump', '--format=custom', '--file={file}'],
            'database.connections.pgsql.password' => 'never-in-a-row-9x7',
        ]);
        Process::fake(function (PendingProcess $process) {
            $file = substr((string) collect($process->command)->first(fn ($arg) => str_starts_with((string) $arg, '--file=')), 7);
            file_put_contents($file, 'sample dump');

            return Process::result('');
        });

        $result = BackupRuns::runCommand();

        $this->assertSame('ok', $result['status']);
        $run = BackupRun::query()->sole();
        $this->assertSame('base', $run->kind);
        $this->assertSame('ok', $run->status);
        $this->assertSame(hash('sha256', 'sample dump'), $run->checksum);
        $this->assertSame(11, $run->size_bytes);
        $this->assertStringNotContainsString('never-in-a-row-9x7', json_encode($run->toArray()));
        Process::assertRan(fn (PendingProcess $process) => ($process->environment['PGPASSWORD'] ?? null) === 'never-in-a-row-9x7'
            && ! str_contains(implode(' ', (array) $process->command), 'never-in-a-row-9x7'));

        @unlink(storage_path('app/backups/'.$run->backup_label.'.dump'));
    }

    public function test_labels_keep_no_address_or_secret(): void
    {
        $this->assertSame('[address]', BackupRuns::safeLabel('postgres://app:hunter2@db.internal:5432/hisab'));
        $this->assertSame('main [address]', BackupRuns::safeLabel('main app:hunter2@db.internal'));
        $this->assertSame('copy PGPASSWORD=[hidden]', BackupRuns::safeLabel('copy PGPASSWORD=hunter2'));

        $run = BackupRuns::record(['kind' => 'base', 'status' => 'ok', 'backup_label' => 'base-1', 'location_label' => 's3://bucket/key?secret=abc', 'checksum' => 'NOT-HEX']);
        $this->assertSame('[address]', $run->location_label);
        $this->assertNull($run->checksum);
        $this->assertNotNull($run->finished_at);
    }

    public function test_a_late_wal_archive_is_a_warning_at_10_minutes_and_critical_at_15(): void
    {
        // AC-M26.02-02: the archive stopped at 10:00 (Dhaka).
        $stopped = CarbonImmutable::parse('2027-01-05 10:00', 'Asia/Dhaka')->utc();
        $this->travelTo($stopped);
        BackupRuns::record(['kind' => 'base', 'status' => 'ok', 'backup_label' => 'base-2027-01-05-0200', 'started_at' => $stopped->subHours(8), 'finished_at' => $stopped->subHours(7)]);
        BackupRuns::record(['kind' => 'wal', 'status' => 'ok', 'backup_label' => 'wal-1000', 'started_at' => $stopped, 'finished_at' => $stopped]);

        $this->travelTo($stopped->addMinutes(5));
        BackupCheck::evaluate();
        $this->assertSame(0, SystemAlert::query()->where('rule_key', 'backup.wal_age')->count());

        $this->travelTo($stopped->addMinutes(10));
        BackupCheck::evaluate();
        $alert = SystemAlert::query()->where('rule_key', 'backup.wal_age')->sole();
        $this->assertSame('warning', $alert->severity);
        $this->assertSame('ব্যাকআপে দেরি: শেষ লগ পাঠানো হয়েছে ১০ মিনিট আগে', $alert->title('bn'));

        $this->travelTo($stopped->addMinutes(15));
        BackupCheck::evaluate();
        $alert->refresh();
        $this->assertSame('critical', $alert->severity);
        $this->assertSame(1, SystemAlert::query()->where('rule_key', 'backup.wal_age')->count());
    }

    public function test_no_full_backup_at_all_is_critical_and_a_missing_restore_test_is_overdue(): void
    {
        $result = BackupCheck::run();

        $this->assertSame('done', $result['status']);
        $this->assertContains('backup.base_age', $result['problems']);
        $this->assertNotNull(Heartbeat::age('backup_check'));

        $base = SystemAlert::query()->where('rule_key', 'backup.base_age')->sole();
        $this->assertSame('critical', $base->severity);
        $this->assertSame('২৬ ঘণ্টায় কোনো পূর্ণ ব্যাকআপ হয়নি', $base->title('bn'));
        $this->assertSame('warning', SystemAlert::query()->where('rule_key', 'backup.restore_test_overdue')->sole()->severity);
        $this->assertSame('warning', SystemAlert::query()->where('rule_key', 'backup.drill_overdue')->sole()->severity);
    }

    public function test_the_sample_seeder_runs_twice_and_the_pages_show_it(): void
    {
        $this->seed(SystemHealthSeeder::class);
        $counts = [BackupRun::query()->count(), RestoreTest::query()->count(), SystemAlert::query()->count()];
        $this->seed(SystemHealthSeeder::class);
        $this->assertSame($counts, [BackupRun::query()->count(), RestoreTest::query()->count(), SystemAlert::query()->count()]);
        $this->assertSame([17, 2, 2], $counts);

        // The seeded data is current: nothing late or overdue.
        $this->assertSame([], array_values(array_diff(BackupCheck::evaluate(), ['backup.restore_env_left'])));

        $this->signInAdmin(['operations']);
        $this->get(route('admin.backup_runs.index'))->assertOk()
            ->assertSee(__('backup_runs.last_base'))
            ->assertSee(__('backup_runs.command.off'))
            ->assertSee('replication_timeout');
        $run = BackupRun::query()->where('kind', 'base')->latest('started_at')->first();
        $this->get(route('admin.backup_runs.show', $run))->assertOk()->assertSee($run->checksum);
        $this->get(route('admin.restore_tests.index'))->assertOk()->assertSee(__('restore_tests.needs_sign_off'));

        $this->get(route('admin.system_health.index'))->assertOk()->assertSee(__('system_health.cards.database'));
        $this->get(route('admin.system_health.index', ['tab' => 'uptime']))->assertOk()->assertSee(__('system_health.msg.no_data'));
        $this->get(route('admin.system_health.index', ['tab' => 'pilot']))->assertOk();
        $this->get(route('admin.system_alerts.index'))->assertOk()->assertSee('"default" কিউতে কাজ ৩১২ সেকেন্ড ধরে অপেক্ষায়');
        $this->get(route('admin.system_alerts.index', ['show' => 'resolved']))->assertOk()->assertSee('disk:app');
    }
}
