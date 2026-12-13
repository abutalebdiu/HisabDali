<?php

namespace App\Modules\SystemHealth\Tests;

use App\Models\AdminMfa;
use App\Models\AuditLog;
use App\Modules\SystemHealth\Models\RestoreTest;
use App\Modules\SystemHealth\Models\SystemAlert;
use App\Modules\SystemHealth\Support\AlertNotifier;
use App\Modules\SystemHealth\Support\MonitorSettings;
use App\Modules\SystemHealth\Support\RestoreTests;
use App\Support\Auth\Totp;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M26.02 restore tests and DR drills (PG-D23 "ড্রিল লিখুন"): record a passed
 * drill (MSG-M26.02-04), a drill over the 4-hour RTO fails and cannot be
 * signed off (AC-M26.02-07), a failed check needs a reason (MSG-M26.02-08)
 * and raises NTF-31 (MSG-M26.02-03), a running test is finished later, the
 * sign-off needs the authenticator code (step-up), Bangla digits in the
 * times, the isolated environment is marked destroyed, and who may do what.
 * Hand-written.
 */
class RestoreTestFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        MonitorSettings::flush();
        AlertNotifier::$sent = [];
    }

    protected function tearDown(): void
    {
        MonitorSettings::flush();
        parent::tearDown();
    }

    private static function at(CarbonImmutable $time): string
    {
        return $time->setTimezone('Asia/Dhaka')->format('Y-m-d H:i');
    }

    /** A form for a drill that started 6 hours ago; minutes after the start for data and service ready. */
    private function form(?int $dataMinutes = 64, ?int $serviceMinutes = 100, array $changes = []): array
    {
        $start = CarbonImmutable::now()->subHours(6)->startOfMinute();
        $checks = [];
        foreach (RestoreTests::CHECKS as $check) {
            if ($check !== 'measured_times') {
                $checks[$check] = ['result' => 'pass', 'note' => ''];
            }
        }

        return array_replace_recursive([
            'kind' => 'dr_drill',
            'environment' => 'isolated',
            'backup_label' => 'base-2027-01-03-0200',
            'restore_point' => self::at($start->subHour()),
            'started_at' => self::at($start),
            'data_ready_at' => $dataMinutes === null ? '' : self::at($start->addMinutes($dataMinutes)),
            'service_ready_at' => $serviceMinutes === null ? '' : self::at($start->addMinutes($serviceMinutes)),
            'checks' => $checks,
            'notes' => 'ত্রৈমাসিক ড্রিল, সব ধাপ রানবুক মেনে।',
        ], $changes);
    }

    public function test_a_passed_drill_is_recorded_and_waits_for_sign_off(): void
    {
        $this->signInAdmin(['operations']);

        $response = $this->post(route('admin.restore_tests.store'), $this->form());

        $test = RestoreTest::query()->sole();
        $response->assertRedirect(route('admin.restore_tests.show', $test))
            ->assertSessionHas('success', 'রিস্টোর পরীক্ষা সফল। সময় লেগেছে ১ ঘণ্টা ৪০ মিনিট।');
        $this->assertSame(RestoreTest::PASSED, $test->status);
        $this->assertSame(6000, $test->rtoSeconds());
        $this->assertSame('pass', $test->checks['measured_times']['result']);
        $this->assertTrue($test->needsSignOff());
        $this->assertTrue($test->needsDestroy());
        $this->assertSame(1, AuditLog::query()->where('event', 'admin.restore_test.recorded')->count());

        $this->get(route('admin.restore_tests.show', $test))->assertOk()
            ->assertSee('১ ঘণ্টা ৪০ মিনিট')
            ->assertSee(__('restore_tests.mark_destroyed'))
            // Operations may record but not sign off (admin.backup.approve stand-in: super only).
            ->assertDontSee(__('restore_tests.help.sign_off'));
    }

    public function test_a_drill_over_the_four_hour_target_fails_and_cannot_be_signed_off(): void
    {
        $this->signInAdmin(['operations']);

        // AC-M26.02-07: service ready 4 h 12 min after the start.
        $this->post(route('admin.restore_tests.store'), $this->form(200, 252))
            ->assertSessionHas('error', 'রিস্টোর পরীক্ষা ব্যর্থ: ৪ ঘণ্টার লক্ষ্য। এখনই দেখুন।');

        $test = RestoreTest::query()->sole();
        $this->assertSame(RestoreTest::FAILED, $test->status);
        $this->assertFalse($test->needsSignOff());

        $alert = SystemAlert::query()->where('rule_key', 'backup.restore_failed')->sole();
        $this->assertSame('critical', $alert->severity);
        $this->assertSame('রিস্টোর পরীক্ষা ব্যর্থ: ৪ ঘণ্টার লক্ষ্য। এখনই দেখুন।', $alert->title('bn'));

        $this->signInAdmin(['super']);
        $this->patch(route('admin.restore_tests.sign_off', $test), ['code' => '123456'])
            ->assertSessionHasErrors(['sign_off' => __('system_health.restore_errors.cannot_sign')]);
    }

    public function test_a_failed_or_skipped_check_needs_a_reason(): void
    {
        $this->signInAdmin(['operations']);

        $this->post(route('admin.restore_tests.store'), $this->form(changes: ['checks' => ['ledger_balanced' => ['result' => 'fail']]]))
            ->assertSessionHasErrors(['checks.ledger_balanced.note' => '"ব্যর্থ" বা "চালানো হয়নি" হলে কারণ লিখতে হবে']);
        $this->assertSame(0, RestoreTest::query()->count());

        $this->post(route('admin.restore_tests.store'), $this->form(changes: ['checks' => ['ledger_balanced' => ['result' => 'fail', 'note' => 'একটি ব্যবসার ডেবিট-ক্রেডিট মেলেনি']]]))
            ->assertSessionHas('error', 'রিস্টোর পরীক্ষা ব্যর্থ: খতিয়ান মিলেছে। এখনই দেখুন।');
        $this->assertSame(RestoreTest::FAILED, RestoreTest::query()->sole()->status);
        $this->assertSame(1, SystemAlert::query()->where('rule_key', 'backup.restore_failed')->count());
    }

    public function test_a_running_test_is_finished_later_and_then_is_final(): void
    {
        $this->signInAdmin(['operations']);
        $notRun = [];
        foreach (RestoreTests::CHECKS as $check) {
            if ($check !== 'measured_times') {
                $notRun[$check] = ['result' => 'not_run'];
            }
        }

        // Started, nothing checked yet: no reasons needed while it runs. Bangla digits in the times.
        $form = $this->form(null, null, ['checks' => $notRun]);
        $form['started_at'] = strtr($form['started_at'], ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
        $this->post(route('admin.restore_tests.store'), $form)
            ->assertSessionHas('success', __('system_health.restore.saved_running'));

        $test = RestoreTest::query()->sole();
        $this->assertSame(RestoreTest::RUNNING, $test->status);
        $this->assertSame(self::at(CarbonImmutable::now()->subHours(6)->startOfMinute()), self::at(CarbonImmutable::instance($test->started_at)));

        $this->get(route('admin.restore_tests.edit', $test))->assertOk();
        $finish = $this->form();
        $this->put(route('admin.restore_tests.update', $test), [
            'data_ready_at' => $finish['data_ready_at'],
            'service_ready_at' => $finish['service_ready_at'],
            'checks' => $finish['checks'],
        ])->assertSessionHas('success');
        $this->assertSame(RestoreTest::PASSED, $test->fresh()->status);

        // Final now.
        $this->get(route('admin.restore_tests.edit', $test))->assertRedirect(route('admin.restore_tests.show', $test));
    }

    public function test_sign_off_needs_the_authenticator_code(): void
    {
        $this->signInAdmin(['operations']);
        $this->post(route('admin.restore_tests.store'), $this->form());
        $test = RestoreTest::query()->sole();

        $super = $this->signInAdmin(['super']);
        $secret = Totp::newSecret();
        AdminMfa::query()->create(['user_id' => $super->getKey(), 'secret' => $secret, 'confirmed_at' => now()]);

        $this->patch(route('admin.restore_tests.sign_off', $test), ['code' => '000000'])
            ->assertSessionHasErrors(['code' => __('system_health.restore_errors.step_up')]);
        $this->assertNull($test->fresh()->signed_off_at);

        $code = Totp::code($secret, Totp::step());
        $this->patch(route('admin.restore_tests.sign_off', $test), ['code' => $code, 'note' => 'ফল দেখে নিশ্চিত'])
            ->assertSessionHas('success', 'ড্রিলের ফল অনুমোদিত হয়েছে');

        $test->refresh();
        $this->assertSame($super->getKey(), $test->signed_off_by);
        $this->assertFalse($test->needsSignOff());
        $this->assertSame(1, AuditLog::query()->where('event', 'admin.restore_test.signed_off')->count());

        $this->patch(route('admin.restore_tests.destroyed', $test))->assertSessionHas('success', __('system_health.restore.destroyed_saved'));
        $this->assertNotNull($test->fresh()->destroyed_at);
    }

    public function test_who_may_record_and_sign_off(): void
    {
        $this->signInAdmin(['rollout']);
        $this->get(route('admin.restore_tests.index'))->assertForbidden();

        $this->signInAdmin(['operations']);
        $this->get(route('admin.restore_tests.index'))->assertOk();
        $this->get(route('admin.restore_tests.create'))->assertOk();
        $this->post(route('admin.restore_tests.store'), $this->form());
        $test = RestoreTest::query()->sole();
        $this->patch(route('admin.restore_tests.sign_off', $test), ['code' => '123456'])->assertForbidden();
    }
}
