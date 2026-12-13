<?php

namespace App\Modules\Help\Support;

use App\Models\User;
use App\Modules\Help\Models\AppHelpArticle;
use App\Modules\Help\Models\Feedback;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * M01.07 Every change to feedback goes through here (added by hand):
 *
 *   send()     a problem, idea or question (FR-M01.07-08..11): idempotent by
 *              id (FR-ID-03), daily limit (BR-M01.07-04), business dropped
 *              when the person is no longer a member, diagnostics limited to
 *              the keys of BR-M01.07-05, audit core.account.feedback.sent;
 *   vote()     "এই লেখা কি কাজে লেগেছে?" — one row per person and article,
 *              a later vote replaces the earlier one (FR-M01.07-12);
 *   markSeen() new → seen when a holder of the update key opens it (FR-13);
 *   reply()    saves the reply, answered (or closed), replied_by/at (FR-14);
 *   change()   status, internal note, assignment, with the version check
 *              of FR-ID-05 (FR-15) and the transitions of item 6;
 *   anonymize() what account deletion does (FR-17, BR-M01.07-08), for the
 *              M01.05 deletion job to call.
 *
 * NTF-28 (in-app and push to the sender) is not sent: there is no
 * notification module yet. The reply shows in "আমার মতামত"; the event is
 * in the audit log (admin.feedback.replied) and the application log.
 */
final class Feedbacks
{
    /**
     * @param  array<string, mixed>  $data  validated: id?, category, message, rating?, callback_requested?,
     *                                      include_diagnostics?, diagnostics?, screen_key?, module_key?, business_id?, device_time?, app_build?
     * @return array{0: Feedback, 1: bool} the row and whether it was a replay of an earlier send
     */
    public static function send(User $user, array $data): array
    {
        if (($replay = self::replay($user, $data)) !== null) {
            return [$replay, true];
        }

        if (self::sentToday($user) >= (int) HelpSettings::get('feedback.max_per_user_day')) {
            throw new FeedbackError('RATE_LIMITED', __('feedback.daily_limit'));
        }

        $diagnostics = ($data['include_diagnostics'] ?? true) ? self::cleanDiagnostics((array) ($data['diagnostics'] ?? [])) : [];

        return DB::transaction(function () use ($user, $data, $diagnostics) {
            $feedback = new Feedback([
                'category' => $data['category'],
                'message' => $data['message'],
                'rating' => $data['rating'] ?? null,
                'callback_requested' => (bool) ($data['callback_requested'] ?? false),
                'screen_key' => $data['screen_key'] ?? null,
                'module_key' => $data['module_key'] ?? null,
                'business_id' => self::memberBusiness($user, $data['business_id'] ?? null),
                'device_time' => $data['device_time'] ?? now(),
                'app_build' => $data['app_build'] ?? null,
                'diagnostics' => (object) $diagnostics,
            ]);

            if (! empty($data['id'])) {
                $feedback->id = (string) $data['id'];
            }

            $feedback->forceFill(['user_id' => $user->getKey(), 'status' => Feedback::NEW, 'created_by' => $user->getKey()])->save();

            Audit::record('core.account.feedback.sent', $feedback,
                summary: __('feedback.audit_sent', ['category' => __('feedback.options.category.'.$feedback->category, [], 'bn'), 'screen' => $feedback->screen_key ?? '—'], 'bn'),
                meta: ['category' => $feedback->category, 'screen_key' => $feedback->screen_key, 'app_build' => $feedback->app_build],
                business: $feedback->business_id ?? false,
                actor: $user);

            return [$feedback, false];
        });
    }

    /**
     * @param  array{id?: string, help_article_id: string, helpful: bool, device_time?: mixed}  $data
     * @return array{0: Feedback, 1: bool} the vote row and whether it was made now (false: an earlier vote replaced)
     */
    public static function vote(User $user, array $data): array
    {
        $article = AppHelpArticle::query()->published()->find($data['help_article_id'] ?? null);

        if ($article === null) {
            throw new FeedbackError('VALIDATION_FAILED', __('feedback.vote_no_article'), ['help_article_id' => __('feedback.vote_no_article')]);
        }

        return DB::transaction(function () use ($user, $data, $article) {
            $vote = Feedback::query()->votes()->where('user_id', $user->getKey())->where('help_article_id', $article->getKey())->lockForUpdate()->first();
            $created = $vote === null;

            if ($created) {
                $vote = new Feedback(['category' => Feedback::VOTE, 'help_article_id' => $article->getKey(), 'screen_key' => $article->screen_key, 'module_key' => $article->module_key]);

                if (! empty($data['id']) && ! Feedback::query()->whereKey($data['id'])->exists()) {
                    $vote->id = (string) $data['id'];
                }

                $vote->forceFill(['user_id' => $user->getKey(), 'created_by' => $user->getKey()]);
            }

            $vote->helpful = (bool) $data['helpful'];
            $vote->device_time = $data['device_time'] ?? now();
            $vote->save();

            // Votes are counted, not audited (SRS §11).
            return [$vote, $created];
        });
    }

    /** FR-M01.07-13: opening a new row as a holder of the update key sets seen. */
    public static function markSeen(Feedback $feedback, User $admin): bool
    {
        if ($feedback->status !== Feedback::NEW) {
            return false;
        }

        return DB::transaction(function () use ($feedback, $admin) {
            $updated = Feedback::query()->whereKey($feedback->getKey())->where('status', Feedback::NEW)
                ->update(['status' => Feedback::SEEN, 'version' => DB::raw('version + 1'), 'updated_by' => $admin->getKey(), 'updated_at' => now()]);

            if ($updated === 0) {
                return false;
            }

            $feedback->refresh();
            Audit::record('admin.feedback.seen', $feedback, business: false, actor: $admin, actorType: 'admin');

            return true;
        });
    }

    /** FR-M01.07-14: reply, then answered (or closed in the same save). */
    public static function reply(Feedback $feedback, User $admin, string $text, int $version, bool $close = false): Feedback
    {
        return DB::transaction(function () use ($feedback, $admin, $text, $version, $close) {
            $row = self::locked($feedback, $version);

            if (! $row->canReply()) {
                throw new FeedbackError('INVALID_TRANSITION', __('feedback.invalid_transition'));
            }

            $old = $row->status;
            $row->forceFill([
                'reply_text' => $text,
                'replied_by' => $admin->getKey(),
                'replied_at' => now(),
                'status' => $close ? Feedback::CLOSED : Feedback::ANSWERED,
                'version' => $row->version + 1,
                'updated_by' => $admin->getKey(),
            ])->save();

            Audit::record('admin.feedback.replied', $row, changes: ['status' => [$old, $row->status]], business: false, actor: $admin, actorType: 'admin');

            // Stand-in for NTF-28 (feedback.replied): no notification module yet.
            Log::info('NTF-28 feedback.replied (not sent: no notification module)', ['feedback_id' => $row->getKey(), 'user_id' => $row->user_id]);

            return $row;
        });
    }

    /**
     * Status, internal note and assignment (PATCH /admin/feedback/{id}).
     *
     * @param  array{status?: string|null, internal_note?: string|null, assigned_to?: string|null}  $data
     */
    public static function change(Feedback $feedback, User $admin, array $data, int $version): Feedback
    {
        return DB::transaction(function () use ($feedback, $admin, $data, $version) {
            $row = self::locked($feedback, $version);
            $oldStatus = $row->status;
            $oldAssignee = $row->assigned_to;
            $status = $data['status'] ?? $oldStatus;

            if ($status !== $oldStatus) {
                if (! $row->canMoveTo($status)) {
                    throw new FeedbackError('INVALID_TRANSITION', __('feedback.invalid_transition'));
                }

                // Reopening needs an internal note (item 6: closed → seen).
                if ($oldStatus === Feedback::CLOSED && trim((string) ($data['internal_note'] ?? '')) === '') {
                    throw new FeedbackError('VALIDATION_FAILED', __('feedback.reopen_needs_note'), ['internal_note' => __('feedback.reopen_needs_note')]);
                }
            }

            if (array_key_exists('internal_note', $data)) {
                $row->internal_note = $data['internal_note'] !== '' ? $data['internal_note'] : null;
            }

            if (array_key_exists('assigned_to', $data)) {
                $row->assigned_to = $data['assigned_to'] ?: null;
            }

            $row->status = $status;

            if (! $row->isDirty()) {
                return $row;
            }

            $row->forceFill(['version' => $row->version + 1, 'updated_by' => $admin->getKey()])->save();

            if ($status !== $oldStatus) {
                Audit::record('admin.feedback.status_changed', $row, changes: ['status' => [$oldStatus, $status]], business: false, actor: $admin, actorType: 'admin');
            }

            if ($row->assigned_to !== $oldAssignee) {
                Audit::record('admin.feedback.assigned', $row, changes: ['assigned_to' => [$oldAssignee, $row->assigned_to]], business: false, actor: $admin, actorType: 'admin');
            }

            return $row;
        });
    }

    /** Messages (not votes) this person sent today, Asia/Dhaka day (FR-M01.07-09). */
    public static function sentToday(User $user): int
    {
        $tz = (string) HelpSettings::get('feedback.day_timezone');
        $start = CarbonImmutable::now($tz)->startOfDay()->setTimezone(config('app.timezone', 'UTC'));

        return Feedback::query()->messages()->where('user_id', $user->getKey())->where('created_at', '>=', $start)->count();
    }

    /**
     * Only the keys of BR-M01.07-05, plain values only (FR-M01.07-10):
     * no amounts, names, notes or entry contents can ride along.
     *
     * @param  array<string, mixed>  $diagnostics
     * @return array<string, mixed>
     */
    public static function cleanDiagnostics(array $diagnostics): array
    {
        $allowed = (array) HelpSettings::get('feedback.diagnostics_keys');
        $clean = [];

        foreach ($diagnostics as $key => $value) {
            if (! in_array($key, $allowed, true)) {
                continue;
            }

            if ($key === 'last_error_traces') {
                $traces = array_values(array_filter((array) $value, fn ($t) => is_string($t) && preg_match('/^[A-Za-z0-9\-_]{4,64}$/', $t)));
                $clean[$key] = array_slice($traces, 0, (int) HelpSettings::get('feedback.max_error_traces'));
            } elseif (is_int($value) || is_float($value) || is_bool($value)) {
                $clean[$key] = $value;
            } elseif (is_string($value)) {
                $clean[$key] = mb_substr($value, 0, 60);
            }
        }

        return $clean;
    }

    /** Unknown diagnostics keys, for VALIDATION_FAILED on the API. @return list<string> */
    public static function unknownDiagnostics(array $diagnostics): array
    {
        return array_values(array_diff(array_map('strval', array_keys($diagnostics)), (array) HelpSettings::get('feedback.diagnostics_keys')));
    }

    /** A full Bangladeshi mobile number in a text (BR-TXT-04 pattern), Bangla digits and spaces included. */
    public static function hasFullMobile(?string $text): bool
    {
        $text = strtr((string) $text, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
        $text = preg_replace('/(?<=\d)[\s\-.]+(?=\d)/u', '', $text) ?? $text;

        return preg_match('/(?<!\d)(?:\+?88)?01[3-9]\d{8}(?!\d)/', $text) === 1;
    }

    /**
     * FR-M01.07-17 / BR-M01.07-08: clear the texts and diagnostics of the
     * person's feedback, delete their votes, keep the counts with user_id
     * NULL. For the account deletion job (M01.05). Returns rows touched.
     */
    public static function anonymize(User $user): int
    {
        return DB::transaction(function () use ($user) {
            $votes = Feedback::query()->votes()->where('user_id', $user->getKey())->delete();
            $rows = Feedback::query()->messages()->where('user_id', $user->getKey())->update([
                'message' => null,
                'reply_text' => null,
                'internal_note' => null,
                'diagnostics' => '{}',
                'user_id' => null,
                'created_by' => null,
                'updated_at' => now(),
            ]);

            return $votes + $rows;
        });
    }

    /** The stored row for a repeated id, or null for a new one; ID_CONFLICT when the id is taken by something else. */
    private static function replay(User $user, array $data): ?Feedback
    {
        if (empty($data['id'])) {
            return null;
        }

        $existing = Feedback::query()->find($data['id']);

        if ($existing === null) {
            return null;
        }

        $same = $existing->user_id === $user->getKey()
            && $existing->category === ($data['category'] ?? null)
            && (string) $existing->message === (string) ($data['message'] ?? '');

        if (! $same) {
            throw new FeedbackError('ID_CONFLICT', __('feedback.id_conflict'));
        }

        return $existing;
    }

    /** The business id if the person is still an active member there, else NULL (workflow step 4). */
    private static function memberBusiness(User $user, ?string $businessId): ?string
    {
        if ($businessId === null || $businessId === '') {
            return null;
        }

        return $user->activeMemberships()->where('business_id', $businessId)->exists() ? $businessId : null;
    }

    /** The row locked for the save, after the version check (FR-ID-05, MSG-M01.07-17). */
    private static function locked(Feedback $feedback, int $version): Feedback
    {
        /** @var Feedback $row */
        $row = Feedback::query()->with('editor')->whereKey($feedback->getKey())->lockForUpdate()->firstOrFail();

        if ($row->version !== $version) {
            throw new FeedbackError('VERSION_CONFLICT', __('feedback.changed_by_other', ['user' => $row->editor?->name ?? __('feedback.someone')]));
        }

        return $row;
    }
}
