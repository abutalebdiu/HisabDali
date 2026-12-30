<?php

namespace App\Modules\SystemHealth\Support;

use App\Models\User;
use App\Modules\SystemHealth\Models\SystemAlert;
use App\Support\Audit\Audit;
use App\Support\Audit\Mask;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * M26.03 The alert service (SRS item 10 "Internal contract"), static like
 * the other services here. Added by hand.
 *
 *  - raise(): one open alert per rule and scope (FR-M26.03-09). A repeat
 *    breach updates last_seen_at, occurrences and the value; a rise from
 *    warning to critical is routed again as critical, even when
 *    acknowledged (workflow step 4). The severity never goes down while the
 *    alert is open (the highest level reached stays on the row).
 *  - clear(): starts the auto-resolve timer; after monitor.auto_resolve_minutes
 *    of clear evaluations the alert resolves itself with one recovery notice.
 *  - sendRepeats(): critical, not acknowledged, not silenced alerts are sent
 *    again every monitor.critical_repeat_minutes.
 *  - acknowledge(), silence(), endSilence(), resolve(): the admin actions
 *    (FR-M26.03-13), each with the row's version: a stale version is
 *    VERSION_CONFLICT (MSG-M26.03-08), so of two admins acting at once the
 *    first wins (AC-M26.03-05). Every action writes an audit event.
 *  - purgeOld(): resolved rows older than alerts_keep_days are deleted.
 */
final class AlertService
{
    public static function raise(string $ruleKey, string $scopeKey, string $severity, float|int|string $value, float|int|string $threshold, string $unit, array $context = []): SystemAlert
    {
        $severity = $severity === 'critical' ? 'critical' : 'warning';
        $context = self::cleanContext($context);
        $now = now();

        try {
            return self::raiseOnce($ruleKey, $scopeKey, $severity, $value, $threshold, $unit, $context, $now);
        } catch (QueryException $e) {
            // 23505: another evaluator opened the same rule and scope a moment ago; update that row instead.
            if ($e->getCode() !== '23505') {
                throw $e;
            }

            return self::raiseOnce($ruleKey, $scopeKey, $severity, $value, $threshold, $unit, $context, $now);
        }
    }

    private static function raiseOnce(string $ruleKey, string $scopeKey, string $severity, float|int|string $value, float|int|string $threshold, string $unit, array $context, $now): SystemAlert
    {
        [$alert, $why] = DB::transaction(function () use ($ruleKey, $scopeKey, $severity, $value, $threshold, $unit, $context, $now) {
            $open = SystemAlert::query()->open()->where('rule_key', $ruleKey)->where('scope_key', $scopeKey)->lockForUpdate()->first();

            if ($open === null) {
                $alert = new SystemAlert;
                $alert->forceFill([
                    'rule_key' => $ruleKey,
                    'scope_key' => $scopeKey,
                    'severity' => $severity,
                    'status' => SystemAlert::FIRING,
                    'value' => self::decimal($value),
                    'threshold' => self::decimal($threshold),
                    'unit' => $unit,
                    'context' => $context,
                    'first_seen_at' => $now,
                    'last_seen_at' => $now,
                    'occurrences' => 1,
                ])->save();

                Audit::record('core.security.alert.raised', $alert,
                    summary: __('system_health.audit.raised', ['rule' => $ruleKey, 'scope' => $scopeKey], 'bn'),
                    meta: ['rule' => $ruleKey, 'scope' => $scopeKey, 'severity' => $severity],
                    business: false, actorType: 'system');

                return [$alert, 'new'];
            }

            $escalated = $open->severity === 'warning' && $severity === 'critical';
            $open->forceFill([
                'value' => self::decimal($value),
                'threshold' => $escalated || $open->severity === $severity ? self::decimal($threshold) : $open->threshold,
                'last_seen_at' => $now,
                'occurrences' => $open->occurrences + 1,
                'context' => array_replace((array) $open->context, $context),
                'clear_since' => null,
            ]);

            if ($escalated) {
                $open->forceFill(['severity' => 'critical', 'status' => SystemAlert::FIRING, 'version' => $open->version + 1]);
            }

            $open->save();

            return [$open, $escalated ? 'escalated' : null];
        });

        if ($why !== null) {
            AlertNotifier::notify($alert, $why);
        }

        return $alert;
    }

    /** The condition is clear now: start the timer, or resolve when it has been clear long enough. */
    public static function clear(string $ruleKey, string $scopeKey): void
    {
        $alert = SystemAlert::query()->open()->where('rule_key', $ruleKey)->where('scope_key', $scopeKey)->first();

        if ($alert === null) {
            return;
        }

        if ($alert->clear_since === null) {
            $alert->forceFill(['clear_since' => now()])->save();

            return;
        }

        if ($alert->clear_since->lte(now()->subMinutes((int) MonitorSettings::get('auto_resolve_minutes')))) {
            $done = SystemAlert::query()->whereKey($alert->getKey())->where('version', $alert->version)->update([
                'status' => SystemAlert::RESOLVED,
                'resolved_at' => now(),
                'resolved_by' => null,
                'version' => $alert->version + 1,
                'updated_at' => now(),
            ]);

            if ($done === 1) {
                $alert->refresh();
                Audit::record('core.security.alert.auto_resolved', $alert,
                    summary: __('system_health.audit.auto_resolved', ['rule' => $ruleKey, 'scope' => $scopeKey], 'bn'),
                    meta: ['rule' => $ruleKey, 'scope' => $scopeKey],
                    business: false, actorType: 'system');
                AlertNotifier::notify($alert, 'resolved');
            }
        }
    }

    /** Repeat critical alerts nobody has acknowledged (BR-M26.03-03). Returns how many were sent again. */
    public static function sendRepeats(): int
    {
        $before = now()->subMinutes((int) MonitorSettings::get('critical_repeat_minutes'));
        $count = 0;

        SystemAlert::query()
            ->where('status', SystemAlert::FIRING)
            ->where('severity', 'critical')
            ->where(fn ($q) => $q->whereNull('silenced_until')->orWhere('silenced_until', '<=', now()))
            ->where(fn ($q) => $q->whereNull('last_notified_at')->orWhere('last_notified_at', '<=', $before))
            ->orderBy('first_seen_at')
            ->each(function (SystemAlert $alert) use (&$count) {
                AlertNotifier::notify($alert, 'repeat');
                $count++;
            });

        return $count;
    }

    public static function acknowledge(SystemAlert $alert, User $admin, int $version, ?string $note = null): SystemAlert
    {
        if ($alert->status !== SystemAlert::FIRING) {
            throw new AlertActionException($alert->status === SystemAlert::RESOLVED ? 'not_open' : 'already_acknowledged');
        }

        return self::act($alert, $version, [
            'status' => SystemAlert::ACKNOWLEDGED,
            'acknowledged_by' => $admin->getKey(),
            'acknowledged_at' => now(),
            'ack_note' => $note === '' ? null : $note,
        ], 'admin.alert.acknowledged', ['note' => $note], [SystemAlert::FIRING]);
    }

    public static function silence(SystemAlert $alert, User $admin, int $version, CarbonImmutable $until, string $reason): SystemAlert
    {
        $max = (int) MonitorSettings::get('silence_max_hours');

        if ($until->lte(now())) {
            throw new AlertActionException('silence_past');
        }

        if ($until->gt(now()->addHours($max)->addMinute())) {
            throw new AlertActionException('silence_too_long', ['hours' => \App\Support\Display::digits((string) $max)]);
        }

        return self::act($alert, $version, [
            'silenced_until' => $until,
            'silenced_by' => $admin->getKey(),
            'silence_reason' => $reason,
        ], 'admin.alert.silenced', ['note' => $reason, 'until' => $until->toIso8601String()]);
    }

    /** Ends a silence early (edge case "Cancellation"): repeats resume at the next evaluation. */
    public static function endSilence(SystemAlert $alert, User $admin, int $version): SystemAlert
    {
        if (! $alert->isSilenced()) {
            throw new AlertActionException('not_silenced');
        }

        return self::act($alert, $version, ['silenced_until' => now()], 'admin.alert.silenced', ['note' => 'ended', 'until' => now()->toIso8601String()]);
    }

    public static function resolve(SystemAlert $alert, User $admin, int $version, string $note): SystemAlert
    {
        $alert = self::act($alert, $version, [
            'status' => SystemAlert::RESOLVED,
            'resolved_at' => now(),
            'resolved_by' => $admin->getKey(),
            'resolution_note' => $note,
        ], 'admin.alert.resolved', ['note' => $note]);

        AlertNotifier::notify($alert, 'resolved');

        return $alert;
    }

    /** Resolved alerts older than the keep days are deleted (BR-M26.03-04). Returns the number deleted. */
    public static function purgeOld(): int
    {
        // M26.06, M26.08 (batch 49): not longer than the class of logs, and never those of the time around a data breach.
        return \App\Modules\DataRetention\Support\Holds::freeLogs(\App\Support\Privacy\Retention::free(SystemAlert::query(), 'system_logs'), 'first_seen_at')
            ->where('status', SystemAlert::RESOLVED)
            ->where('resolved_at', '<', \App\Support\Privacy\Retention::before('system_logs', now()->subDays((int) HealthSettings::get('alerts_keep_days'))))
            ->delete();
    }

    /** One versioned update with its audit event, in one transaction. */
    private static function act(SystemAlert $alert, int $version, array $values, string $event, array $meta, ?array $fromStatuses = null): SystemAlert
    {
        if (! $alert->isOpen()) {
            throw new AlertActionException('not_open');
        }

        return DB::transaction(function () use ($alert, $version, $values, $event, $meta, $fromStatuses) {
            $query = SystemAlert::query()->whereKey($alert->getKey())->where('version', $version)->where('status', '<>', SystemAlert::RESOLVED);

            if ($fromStatuses !== null) {
                $query->whereIn('status', $fromStatuses);
            }

            $done = $query->update($values + ['version' => $version + 1, 'updated_at' => now()]);

            if ($done !== 1) {
                throw new AlertActionException('changed');
            }

            $alert->refresh();
            Audit::record($event, $alert,
                summary: __('system_health.audit.'.str_replace('admin.alert.', '', $event), ['rule' => $alert->rule_key, 'scope' => $alert->scope_key], 'bn'),
                meta: $meta + ['rule' => $alert->rule_key, 'scope' => $alert->scope_key, 'version' => $alert->version],
                business: false);

            return $alert;
        });
    }

    /** Labels only: scalar values, short, secrets dropped, phone numbers masked. */
    private static function cleanContext(array $context): array
    {
        $out = [];
        foreach (Mask::meta($context) as $key => $value) {
            if (is_scalar($value) || $value === null) {
                $out[(string) $key] = is_string($value) ? mb_substr($value, 0, 60) : $value;
            }
        }

        return $out;
    }

    private static function decimal(float|int|string $value): string
    {
        return number_format((float) $value, 4, '.', '');
    }
}
