<?php

namespace App\Modules\Breaches\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Breaches\Models\BreachIncident;
use App\Modules\Breaches\Models\BreachIncidentEvent;
use App\Modules\Breaches\Models\BreachIncidentSubject;
use App\Modules\DataExports\Support\DataExports;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\ModuleRegistry\Support\Rollouts;
use App\Modules\SystemHealth\Models\SystemAlert;
use App\Modules\SystemHealth\Support\StepUp;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * M26.08 The breach procedure (BreachService of §10). Added by hand.
 * Every change locks the incident row, checks the version (FR-ID-05,
 * VERSION_CONFLICT), adds one append-only event (FR-M26.08-03) and one
 * audit entry with the reference (§11; subject IDs never go into the
 * audit changes). Refusals are BreachException.
 *
 * Notices (waves, SMS cap) are in BreachNotices, the authority report in
 * BreachReport.
 *
 * Holds: breach_incident_subjects.legal_hold, read by heldSubjects(), and
 * log_hold_from/until, read by logHoldWindows() and isLogHeld(). Every job
 * that deletes by age reads both beside the holds an admin places (M26.06,
 * DataRetention\Support\Holds, batch 49). Step-up uses M26.03's StepUp (the admin's authenticator).
 */
final class Breaches
{
    public const TRIAGE_FIELDS = ['summary', 'started_at', 'severity', 'exposure', 'data_categories', 'systems', 'estimated_subjects', 'affected_scope'];

    public const ACTIONS = ['sign_out_users', 'sign_out_all', 'expire_exports', 'suspend_business', 'module_off', 'manual'];

    public const MANUAL = ['rotate_keys', 'block_addresses', 'remove_admin_access', 'reset_authenticator', 'raise_sms_cap', 'other'];

    // ── open ────────────────────────────────────────────────────────────

    /**
     * Open an incident (workflow step 1). $data: summary, detected_at,
     * detection_source, system_alert_id, started_at.
     *
     * @throws BreachException
     */
    public static function open(array $data, User $actor): BreachIncident
    {
        $alertId = $data['system_alert_id'] ?? null;
        $detected = CarbonImmutable::parse($data['detected_at'] ?? now());

        if ($alertId !== null && $alertId !== '') {
            self::guardAlert((string) $alertId);
        } else {
            $alertId = null;
        }

        try {
            $incident = DB::transaction(function () use ($data, $detected, $alertId, $actor) {
                $year = (int) $detected->timezone('Asia/Dhaka')->format('Y');

                if (DB::getDriverName() === 'pgsql') {
                    DB::select('SELECT pg_advisory_xact_lock(?)', [27308000 + $year]);
                }

                $seq = (int) BreachIncident::query()->where('ref_year', $year)->max('ref_seq') + 1;

                $row = new BreachIncident;
                $row->forceFill([
                    'ref' => sprintf('BR-%02d-%04d', $year % 100, $seq),
                    'ref_year' => $year,
                    'ref_seq' => $seq,
                    'summary' => (string) $data['summary'],
                    'detected_at' => $detected,
                    'detection_source' => $alertId ? 'alert' : (string) ($data['detection_source'] ?? 'other'),
                    'system_alert_id' => $alertId,
                    'started_at' => ! empty($data['started_at']) ? CarbonImmutable::parse($data['started_at']) : null,
                    'status' => 'open',
                    'opened_by' => $actor->getKey(),
                    'report_due_at' => ($h = BreachSettings::deadlineHours()) ? $detected->addHours($h) : null,
                ])->save();

                self::event($row, 'opened', $actor, null, ['source' => $row->detection_source, 'alert' => $alertId !== null]);
                Audit::record('admin.breach.opened', $row,
                    summary: __('breaches.audit.opened', ['ref' => $row->ref], 'bn'),
                    meta: ['ref' => $row->ref, 'source' => $row->detection_source],
                    business: false, actor: $actor);

                return $row;
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23505' && $alertId !== null) {
                self::guardAlert($alertId);
            }

            throw $e;
        }

        // FR-M26.08-02: NTF-34 at once.
        BreachMessenger::adminsInApp(__('breaches.msg.opened', ['ref' => $incident->ref, 'summary' => Str::limit($incident->summary, 120)], 'bn'), incident: $incident);
        BreachMessenger::adminsSms($incident);

        return $incident;
    }

    /** MSG-M26.08-13: one incident per alert. */
    private static function guardAlert(string $alertId): void
    {
        if ($linked = BreachIncident::query()->where('system_alert_id', $alertId)->first()) {
            throw new BreachException('VALIDATION_FAILED', __('breaches.msg.alert_already_linked', ['ref' => $linked->ref]), 'system_alert_id');
        }

        if (! Schema::hasTable('system_alerts') || ! class_exists(SystemAlert::class) || ! SystemAlert::query()->whereKey($alertId)->exists()) {
            throw new BreachException('VALIDATION_FAILED', __('breaches.msg.alert_missing'), 'system_alert_id');
        }
    }

    // ── triage and notes ────────────────────────────────────────────────

    /**
     * Update the triage fields with a note (workflow step 2). The first
     * severity places the holds (FR-M26.08-04); a rise to high or critical
     * sends MSG-M26.08-02 again.
     *
     * @throws BreachException
     */
    public static function update(BreachIncident $incident, array $data, string $note, int $version, User $actor): BreachIncident
    {
        $rise = false;

        $row = self::change($incident, $version, function (BreachIncident $row) use ($data, $note, $actor, &$rise) {
            self::guardNotClosed($row);
            $before = $row->only(self::TRIAGE_FIELDS);
            $oldSeverity = $row->severity;

            foreach (self::TRIAGE_FIELDS as $field) {
                if (array_key_exists($field, $data)) {
                    $row->{$field} = $data[$field];
                }
            }

            if ($row->started_at !== null && $row->started_at->gt($row->detected_at)) {
                throw new BreachException('VALIDATION_FAILED', __('breaches.msg.started_after_detected'), 'started_at');
            }

            $changed = array_values(array_filter(self::TRIAGE_FIELDS, fn ($f) => json_encode($before[$f] ?? null) !== json_encode($row->{$f})));
            $firstTriage = $oldSeverity === null && $row->severity !== null;

            if ($firstTriage) {
                $row->triaged_at = now();
            }

            $row->save();

            self::event($row, 'updated', $actor, $note, [
                'fields' => $changed,
                'severity' => $row->severity,
                'suggested' => Severity::suggest((array) $row->data_categories, (string) $row->exposure, $row->estimated_subjects),
            ]);

            // Labels only: never the summary or the scope text.
            $labels = array_intersect_key(['severity' => [$oldSeverity, $row->severity], 'exposure' => [$before['exposure'] ?? null, $row->exposure]], array_flip($changed));
            Audit::record('admin.breach.updated', $row,
                summary: __('breaches.audit.updated', ['ref' => $row->ref], 'bn'),
                changes: $labels, meta: ['ref' => $row->ref, 'fields' => $changed], business: false, actor: $actor);

            if ($firstTriage || ($row->severity !== null && $row->log_hold_from === null)) {
                self::placeHolds($row, $actor);
            }

            $rank = array_flip(BreachIncident::SEVERITIES);
            $rise = in_array($row->severity, ['high', 'critical'], true)
                && ($oldSeverity === null || $rank[$row->severity] > $rank[$oldSeverity]);
        });

        if ($rise) {
            BreachMessenger::adminsSms($row);
        }

        return $row;
    }

    /** A note alone (10–2,000 characters). */
    public static function note(BreachIncident $incident, string $note, User $actor): void
    {
        DB::transaction(function () use ($incident, $note, $actor) {
            $row = BreachIncident::query()->lockForUpdate()->findOrFail($incident->getKey());
            self::event($row, 'note', $actor, $note);
            Audit::record('admin.breach.updated', $row, summary: __('breaches.audit.note', ['ref' => $row->ref], 'bn'),
                meta: ['ref' => $row->ref, 'note' => true], business: false, actor: $actor);
        });
    }

    /**
     * Workflow step 3 / FR-M26.08-04: the log hold from started_at − 24 h
     * (or detected_at − 7 days) until close + 30 days, and legal holds on
     * the listed users and businesses. Both recorded as one event.
     */
    private static function placeHolds(BreachIncident $row, ?User $actor): void
    {
        $from = $row->started_at
            ? $row->started_at->copy()->subHours((int) BreachSettings::get('log_hold_before_hours'))
            : $row->detected_at->copy()->subDays((int) BreachSettings::get('log_hold_unknown_days'));

        if ($row->log_hold_from === null || $from->lt($row->log_hold_from)) {
            $row->forceFill(['log_hold_from' => $from])->saveQuietly();
        }

        $held = self::holdSubjects($row);
        self::event($row, 'hold_placed', $actor, null, ['log_from' => $row->log_hold_from->toIso8601String(), 'legal_holds' => $held]);
    }

    /** Legal holds on the incident's users and businesses not yet held. Returns how many. */
    private static function holdSubjects(BreachIncident $row): int
    {
        return BreachIncidentSubject::query()->where('incident_id', $row->getKey())
            ->whereIn('subject_type', ['user', 'business'])->where('legal_hold', false)
            ->update(['legal_hold' => true, 'held_at' => now(), 'released_at' => null, 'updated_at' => now()]);
    }

    // ── subjects ────────────────────────────────────────────────────────

    /**
     * Add subjects from a query helper (BR-M26.08-05). Returns rows added.
     *
     * @throws BreachException
     */
    public static function listSubjects(BreachIncident $incident, string $queryKey, CarbonInterface $from, CarbonInterface $to, array $params, array $categories, User $actor): int
    {
        if ($from->gte($to) || $from->diffInDays($to) > (int) BreachSettings::get('query_window_max_days')) {
            throw new BreachException('VALIDATION_FAILED', __('breaches.msg.window_invalid'), 'window_to');
        }

        $rows = SubjectQueries::run($queryKey, $from, $to, $params);

        return self::addSubjects($incident, $rows, $categories, 'query', $actor, ['query' => $queryKey, 'from' => $from->toIso8601String(), 'to' => $to->toIso8601String()]);
    }

    /** Add subjects from a CSV file. @throws BreachException */
    public static function importCsv(BreachIncident $incident, string $path, array $categories, User $actor): int
    {
        return self::addSubjects($incident, SubjectQueries::csv($path), $categories, 'csv', $actor, ['csv' => true]);
    }

    /**
     * One row per (incident, type, id); categories merged for a row already
     * listed (§9). Counts only in the event and the audit entry.
     *
     * @param  list<array{0: string, 1: string, 2: ?string}>  $rows
     */
    private static function addSubjects(BreachIncident $incident, array $rows, array $categories, string $source, User $actor, array $meta): int
    {
        $allowed = (array) $incident->data_categories;
        $categories = array_values(array_intersect(BreachIncident::CATEGORIES, $categories === [] ? $allowed : $categories));

        if ($allowed !== [] && array_diff($categories, $allowed) !== []) {
            throw new BreachException('VALIDATION_FAILED', __('breaches.msg.categories_subset'), 'data_categories');
        }

        return DB::transaction(function () use ($incident, $rows, $categories, $source, $actor, $meta) {
            $row = BreachIncident::query()->lockForUpdate()->findOrFail($incident->getKey());
            self::guardNotClosed($row);
            $before = BreachIncidentSubject::query()->where('incident_id', $row->getKey())->count();
            $status = $row->notify_needed === 'no' ? 'not_required' : 'pending';
            $now = now();

            foreach (array_chunk($rows, 1000) as $chunk) {
                $values = [];

                foreach ($chunk as [$type, $id, $businessId]) {
                    $values[$type.':'.$id] = [
                        'incident_id' => $row->getKey(),
                        'subject_type' => $type,
                        'subject_id' => $id,
                        'business_id' => $type === 'party' ? $businessId : null,
                        'data_categories' => json_encode($categories),
                        'notice_status' => $status,
                        'source' => $source,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                $existing = BreachIncidentSubject::query()->where('incident_id', $row->getKey())
                    ->whereIn('subject_id', array_column($values, 'subject_id'))->get()
                    ->keyBy(fn ($s) => $s->subject_type.':'.$s->subject_id);

                foreach ($existing as $key => $subject) {
                    if (isset($values[$key])) {
                        $merged = array_values(array_unique([...(array) $subject->data_categories, ...$categories]));
                        $subject->forceFill(['data_categories' => $merged])->save();
                        unset($values[$key]);
                    }
                }

                if ($values !== []) {
                    BreachIncidentSubject::query()->insertOrIgnore(array_values($values));
                }
            }

            $added = BreachIncidentSubject::query()->where('incident_id', $row->getKey())->count() - $before;

            if ($row->log_hold_from !== null) {
                self::holdSubjects($row);
            }
            $added > 0 && $status === 'pending' && self::stopNotice($row, $actor);

            $counts = BreachIncidentSubject::query()->where('incident_id', $row->getKey())
                ->selectRaw('subject_type, count(*) as n')->groupBy('subject_type')->pluck('n', 'subject_type')->map(fn ($n) => (int) $n)->all();

            self::event($row, 'subjects_added', $actor, null, $meta + ['source' => $source, 'found' => count($rows), 'added' => $added, 'totals' => $counts]);
            Audit::record('admin.breach.subjects_added', $row,
                summary: __('breaches.audit.subjects_added', ['ref' => $row->ref, 'n' => $added], 'bn'),
                meta: ['ref' => $row->ref, 'source' => $source, 'added' => $added, 'totals' => $counts], business: false, actor: $actor);

            return $added;
        });
    }

    // ── emergency actions ───────────────────────────────────────────────

    /**
     * An emergency action of BR-M26.08-04 (FR-M26.08-05). The controller has
     * checked admin.breach.update and the action's own key; this checks the
     * step-up code. Returns the result count.
     *
     * @throws BreachException
     */
    public static function action(BreachIncident $incident, string $action, array $params, string $note, ?string $stepUpCode, User $actor): int
    {
        if (! in_array($action, self::ACTIONS, true)) {
            throw new BreachException('VALIDATION_FAILED', __('breaches.msg.action_unknown'), 'action');
        }

        self::guardNotClosed($incident);
        self::stepUp($actor, $stepUpCode);

        $ref = $incident->ref;
        $result = match ($action) {
            'sign_out_users' => self::revokeSessions($incident, self::listedUserIds($incident), $actor),
            'sign_out_all' => self::revokeSessions($incident, null, $actor),
            'expire_exports' => DataExports::expireAll(($params['scope'] ?? 'all') === 'listed' ? self::listedUserIds($incident) : null, 'breach_response', $actor, $ref),
            'suspend_business' => self::suspendBusiness((string) ($params['business_id'] ?? ''), $ref, $note, $actor),
            'module_off' => self::moduleOff((string) ($params['module'] ?? ''), $ref, $actor),
            'manual' => in_array($params['what'] ?? null, self::MANUAL, true) ? 1 : throw new BreachException('VALIDATION_FAILED', __('breaches.msg.action_unknown'), 'what'),
        };

        DB::transaction(function () use ($incident, $action, $params, $note, $actor, $result) {
            $row = BreachIncident::query()->lockForUpdate()->findOrFail($incident->getKey());

            if ($row->containment_started_at === null) {
                $row->forceFill(['containment_started_at' => now()])->saveQuietly();
            }

            $safe = array_intersect_key($params, array_flip(['scope', 'module', 'what']));
            self::event($row, 'action', $actor, $note, ['action' => $action, 'result' => $result] + $safe);
            Audit::record('admin.breach.action_taken', $row,
                summary: __('breaches.audit.action', ['ref' => $row->ref, 'action' => __('breaches.actions.'.$action, [], 'bn'), 'n' => $result], 'bn'),
                meta: ['ref' => $row->ref, 'action' => $action, 'result' => $result] + $safe, business: false, actor: $actor);
        });

        return $result;
    }

    /** User subjects plus the owners of business subjects. @return list<string> */
    public static function listedUserIds(BreachIncident $incident): array
    {
        $users = BreachIncidentSubject::query()->where('incident_id', $incident->getKey())->where('subject_type', 'user')->pluck('subject_id')->map(fn ($id) => (string) $id)->all();
        $owners = DB::table('businesses')->whereIn('id', BreachIncidentSubject::query()->where('incident_id', $incident->getKey())->where('subject_type', 'business')->select('subject_id'))
            ->pluck('owner_id')->map(fn ($id) => (string) $id)->all();

        return array_values(array_unique([...$users, ...$owners]));
    }

    /**
     * "Revoke sessions" (FR-M26.08-06): tokens expire (TOKEN_EXPIRED), devices
     * are never revoked, so phones keep their unsent entries. Browser
     * sessions end, API tokens are deleted and the remember-me token
     * changes. One audit entry per user with the reference. $userIds null =
     * every user. Returns how many users.
     */
    public static function revokeSessions(BreachIncident $incident, ?array $userIds, User $actor): int
    {
        $count = 0;
        $sessions = config('session.table', 'sessions');
        $dbSessions = config('session.driver') === 'database' && Schema::hasTable($sessions);
        $tokens = Schema::hasTable('personal_access_tokens');

        User::query()->when($userIds !== null, fn ($q) => $q->whereIn('id', $userIds === [] ? ['00000000-0000-0000-0000-000000000000'] : $userIds))
            ->where('status', '!=', 'deleted')
            ->orderBy('id')
            ->chunkById(500, function ($users) use (&$count, $incident, $actor, $sessions, $dbSessions, $tokens) {
                foreach ($users as $user) {
                    DB::transaction(function () use ($user, $incident, $actor, $sessions, $dbSessions, $tokens) {
                        if ($dbSessions) {
                            DB::table($sessions)->where('user_id', $user->getKey())->delete();
                        }

                        if ($tokens) {
                            DB::table('personal_access_tokens')->where('tokenable_type', $user->getMorphClass())->where('tokenable_id', $user->getKey())->delete();
                        }

                        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

                        Audit::record('core.account.token.expired_by_admin', $user,
                            summary: __('breaches.audit.token_expired', ['ref' => $incident->ref], 'bn'),
                            meta: ['ref' => $incident->ref, 'reason' => 'breach_response'],
                            business: false, actor: $actor, actorType: 'admin');
                    });
                    $count++;
                }
            });

        return $count;
    }

    private static function suspendBusiness(string $businessId, string $ref, string $note, User $actor): int
    {
        return DB::transaction(function () use ($businessId, $ref, $note, $actor) {
            $row = Str::isUuid($businessId) ? Business::query()->whereKey($businessId)->lockForUpdate()->first() : null;

            if ($row === null) {
                throw new BreachException('VALIDATION_FAILED', __('breaches.msg.business_missing'), 'business_id');
            }

            if ($row->status !== 'active') {
                return 0;
            }

            $reason = Str::limit($ref.': '.$note, 250);
            $row->forceFill(['status' => 'suspended', 'suspended_at' => now(), 'suspended_reason' => $reason])->save();

            Audit::record('admin.business.suspended', $row,
                summary: __('breaches.audit.suspended', ['ref' => $ref], 'bn'),
                changes: ['status' => ['active', 'suspended']],
                meta: ['reason' => $reason, 'ref' => $ref], business: $row, actor: $actor);

            return 1;
        });
    }

    /** Switch a module off for every business and shut its rollout. Returns businesses changed. */
    private static function moduleOff(string $module, string $ref, User $actor): int
    {
        $row = $module === '' ? null : ModuleCatalog::find($module);

        if ($row === null || $row->always_on) {
            throw new BreachException('VALIDATION_FAILED', __('breaches.msg.module_missing'), 'module');
        }

        // The rollout is shut with it: since batch 49 an owner could otherwise switch it on again at /panel/modules.
        $changed = Rollouts::stop($row, __('breaches.audit.module_off', ['ref' => $ref, 'module' => $module], 'bn'), $actor);

        Audit::record('admin.module.disabled_for_all', null,
            summary: __('breaches.audit.module_off', ['ref' => $ref, 'module' => $module], 'bn'),
            meta: ['ref' => $ref, 'module' => $module, 'businesses' => $changed], business: false, actor: $actor);

        return $changed;
    }

    /** open → contained: severity set and at least one action recorded. */
    public static function markContained(BreachIncident $incident, string $note, int $version, User $actor): BreachIncident
    {
        return self::change($incident, $version, function (BreachIncident $row) use ($note, $actor) {
            if ($row->status !== 'open') {
                throw new BreachException('INVALID_TRANSITION', __('breaches.msg.invalid_transition'));
            }

            if ($row->severity === null || ! $row->events()->where('kind', 'action')->exists()) {
                throw new BreachException('INVALID_TRANSITION', __('breaches.msg.contain_needs'));
            }

            $row->forceFill(['status' => 'contained', 'contained_at' => now()])->save();
            self::event($row, 'contained', $actor, $note);
            Audit::record('admin.breach.updated', $row, summary: __('breaches.audit.contained', ['ref' => $row->ref], 'bn'),
                changes: ['status' => ['open', 'contained']], meta: ['ref' => $row->ref], business: false, actor: $actor);
        });
    }

    // ── decision ────────────────────────────────────────────────────────

    /**
     * Record the decision with the lawyer (workflow step 6). $data:
     * report_needed, notify_needed, decision_reason, lawyer_reviewed_at,
     * lawyer_reference. A "no" needs the lawyer review (FR-M26.08-08).
     *
     * @throws BreachException
     */
    public static function decide(BreachIncident $incident, array $data, int $version, User $actor): BreachIncident
    {
        return self::change($incident, $version, function (BreachIncident $row) use ($data, $actor) {
            self::guardNotClosed($row);
            $before = ['report_needed' => $row->report_needed, 'notify_needed' => $row->notify_needed];

            $row->report_needed = $data['report_needed'] === 'no' ? 'no' : 'yes';
            $row->notify_needed = $data['notify_needed'] === 'no' ? 'no' : 'yes';
            $row->decision_reason = $data['decision_reason'] ?? $row->decision_reason;

            if (! empty($data['lawyer_reviewed_at'])) {
                $at = CarbonImmutable::parse($data['lawyer_reviewed_at']);

                if ($at->lt($row->detected_at) || $at->gt(now())) {
                    throw new BreachException('VALIDATION_FAILED', __('breaches.msg.lawyer_time'), 'lawyer_reviewed_at');
                }

                $row->lawyer_reviewed_at = $at;
                $row->lawyer_reference = (string) $data['lawyer_reference'];
            }

            $no = $row->report_needed === 'no' || $row->notify_needed === 'no';

            if ($no && ! $row->lawyerReviewed()) {
                throw new BreachException('VALIDATION_FAILED', __('breaches.msg.lawyer_review_required'), 'lawyer_reviewed_at');
            }

            if ($no && mb_strlen(trim((string) $row->decision_reason)) < 20) {
                throw new BreachException('VALIDATION_FAILED', __('validation.min.string', ['attribute' => __('breaches.fields.decision_reason'), 'min' => 20]), 'decision_reason');
            }

            $row->decided_at = now();
            $row->save();

            if ($row->notify_needed === 'no') {
                BreachIncidentSubject::query()->where('incident_id', $row->getKey())->where('notice_status', 'pending')
                    ->update(['notice_status' => 'not_required', 'updated_at' => now()]);
            } elseif ($before['notify_needed'] === 'no') {
                BreachIncidentSubject::query()->where('incident_id', $row->getKey())->where('notice_status', 'not_required')->where('subject_type', '!=', 'party')
                    ->update(['notice_status' => 'pending', 'updated_at' => now()]);
                self::stopNotice($row, $actor);
            }

            $changes = array_filter(['report_needed' => [$before['report_needed'], $row->report_needed], 'notify_needed' => [$before['notify_needed'], $row->notify_needed]], fn ($c) => $c[0] !== $c[1]);
            self::event($row, 'decision', $actor, $row->decision_reason, ['report_needed' => $row->report_needed, 'notify_needed' => $row->notify_needed, 'lawyer' => $row->lawyerReviewed()]);
            Audit::record('admin.breach.decision_recorded', $row,
                summary: __('breaches.audit.decision', ['ref' => $row->ref], 'bn'),
                changes: $changes, meta: ['ref' => $row->ref, 'lawyer_reference' => $row->lawyer_reference], business: false, actor: $actor);
        });
    }

    // ── report ──────────────────────────────────────────────────────────

    /** contained → reported: submission time and the lawyer review (§6). @throws BreachException */
    public static function recordReport(BreachIncident $incident, string $at, ?string $authorityRef, int $version, User $actor): BreachIncident
    {
        return self::change($incident, $version, function (BreachIncident $row) use ($at, $authorityRef, $actor) {
            if ($row->status !== 'contained') {
                throw new BreachException('INVALID_TRANSITION', __('breaches.msg.invalid_transition'));
            }

            if (! $row->lawyerReviewed()) {
                throw new BreachException('VALIDATION_FAILED', __('breaches.msg.lawyer_review_required'), 'reported_to_authority_at');
            }

            $time = CarbonImmutable::parse($at);

            if ($time->lt($row->detected_at) || $time->gt(now())) {
                throw new BreachException('VALIDATION_FAILED', __('breaches.msg.report_time'), 'reported_to_authority_at');
            }

            $row->forceFill(['status' => 'reported', 'reported_to_authority_at' => $time, 'authority_ref' => $authorityRef ?: null])->save();
            self::event($row, 'reported', $actor, null, ['authority_ref' => $row->authority_ref]);
            Audit::record('admin.breach.reported', $row, summary: __('breaches.audit.reported', ['ref' => $row->ref], 'bn'),
                changes: ['status' => ['contained', 'reported']], meta: ['ref' => $row->ref, 'authority_ref' => $row->authority_ref], business: false, actor: $actor);
        });
    }

    // ── close and reopen ────────────────────────────────────────────────

    /**
     * Close (workflow step 10, §6). $data: root_cause, actions_taken,
     * lessons, outcome, reason (for not_a_breach).
     *
     * @throws BreachException
     */
    public static function close(BreachIncident $incident, array $data, int $version, User $actor): BreachIncident
    {
        return self::change($incident, $version, function (BreachIncident $row) use ($data, $actor) {
            $outcome = $data['outcome'] ?? null;

            foreach (['root_cause' => 20, 'actions_taken' => 20, 'lessons' => 20] as $field => $min) {
                if (mb_strlen(trim((string) ($data[$field] ?? ''))) < $min) {
                    throw new BreachException('VALIDATION_FAILED', __('breaches.msg.close_incomplete'), $field);
                }
            }

            if (! in_array($outcome, BreachIncident::OUTCOMES, true)) {
                throw new BreachException('VALIDATION_FAILED', __('breaches.msg.close_incomplete'), 'outcome');
            }

            $allowed = match ($row->status) {
                'open' => ['not_a_breach'],
                'contained' => ['not_a_breach', 'no_report_needed'],
                'reported' => ['breach'],
                default => [],
            };

            if (! in_array($outcome, $allowed, true)) {
                throw new BreachException('INVALID_TRANSITION', __('breaches.msg.outcome_not_allowed'), 'outcome');
            }

            if ($outcome === 'not_a_breach' && mb_strlen(trim((string) ($data['reason'] ?? ''))) < 20) {
                throw new BreachException('VALIDATION_FAILED', __('breaches.msg.reason_needed'), 'reason');
            }

            if ($outcome === 'no_report_needed' && ! $row->lawyerReviewed()) {
                throw new BreachException('VALIDATION_FAILED', __('breaches.msg.lawyer_review_required'), 'outcome');
            }

            if ($outcome !== 'not_a_breach' && $row->notify_needed === 'yes' && ($pending = self::pendingCount($row)) > 0) {
                throw new BreachException('VALIDATION_FAILED', __('breaches.msg.notices_pending', ['n' => $pending]), 'outcome');
            }

            $from = $row->status;
            $now = now();
            $row->forceFill([
                'root_cause' => trim((string) $data['root_cause']),
                'actions_taken' => trim((string) $data['actions_taken']),
                'lessons' => trim((string) $data['lessons']),
                'outcome' => $outcome,
                'status' => 'closed',
                'closed_at' => $now,
                'closed_by' => $actor->getKey(),
                'log_hold_until' => $now->copy()->addDays((int) BreachSettings::get('log_hold_after_close_days')),
                'keep_until' => $now->copy()->addYears((int) BreachSettings::get('keep_years'))->toDateString(),
            ])->save();

            self::event($row, 'closed', $actor, $data['reason'] ?? null, ['outcome' => $outcome]);
            Audit::record('admin.breach.closed', $row, summary: __('breaches.audit.closed', ['ref' => $row->ref], 'bn'),
                changes: ['status' => [$from, 'closed']], meta: ['ref' => $row->ref, 'outcome' => $outcome], business: false, actor: $actor);
        });
    }

    /** closed → open, Super admin with step-up and a reason (FR-M26.08-15). @throws BreachException */
    public static function reopen(BreachIncident $incident, string $reason, ?string $stepUpCode, int $version, User $actor): BreachIncident
    {
        self::stepUp($actor, $stepUpCode);

        $row = self::change($incident, $version, function (BreachIncident $row) use ($reason, $actor) {
            if ($row->status !== 'closed') {
                throw new BreachException('INVALID_TRANSITION', __('breaches.msg.invalid_transition'));
            }

            $row->forceFill([
                'status' => 'open',
                'closed_at' => null,
                'closed_by' => null,
                'outcome' => null,
                'log_hold_until' => null,
                'keep_until' => null,
            ])->save();
            self::stopNotice($row, $actor);

            self::event($row, 'reopened', $actor, $reason);
            Audit::record('admin.breach.reopened', $row, summary: __('breaches.audit.reopened', ['ref' => $row->ref], 'bn'),
                changes: ['status' => ['closed', 'open']], meta: ['ref' => $row->ref], business: false, actor: $actor);
        });

        BreachMessenger::adminsInApp(__('breaches.msg.reopened', ['ref' => $row->ref, 'reason' => Str::limit($reason, 120)], 'bn'), incident: $row);

        return $row;
    }

    /** Release the legal holds of a closed incident (M26.06 stand-in), with a reason. */
    public static function releaseHolds(BreachIncident $incident, string $reason, User $actor): int
    {
        if (! $incident->isClosed()) {
            throw new BreachException('INVALID_TRANSITION', __('breaches.msg.invalid_transition'));
        }

        return DB::transaction(function () use ($incident, $reason, $actor) {
            $n = BreachIncidentSubject::query()->where('incident_id', $incident->getKey())->where('legal_hold', true)->whereNull('released_at')
                ->update(['released_at' => now(), 'updated_at' => now()]);
            self::event($incident, 'hold_released', $actor, $reason, ['legal_holds' => $n]);
            Audit::record('admin.breach.updated', $incident, summary: __('breaches.audit.holds_released', ['ref' => $incident->ref, 'n' => $n], 'bn'),
                meta: ['ref' => $incident->ref, 'released' => $n], business: false, actor: $actor);

            return $n;
        });
    }

    // ── deadline clock ──────────────────────────────────────────────────

    /**
     * FR-M26.08-14 reminders at 50, 75 and 90 % (every 15 minutes from
     * routes/console.php). Returns reminders sent.
     */
    public static function reminders(?CarbonInterface $now = null): int
    {
        $now ??= now();
        $sent = 0;
        $percents = array_map('intval', (array) BreachSettings::get('reminder_percents'));

        foreach (BreachIncident::query()->whereNotNull('report_due_at')->whereNull('reported_to_authority_at')
            ->where('report_needed', 'yes')->where('status', '!=', 'closed')->get() as $incident) {
            $total = $incident->report_due_at->getTimestamp() - $incident->detected_at->getTimestamp();
            $done = array_map('intval', (array) $incident->reminders_sent);
            $due = array_values(array_filter($percents, fn ($p) => ! in_array($p, $done, true)
                && $now->getTimestamp() >= $incident->detected_at->getTimestamp() + intdiv($total * $p, 100)));

            if ($due === []) {
                continue;
            }

            $hours = max(0, (int) floor(($incident->report_due_at->getTimestamp() - $now->getTimestamp()) / 3600));
            $text = __('breaches.msg.deadline_reminder', ['ref' => $incident->ref, 'hours' => \App\Support\Display::number((string) $hours)], 'bn');
            $people = collect([...BreachMessenger::adminsHolding('update'), ...BreachMessenger::adminsHolding('approve')])->unique(fn ($u) => (string) $u->getKey());

            foreach ($people as $admin) {
                BreachMessenger::admin($admin, $text, $incident);
            }

            // System bookkeeping: no version change, so an admin's open form stays valid.
            BreachIncident::query()->whereKey($incident->getKey())->update(['reminders_sent' => json_encode(array_values(array_unique([...$done, ...$due])))]);
            self::event($incident, 'reminder', null, null, ['percents' => $due, 'hours_left' => $hours]);
            $sent++;
        }

        return $sent;
    }

    // ── holds for the retention job (M26.06, FR-M26.08-07) ───────────────

    /**
     * Log-hold windows of incidents open, or closed less than 30 days ago.
     *
     * @return list<array{ref: string, from: CarbonInterface, until: ?CarbonInterface}>
     */
    public static function logHoldWindows(?CarbonInterface $now = null): array
    {
        $now ??= now();

        return BreachIncident::query()->whereNotNull('log_hold_from')
            ->where(fn ($q) => $q->whereNull('log_hold_until')->orWhere('log_hold_until', '>', $now))
            ->orderBy('log_hold_from')->get()
            ->map(fn (BreachIncident $i) => ['ref' => $i->ref, 'from' => $i->log_hold_from, 'until' => $i->log_hold_until])->all();
    }

    /** True when an audit partition, log file or alert row of this time must be kept. */
    public static function isLogHeld(CarbonInterface $time, ?CarbonInterface $now = null): bool
    {
        foreach (self::logHoldWindows($now) as $w) {
            if ($time->gte($w['from']) && ($w['until'] === null || $time->lte($w['until']))) {
                return true;
            }
        }

        return false;
    }

    /** IDs under a legal hold (subject_type user or business). @return list<string> */
    public static function heldSubjects(string $type): array
    {
        return BreachIncidentSubject::query()->where('subject_type', $type)->where('legal_hold', true)->whereNull('released_at')
            ->distinct()->pluck('subject_id')->map(fn ($id) => (string) $id)->all();
    }

    // ── helpers ─────────────────────────────────────────────────────────

    public static function pendingCount(BreachIncident $incident): int
    {
        return BreachIncidentSubject::query()->where('incident_id', $incident->getKey())
            ->where(fn ($q) => $q->where('notice_status', 'pending')->orWhere('sms_status', 'waiting')->orWhere('guardian_sms', 'waiting'))->count();
    }

    /** @throws BreachException */
    public static function stepUp(User $actor, ?string $code): void
    {
        if (! StepUp::verify($actor, $code)) {
            throw new BreachException('VALIDATION_FAILED', __('breaches.msg.step_up_failed'), 'step_up_code');
        }
    }

    /** Append one event row (FR-M26.08-03). */
    public static function event(BreachIncident $incident, string $kind, ?User $actor, ?string $body = null, array $meta = []): BreachIncidentEvent
    {
        return BreachIncidentEvent::query()->create([
            'incident_id' => $incident->getKey(),
            'kind' => $kind,
            'actor_user_id' => $actor?->getKey(),
            'body' => $body,
            'meta' => $meta,
        ]);
    }

    /**
     * The approval was for the people who stood in the list then. Whoever comes in later (new subjects, another
     * decision, an incident opened again) waits until somebody who may approve goes on with the sending.
     */
    private static function stopNotice(BreachIncident $row, User $actor): void
    {
        if ($row->notice_approved_at !== null && $row->notice_paused_at === null) {
            $row->forceFill(['notice_paused_at' => now()])->save();
            self::event($row, 'notice_paused', $actor, null, ['pending' => self::pendingCount($row)]);
        }
    }

    /** @throws BreachException */
    private static function guardNotClosed(BreachIncident $row): void
    {
        if ($row->isClosed()) {
            throw new BreachException('INVALID_TRANSITION', __('breaches.msg.closed_read_only'));
        }
    }

    /**
     * Lock, check the version, run $change, bump the version.
     *
     * @param  callable(BreachIncident): void  $change
     *
     * @throws BreachException
     */
    private static function change(BreachIncident $incident, int $version, callable $change): BreachIncident
    {
        return DB::transaction(function () use ($incident, $version, $change) {
            /** @var BreachIncident $row */
            $row = BreachIncident::query()->lockForUpdate()->findOrFail($incident->getKey());

            if ($row->version !== $version) {
                throw new BreachException('VERSION_CONFLICT', __('breaches.msg.version_conflict'));
            }

            $change($row);
            BreachIncident::query()->whereKey($row->getKey())->update(['version' => $row->version + 1]);
            $row->version++;
            $row->syncOriginalAttribute('version');

            return $row;
        });
    }
}
