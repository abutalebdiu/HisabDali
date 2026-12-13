<?php

namespace App\Modules\SystemHealth\Tests;

use App\Models\AdminMfa;
use App\Models\AuditLog;
use App\Modules\SystemHealth\Support\AlertRules;
use App\Modules\SystemHealth\Support\MonitorSettings;
use App\Support\Auth\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M26.03 alert thresholds (monitor.* settings): the SRS defaults, the page,
 * a change saved with Bangla digits, a reason and the authenticator code,
 * the audit row, the warning below critical rule (above for "low" rules such
 * as crash-free sessions), "nothing changed", the on-call admins and who may
 * change them. Hand-written.
 */
class MonitorSettingsTest extends TestCase
{
    use RefreshDatabase;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        MonitorSettings::flush();
    }

    protected function tearDown(): void
    {
        MonitorSettings::flush();
        parent::tearDown();
    }

    private function signInSuper(): \App\Models\User
    {
        $admin = $this->signInAdmin(['super']);
        $this->secret = Totp::newSecret();
        AdminMfa::query()->create(['user_id' => $admin->getKey(), 'secret' => $this->secret, 'confirmed_at' => now()]);

        return $admin;
    }

    /** The whole form as the page sends it, with changes. */
    private function form(array $changes = []): array
    {
        $form = [];
        foreach (MonitorSettings::all() as $key => $value) {
            if ($key !== 'oncall_admin_ids') {
                $form[$key] = MonitorSettings::number((float) $value);
            }
        }

        return array_replace($form, [
            'change_reason' => 'পাইলটের আগে কিউয়ের সীমা কমানো হলো',
            'code' => Totp::code($this->secret, Totp::step()),
        ], $changes);
    }

    public function test_the_defaults_come_from_the_srs(): void
    {
        $this->assertSame(['warning' => 300.0, 'critical' => 900.0], AlertRules::thresholds('queue.oldest_age'));
        $this->assertSame(['warning' => 600.0, 'critical' => 900.0], AlertRules::thresholds('backup.wal_age'));
        $this->assertSame(['critical', 900.0], AlertRules::judge('queue.oldest_age', 901));
        $this->assertSame(['warning', 99.0], AlertRules::judge('app.crash_free', 98.5));
        $this->assertSame([null, null], AlertRules::judge('app.crash_free', 99.6));
        $this->assertSame(24, MonitorSettings::get('silence_max_hours'));
    }

    public function test_a_super_admin_changes_a_threshold_with_a_reason_and_the_code(): void
    {
        $super = $this->signInSuper();
        $this->get(route('admin.system_health.settings'))->assertOk()->assertSee(__('system_health.settings.rules.queue_oldest_age'));

        $this->put(route('admin.system_health.settings.update'), $this->form([
            'queue_oldest_age_warn' => '২৪০',
            'oncall_admin_ids' => [$super->getKey()],
        ]))->assertRedirect(route('admin.system_health.settings'))
            ->assertSessionHas('success', 'সতর্কতার সীমা সংরক্ষণ হয়েছে');

        MonitorSettings::flush();
        $this->assertSame(240, MonitorSettings::get('queue_oldest_age_warn'));
        $this->assertSame([$super->getKey()], MonitorSettings::oncall());

        $audit = AuditLog::query()->where('event', 'admin.setting.updated')->sole();
        $this->assertSame('পাইলটের আগে কিউয়ের সীমা কমানো হলো', $audit->meta['reason']);
    }

    public function test_warning_must_come_before_critical_and_something_must_change(): void
    {
        $this->signInSuper();

        $this->put(route('admin.system_health.settings.update'), $this->form(['queue_oldest_age_warn' => '1000']))
            ->assertSessionHasErrors(['queue_oldest_age_warn' => 'সতর্কতার সীমা জরুরির সীমার চেয়ে কম হতে হবে']);
        $this->put(route('admin.system_health.settings.update'), $this->form(['app_crash_free_warn' => '96']))
            ->assertSessionHasErrors(['app_crash_free_warn' => 'সতর্কতার সীমা জরুরির সীমার চেয়ে বেশি হতে হবে']);
        $this->put(route('admin.system_health.settings.update'), $this->form())
            ->assertSessionHasErrors(['change_reason' => 'কিছুই বদলায়নি']);
        $this->put(route('admin.system_health.settings.update'), $this->form(['silence_max_hours' => '48']))
            ->assertSessionHasErrors('silence_max_hours');

        $this->assertSame(0, AuditLog::query()->where('event', 'admin.setting.updated')->count());
    }

    public function test_a_wrong_code_saves_nothing(): void
    {
        $this->signInSuper();

        $this->put(route('admin.system_health.settings.update'), $this->form(['queue_oldest_age_warn' => '240', 'code' => '000000']))
            ->assertSessionHasErrors(['code' => __('system_health.restore_errors.step_up')]);

        MonitorSettings::flush();
        $this->assertSame(300, MonitorSettings::get('queue_oldest_age_warn'));
    }

    public function test_only_a_super_admin_may_change_the_thresholds(): void
    {
        $this->signInAdmin(['operations']);
        $this->secret = Totp::newSecret();

        $this->get(route('admin.system_health.settings'))->assertOk()->assertSee(__('system_health.settings.read_only'));
        $this->put(route('admin.system_health.settings.update'), $this->form(['queue_oldest_age_warn' => '240']))->assertForbidden();
    }
}
