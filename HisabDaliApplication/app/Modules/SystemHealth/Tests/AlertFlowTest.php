<?php

namespace App\Modules\SystemHealth\Tests;

use App\Models\AuditLog;
use App\Modules\SystemHealth\Models\SystemAlert;
use App\Modules\SystemHealth\Support\AlertActionException;
use App\Modules\SystemHealth\Support\AlertNotifier;
use App\Modules\SystemHealth\Support\AlertService;
use App\Modules\SystemHealth\Support\MonitorSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M26.03 alerts: one open row per rule and scope (dedupe), warning to critical
 * escalation with the SMS MSG-M26.03-01 to the on-call admins (log stand-in),
 * auto-resolve after the condition stays clear, the admin actions with the
 * version check (AC-M26.03-05, MSG-M26.03-08), the longest silence
 * (MSG-M26.03-07), a note for resolve (MSG-M26.03-06) and who may see and
 * act. Hand-written.
 */
class AlertFlowTest extends TestCase
{
    use RefreshDatabase;

    private const NOTE = 'ডিস্ক থেকে পুরোনো লগ সরানো হয়েছে';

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

    public function test_the_same_rule_and_scope_keeps_one_open_row(): void
    {
        AlertService::raise('queue.oldest_age', 'queue:default', 'warning', 312, 300, 's', ['queue' => 'default']);
        AlertService::raise('queue.oldest_age', 'queue:default', 'warning', 340, 300, 's', ['queue' => 'default']);
        AlertService::raise('queue.oldest_age', 'queue:sms', 'warning', 301, 300, 's', ['queue' => 'sms']);

        $this->assertSame(2, SystemAlert::query()->count());
        $alert = SystemAlert::query()->where('scope_key', 'queue:default')->sole();
        $this->assertSame(2, $alert->occurrences);
        $this->assertSame('340', SystemAlert::number((string) $alert->value));
        $this->assertSame('"default" কিউতে কাজ ৩৪০ সেকেন্ড ধরে অপেক্ষায়', $alert->title('bn'));
        $this->assertSame('Jobs in queue "default" have waited 340 seconds', $alert->title('en'));
        // One event per row: the second breach of the same scope adds none.
        $this->assertSame(2, AuditLog::query()->where('event', 'core.security.alert.raised')->count());
        $this->assertSame([], AlertNotifier::$sent, 'A warning sends no SMS.');
    }

    public function test_a_critical_alert_texts_the_on_call_admins_and_escalation_keeps_one_row(): void
    {
        $oncall = $this->signInAdmin(['operations']);
        MonitorSettings::fake(['oncall_admin_ids' => [$oncall->getKey()]]);

        AlertService::raise('disk.usage', 'disk:app', 'warning', 85, 80, 'pct', ['resource' => 'disk:app']);
        $this->assertSame([], AlertNotifier::$sent);

        $alert = AlertService::raise('uptime.down', 'platform', 'critical', 3, 3, 'count');
        $this->assertCount(1, AlertNotifier::$sent);
        $this->assertSame($oncall->getKey(), AlertNotifier::$sent[0]['to']);
        $this->assertSame('হিসাবডালি সতর্কতা (জরুরি): API সাড়া দিচ্ছে না, ১ মিনিট ধরে', AlertNotifier::$sent[0]['text']);
        $this->assertSame(1, $alert->fresh()->notify_count);

        $escalated = AlertService::raise('disk.usage', 'disk:app', 'critical', 92, 90, 'pct', ['resource' => 'disk:app']);
        $this->assertSame('critical', $escalated->severity);
        $this->assertSame(2, $escalated->version);
        $this->assertSame(1, SystemAlert::query()->where('rule_key', 'disk.usage')->count());
        $this->assertCount(2, AlertNotifier::$sent);

        // The severity is never lowered while the row is open.
        AlertService::raise('disk.usage', 'disk:app', 'warning', 85, 80, 'pct');
        $this->assertSame('critical', $escalated->fresh()->severity);
    }

    public function test_an_alert_resolves_itself_once_the_condition_stays_clear(): void
    {
        AlertService::raise('queue.oldest_age', 'queue:default', 'warning', 312, 300, 's');

        AlertService::clear('queue.oldest_age', 'queue:default');
        $alert = SystemAlert::query()->sole();
        $this->assertNotNull($alert->clear_since);
        $this->assertTrue($alert->isOpen());

        // Breached again: the timer starts over.
        AlertService::raise('queue.oldest_age', 'queue:default', 'warning', 305, 300, 's');
        $this->assertNull($alert->fresh()->clear_since);

        AlertService::clear('queue.oldest_age', 'queue:default');
        $this->travel(11)->minutes();
        AlertService::clear('queue.oldest_age', 'queue:default');

        $alert->refresh();
        $this->assertSame(SystemAlert::RESOLVED, $alert->status);
        $this->assertNotNull($alert->resolved_at);
        $this->assertNull($alert->resolved_by);
        $this->assertSame(1, AuditLog::query()->where('event', 'core.security.alert.auto_resolved')->count());

        // A new breach opens a new row.
        AlertService::raise('queue.oldest_age', 'queue:default', 'warning', 400, 300, 's');
        $this->assertSame(2, SystemAlert::query()->count());
    }

    public function test_two_admins_acknowledging_at_once_one_wins_and_the_other_sees_the_change(): void
    {
        $alert = AlertService::raise('disk.usage', 'disk:app', 'critical', 92, 90, 'pct', ['resource' => 'disk:app']);
        $version = $alert->fresh()->version;
        $stale = $alert->fresh();
        $admin = $this->signInAdmin(['operations']);

        $this->patch(route('admin.system_alerts.act', $alert), ['action' => 'acknowledge', 'version' => $version])
            ->assertRedirect(route('admin.system_alerts.show', $alert))
            ->assertSessionHas('success', $admin->name.' সতর্কতাটি দেখছেন');

        // The second admin loaded the alert before the first one acted (AC-M26.03-05).
        try {
            AlertService::acknowledge($stale, $this->signInAdmin(['operations']), $version);
            $this->fail('The second acknowledgement should be refused.');
        } catch (AlertActionException $e) {
            $this->assertSame('changed', $e->reason);
            $this->assertSame('সতর্কতাটি এর মধ্যে বদলে গেছে। আবার দেখে নিন।', $e->userMessage());
        }

        // Through the page: an action sent with the old version.
        $this->patch(route('admin.system_alerts.act', $alert), ['action' => 'resolve', 'version' => $version, 'note' => self::NOTE])
            ->assertSessionHasErrors(['action' => 'সতর্কতাটি এর মধ্যে বদলে গেছে। আবার দেখে নিন।']);
        $this->patch(route('admin.system_alerts.act', $alert), ['action' => 'acknowledge', 'version' => $version + 1])
            ->assertSessionHasErrors(['action' => 'কেউ আগেই সতর্কতাটি দেখছেন।']);

        $alert->refresh();
        $this->assertSame(SystemAlert::ACKNOWLEDGED, $alert->status);
        $this->assertSame($version + 1, $alert->version);
        $this->assertSame($admin->getKey(), $alert->acknowledged_by);
        $this->assertSame(1, AuditLog::query()->where('event', 'admin.alert.acknowledged')->count());
    }

    public function test_silence_has_a_limit_and_resolve_needs_a_note(): void
    {
        $alert = AlertService::raise('disk.usage', 'disk:app', 'critical', 92, 90, 'pct');
        $this->signInAdmin(['operations']);
        $later = fn (int $hours) => now('Asia/Dhaka')->addHours($hours)->format('Y-m-d H:i');

        $this->patch(route('admin.system_alerts.act', $alert), ['action' => 'silence', 'version' => 1, 'silence_until' => $later(30), 'note' => 'রাতে সার্ভার বদলের কাজ চলছে'])
            ->assertSessionHasErrors(['silence_until' => 'সর্বোচ্চ ২৪ ঘণ্টার জন্য চুপ করানো যায়']);

        // Bangla digits in the time box.
        $until = strtr($later(2), ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
        $this->patch(route('admin.system_alerts.act', $alert), ['action' => 'silence', 'version' => 1, 'silence_until' => $until, 'note' => 'রাতে সার্ভার বদলের কাজ চলছে'])
            ->assertSessionHasNoErrors();
        $alert->refresh();
        $this->assertTrue($alert->isSilenced());
        $this->assertEqualsWithDelta(now()->addHours(2)->getTimestamp(), $alert->silenced_until->getTimestamp(), 61);

        $this->patch(route('admin.system_alerts.act', $alert), ['action' => 'resolve', 'version' => $alert->version, 'note' => 'ঠিক'])
            ->assertSessionHasErrors(['note' => 'কারণ বা মন্তব্য লিখুন (অন্তত ১০ অক্ষর)']);

        $this->patch(route('admin.system_alerts.act', $alert), ['action' => 'resolve', 'version' => $alert->version, 'note' => self::NOTE])
            ->assertSessionHas('success', 'সতর্কতাটি বন্ধ করা হয়েছে');
        $this->assertSame(SystemAlert::RESOLVED, $alert->fresh()->status);
        $this->assertSame(self::NOTE, $alert->fresh()->resolution_note);
    }

    public function test_who_may_see_and_act_on_alerts(): void
    {
        $alert = AlertService::raise('queue.oldest_age', 'queue:default', 'warning', 312, 300, 's', ['queue' => 'default']);

        $this->signInAdmin(['content']);
        $this->get(route('admin.system_alerts.index'))->assertForbidden();
        $this->get(route('admin.system_health.index'))->assertForbidden();

        $this->signInAdmin(['rollout']);
        $this->get(route('admin.system_alerts.index'))->assertOk()->assertSee('"default" কিউতে কাজ ৩১২ সেকেন্ড ধরে অপেক্ষায়');
        $this->get(route('admin.system_alerts.show', $alert))->assertOk()->assertDontSee(__('system_alerts.actions.resolve'));
        $this->patch(route('admin.system_alerts.act', $alert), ['action' => 'acknowledge', 'version' => 1])->assertForbidden();

        $this->signInAdmin(['operations']);
        $this->get(route('admin.system_alerts.show', $alert))->assertOk()->assertSee(__('system_alerts.actions.resolve'));
    }
}
