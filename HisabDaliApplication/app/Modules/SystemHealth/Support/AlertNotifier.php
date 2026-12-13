<?php

namespace App\Modules\SystemHealth\Support;

use App\Modules\SystemHealth\Models\SystemAlert;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;

/**
 * M26.03 routing of an alert (BR-M26.03-03, NTF-30 and NTF-31). Added by hand.
 *
 * STAND-IN: the platform has no admin in-app notices and no SMS to admins
 * yet (M22.02 admin side, M22.01 admin SMS). So:
 *  - the "in-app" notice is the alert row itself, shown on PG-D23 and as the
 *    status card of the admin dashboard, plus one line on the alert log channel;
 *  - the "SMS" to each on-call admin (monitor.oncall_admin_ids) is one line on
 *    the alert log channel with the admin's user id (never the number) and the
 *    rendered message MSG-M26.03-01 / -02, capped by monitor.sms_max_per_hour per
 *    person (a cache counter per hour). When admin SMS exists, sendSms() is the
 *    one place to change: send through the SMS gateway, outside the daily cap
 *    (FR-M26.03-10, BR-NTF-01).
 * During an announced maintenance window, uptime.down and api.* alerts are
 * recorded but not sent (workflow step 6). A silenced alert sends nothing.
 */
final class AlertNotifier
{
    /** @var list<array{to: string, text: string}> lines "sent" in this process (tests read them) */
    public static array $sent = [];

    /**
     * Route an alert. $why: new, escalated, repeat or resolved.
     * Returns the number of SMS lines written (0 for a warning).
     */
    public static function notify(SystemAlert $alert, string $why): int
    {
        if (self::inMaintenance($alert->rule_key)) {
            self::channel()->info('alert.held_for_maintenance', ['kind' => 'alert', 'rule' => $alert->rule_key, 'scope' => $alert->scope_key, 'why' => $why]);

            return 0;
        }

        $critical = $alert->severity === 'critical';
        $resolved = $why === 'resolved';

        // In-app notice (stand-in): one line for the admin panel's history.
        self::channel()->log($critical && ! $resolved ? 'critical' : 'warning', 'alert.'.$why, [
            'kind' => 'alert',
            'alert_id' => (string) $alert->getKey(),
            'rule' => $alert->rule_key,
            'scope' => $alert->scope_key,
            'severity' => $alert->severity,
            'value' => SystemAlert::number((string) $alert->value),
            'threshold' => SystemAlert::number((string) $alert->threshold),
            'unit' => $alert->unit,
        ]);

        $sms = 0;
        // SMS only for critical alerts, and the recovery notice only when the alert had gone by SMS.
        $bySms = $resolved ? ($critical && $alert->notify_count > 0) : $critical;

        if ($bySms && ($resolved || ! $alert->isSilenced())) {
            $text = $resolved ? self::resolvedText($alert) : self::criticalText($alert);

            foreach (MonitorSettings::oncall() as $userId) {
                $sms += self::sendSms($userId, $text) ? 1 : 0;
            }
        }

        if (! $resolved) {
            $alert->forceFill(['last_notified_at' => now(), 'notify_count' => min(32767, $alert->notify_count + 1)])->saveQuietly();
        }

        return $sms;
    }

    /** MSG-M26.03-01 in Bangla (Bangla SMS are UCS-2 in any case). */
    public static function criticalText(SystemAlert $alert): string
    {
        $minutes = max(1, (int) $alert->first_seen_at->diffInMinutes(now()));

        return __('system_health.msg.sms_critical', [
            'app' => __('system_health.app_name', [], 'bn'),
            'title' => $alert->title('bn'),
            'duration' => \App\Support\Display::digits(__('system_health.duration_m', ['m' => $minutes], 'bn')),
        ], 'bn');
    }

    /** MSG-M26.03-02 in Bangla. */
    public static function resolvedText(SystemAlert $alert): string
    {
        return __('system_health.msg.sms_resolved', [
            'app' => __('system_health.app_name', [], 'bn'),
            'title' => $alert->title('bn'),
        ], 'bn');
    }

    /** English SMS are kept GSM-7 safe (FR-NTF-16): dashes and curly quotes become plain ones. */
    public static function gsmSafe(string $text): string
    {
        return strtr($text, ['—' => '-', '–' => '-', '“' => '"', '”' => '"', '‘' => "'", '’' => "'", '•' => '*']);
    }

    /** True when the rule is held during an announced maintenance window now. */
    public static function inMaintenance(string $rule, ?CarbonImmutable $at = null): bool
    {
        if ($rule !== 'uptime.down' && ! str_starts_with($rule, 'api.')) {
            return false;
        }

        $at ??= CarbonImmutable::now();

        foreach ((array) HealthSettings::get('maintenance_windows') as $window) {
            try {
                $from = CarbonImmutable::parse((string) ($window['from'] ?? ''));
                $to = CarbonImmutable::parse((string) ($window['to'] ?? ''));
            } catch (\Throwable) {
                continue;
            }

            if ($at->betweenIncluded($from, $to)) {
                return true;
            }
        }

        return false;
    }

    /** One SMS line to one on-call admin, within the hourly cap. */
    private static function sendSms(string $userId, string $text): bool
    {
        $key = 'monitor:sms:'.$userId.':'.now()->format('YmdH');
        $max = (int) MonitorSettings::get('sms_max_per_hour');

        if ((int) Cache::get($key, 0) >= $max) {
            self::channel()->warning('alert.sms_capped', ['kind' => 'alert', 'to_user_id' => $userId, 'max_per_hour' => $max]);

            return false;
        }

        Cache::put($key, (int) Cache::get($key, 0) + 1, now()->addHours(2));
        self::$sent[] = ['to' => $userId, 'text' => $text];
        self::channel()->critical('alert.sms', ['kind' => 'alert', 'to_user_id' => $userId, 'text' => $text]);

        return true;
    }

    public static function channel(): LoggerInterface
    {
        return HealthLog::channel((string) HealthSettings::get('alert_channel'));
    }
}
