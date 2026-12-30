<?php

namespace App\Modules\NumberChange\Support;

use App\Models\User;
use App\Modules\AccountSecurity\Models\UserDevice;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\AccountSecurity\Support\Devices;
use App\Modules\AccountSecurity\Support\Mobile;
use App\Modules\AccountSecurity\Support\Notice;
use App\Modules\NumberChange\Models\AccountSecurityRequest;
use App\Support\Audit\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M01.06 Mobile number change and recycled-SIM protection. Added by hand.
 *
 *  - Path A (old SIM in hand): changeNow() moves the number at once and
 *    signs out every other device (FR-M01.06-01).
 *  - Path B (old SIM lost): hold() makes a mobile_change request that
 *    applyDue() moves after hold_hours (72, BR-M01.06-02); any signed-in
 *    device can cancel() it (FR-M01.06-02).
 *  - Recovery (old SIM gone and password forgotten, or a dormant account):
 *    recover() makes a dormant_recovery request for admin review; once
 *    approved the claimant sets a new password with a code to the new
 *    number within recovery_valid_days (7, BR-M01.06-03): finishRecovery().
 *    An OTP alone never opens such an account (FR-M01.06-03).
 *  - Number release (the new holder of a recycled number): release() makes
 *    a number_release request only for a dormant account (FR-M01.06-05);
 *    approve() takes the number off the old account.
 * Every change is audited; notices go through AccountSecurity's Notice (NTF-03): SMS and in the app.
 */
class MobileChange
{
    public static function setting(string $key, mixed $default = null): mixed
    {
        return config('hisabdali.number_change.'.$key, $default);
    }

    public static function holdHours(): int
    {
        return (int) self::setting('hold_hours', 72);
    }

    /** BR-M01.06-01 [PROPOSED, OI-32]. */
    public static function dormantDays(): int
    {
        return (int) self::setting('dormant_days', 180);
    }

    /**
     * Dormant: marked so by the M01.02 job, or (until that job runs) no
     * sign-in for dormant_days. Stand-in for users.last_active_at, which
     * does not exist yet: last_login_at, else the sign-up date.
     */
    public static function isDormant(User $user): bool
    {
        if ($user->status === 'dormant') {
            return true;
        }

        if (! in_array($user->status, ['active', 'locked'], true)) {
            return false;
        }

        $last = $user->last_login_at ?? $user->created_at;

        return $last !== null && $last->lt(now()->subDays(self::dormantDays()));
    }

    /** True when another account (not deleted) already uses this number (MSG-M01.06-03). */
    public static function inUse(string $mobile, ?User $except = null): bool
    {
        return User::query()
            ->where('mobile', $mobile)
            ->when($except, fn ($q) => $q->whereKeyNot($except->getKey()))
            ->exists();
    }

    /** End of the cool-down after the last completed number change, if still running. */
    public static function cooldownUntil(User $user): ?Carbon
    {
        $days = (int) self::setting('cooldown_days', 7);

        if ($days <= 0) {
            return null;
        }

        $last = AccountSecurityRequest::query()
            ->where('user_id', $user->getKey())
            ->whereIn('request_type', ['mobile_change', 'dormant_recovery'])
            ->where('status', 'completed')
            ->max('completed_at');

        if ($last === null) {
            return null;
        }

        $until = Carbon::parse($last)->addDays($days);

        return $until->isFuture() ? $until : null;
    }

    /** The waiting path B change of this account, if any. */
    public static function openChange(User $user): ?AccountSecurityRequest
    {
        return AccountSecurityRequest::query()->pending()
            ->where('user_id', $user->getKey())
            ->where('request_type', 'mobile_change')
            ->first();
    }

    /**
     * Path A. Returns null when done, else the message to show.
     * Keeps $keep (this device) and $keepSessionId signed in.
     */
    public static function changeNow(User $user, string $newMobile, ?UserDevice $keep = null, ?string $keepSessionId = null): ?string
    {
        $old = null;

        $error = DB::transaction(function () use ($user, $newMobile, $keep, &$old) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->getKey());

            if (self::inUse($newMobile, $locked)) {
                return __('number_change.msg.in_use');
            }

            $old = $locked->mobile;
            self::cancelOpenFor($locked, 'replaced');

            $row = new AccountSecurityRequest;
            $row->setMobile($newMobile)->forceFill([
                'user_id' => $locked->getKey(),
                'request_type' => 'mobile_change',
                'status' => 'completed',
                'device_id' => $keep?->getKey(),
                'effective_at' => now(),
                'completed_at' => now(),
            ])->save();

            self::moveNumber($locked, $newMobile);

            Audit::record('core.account.mobile.changed', $locked,
                summary: __('number_change.audit.changed', ['old' => Mobile::last4($old), 'new' => Mobile::last4($newMobile)], 'bn'),
                changes: ['mobile_last4' => [Mobile::last4($old), Mobile::last4($newMobile)]],
                meta: ['path' => 'old_sim', 'request_id' => $row->getKey()],
                business: false,
                actor: $locked);

            return null;
        });

        if ($error !== null) {
            return $error;
        }

        $user->refresh();
        Devices::signOutOthers($user, $keep, 'number_change', $keepSessionId, audit: false);
        self::tellChanged($old, $newMobile);
        self::tellBusinesses($user);

        return null;
    }

    /** Path B: one waiting change per account; a second try returns the open one. */
    public static function hold(User $user, string $newMobile, ?UserDevice $device = null): AccountSecurityRequest|string
    {
        $result = DB::transaction(function () use ($user, $newMobile, $device) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->getKey());

            if ($open = self::openChange($locked)) {
                return $open;
            }

            if (self::inUse($newMobile, $locked)) {
                return __('number_change.msg.in_use');
            }

            if (AccountSecurityRequest::openForNumber($newMobile) !== null) {
                return __('number_change.msg.open_exists');
            }

            $row = new AccountSecurityRequest;
            $row->setMobile($newMobile)->forceFill([
                'user_id' => $locked->getKey(),
                'request_type' => 'mobile_change',
                'status' => 'pending',
                'device_id' => $device?->getKey(),
                'claimant_device_uuid' => $device?->device_uuid,
                'effective_at' => now()->addHours(self::holdHours()),
            ])->save();

            Audit::record('core.account.mobile.change_requested', $row,
                summary: __('number_change.audit.change_requested', ['new' => $row->new_mobile_last4, 'date' => AccountDeletion::date($row->effective_at)], 'bn'),
                meta: ['path' => 'old_sim_lost', 'effective_at' => $row->effective_at->toIso8601String()],
                business: false,
                actor: $locked);

            return $row;
        });

        if ($result instanceof AccountSecurityRequest && $result->wasRecentlyCreated) {
            $text = __('number_change.msg.change_pending', ['date' => AccountDeletion::date($result->effective_at)], 'bn');
            Notice::security($user->mobile, $text);
            Notice::inApp($user, $text);
        }

        return $result;
    }

    /** Cancel a waiting path B change from any signed-in device of the account. */
    public static function cancel(AccountSecurityRequest $request, User $user): bool
    {
        $done = DB::transaction(function () use ($request, $user) {
            $row = AccountSecurityRequest::query()->lockForUpdate()->find($request->getKey());

            if ($row === null || ! $row->isPending() || $row->request_type !== 'mobile_change' || $row->user_id !== $user->getKey()) {
                return false;
            }

            $row->forceFill(['status' => 'cancelled'])->save();

            Audit::record('core.account.mobile.change_cancelled', $row,
                summary: __('number_change.audit.change_cancelled', ['new' => $row->new_mobile_last4], 'bn'),
                changes: ['status' => ['pending', 'cancelled']],
                business: false,
                actor: $user);

            return true;
        });

        if ($done) {
            Notice::security($user->mobile, __('number_change.notice.cancelled_sms', [], 'bn'));
        }

        return $done;
    }

    /** Job (hourly): apply path B changes whose hold has passed (AC-M01.06-03). */
    public static function applyDue(?Carbon $now = null): int
    {
        $now ??= now();
        $count = 0;

        $ids = AccountSecurityRequest::query()->pending()
            ->where('request_type', 'mobile_change')
            ->where('effective_at', '<=', $now)
            ->orderBy('effective_at')
            ->pluck('id');

        foreach ($ids as $id) {
            $count += self::applyOne($id) ? 1 : 0;
        }

        return $count;
    }

    /** Job (daily): approved recoveries not used within 7 days expire (BR-M01.06-03). */
    public static function expireApprovals(?Carbon $now = null): int
    {
        $now ??= now();
        $count = 0;

        $rows = AccountSecurityRequest::query()
            ->where('status', 'approved')
            ->where('approval_expires_at', '<=', $now)
            ->get();

        foreach ($rows as $row) {
            $row->forceFill(['status' => 'expired'])->save();
            Audit::record('core.account.security_request.expired', $row,
                changes: ['status' => ['approved', 'expired']],
                business: false,
                actorType: 'system');
            $count++;
        }

        return $count;
    }

    private static function applyOne(string $id): bool
    {
        $old = null;
        $new = null;
        $user = null;
        $keep = null;

        $state = DB::transaction(function () use ($id, &$old, &$new, &$user, &$keep) {
            $row = AccountSecurityRequest::query()->lockForUpdate()->find($id);

            if ($row === null || ! $row->isPending() || $row->effective_at === null || $row->effective_at->isFuture()) {
                return 'skip';
            }

            $user = User::query()->lockForUpdate()->find($row->user_id);
            $new = $row->mobile();

            // Concurrency edge case: the first completion wins; this one ends.
            if ($user === null || $new === null || self::inUse($new, $user)) {
                $row->forceFill(['status' => 'cancelled', 'review_note' => 'number_in_use'])->save();
                Audit::record('core.account.mobile.change_cancelled', $row,
                    summary: __('number_change.msg.in_use', [], 'bn'),
                    changes: ['status' => ['pending', 'cancelled']],
                    business: false,
                    actorType: 'system');

                return 'in_use';
            }

            $old = $user->mobile;
            self::moveNumber($user, $new);
            $row->forceFill(['status' => 'completed', 'completed_at' => now()])->save();
            $keep = $row->device_id ? UserDevice::query()->find($row->device_id) : null;

            Audit::record('core.account.mobile.changed', $user,
                summary: __('number_change.audit.changed', ['old' => Mobile::last4($old), 'new' => Mobile::last4($new)], 'bn'),
                changes: ['mobile_last4' => [Mobile::last4($old), Mobile::last4($new)]],
                meta: ['path' => 'old_sim_lost', 'request_id' => $row->getKey()],
                business: false,
                actorType: 'system');

            return 'done';
        });

        if ($state === 'in_use') {
            Notice::security($user?->mobile, __('number_change.msg.in_use', [], 'bn'));
        }

        if ($state !== 'done') {
            return false;
        }

        Devices::signOutOthers($user, ($keep && $keep->isActive()) ? $keep : null, 'number_change', audit: false);
        self::tellChanged($old, $new);
        self::tellBusinesses($user);

        return true;
    }

    /**
     * Recovery request (old SIM gone). Always returns null to the page
     * (MSG-M01.06-05) unless the claimant's own new number is the problem,
     * so the page does not tell whether an account exists on the old one.
     *
     * @param  array<string, string|null>  $answers
     */
    public static function recover(string $accountMobile, string $newMobile, array $answers, ?string $note, ?string $deviceUuid = null): ?string
    {
        if (self::inUse($newMobile)) {
            return __('number_change.msg.in_use');
        }

        if (AccountSecurityRequest::openForNumber($newMobile) !== null) {
            return __('number_change.msg.open_exists');
        }

        $user = User::query()->where('mobile', $accountMobile)->whereIn('status', ['active', 'locked', 'dormant'])->first();

        if ($user === null) {
            return null;
        }

        $row = new AccountSecurityRequest(['claim_note' => $note]);
        $row->setMobile($newMobile)->forceFill([
            'user_id' => $user->getKey(),
            'request_type' => 'dormant_recovery',
            'status' => 'pending',
            'claimant_device_uuid' => $deviceUuid,
            'answers_enc' => array_intersect_key($answers, array_flip(AccountSecurityRequest::ANSWERS)),
        ]);

        try {
            $row->save();
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            return __('number_change.msg.open_exists');
        }

        Audit::record('core.account.security_request.created', $row,
            summary: __('number_change.audit.created', ['type' => __('number_recovery.options.request_type.dormant_recovery', [], 'bn')], 'bn'),
            meta: ['type' => 'dormant_recovery', 'dormant' => self::isDormant($user)],
            business: false,
            actorType: 'user');

        // The owner's old number is warned too, in case the claim is not theirs.
        Notice::security($user->mobile, __('number_change.notice.recovery_requested_sms', [], 'bn'));

        return null;
    }

    /** Number release by the new holder of a recycled number (FR-M01.06-04, -05). */
    public static function release(string $mobile, ?string $note, ?string $deviceUuid = null): AccountSecurityRequest|string
    {
        $user = User::query()->where('mobile', $mobile)->first();

        if ($user === null) {
            return __('number_change.msg.no_account_on_number');
        }

        if (! self::isDormant($user)) {
            return __('number_change.msg.release_refused_active');
        }

        if (AccountSecurityRequest::openForNumber($mobile) !== null) {
            return __('number_change.msg.open_exists');
        }

        $row = new AccountSecurityRequest(['claim_note' => $note]);
        $row->setMobile($mobile)->forceFill([
            'user_id' => $user->getKey(),
            'request_type' => 'number_release',
            'status' => 'pending',
            'claimant_device_uuid' => $deviceUuid,
        ]);

        try {
            $row->save();
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            return __('number_change.msg.open_exists');
        }

        Audit::record('core.account.security_request.created', $row,
            summary: __('number_change.audit.created', ['type' => __('number_recovery.options.request_type.number_release', [], 'bn')], 'bn'),
            meta: ['type' => 'number_release'],
            business: false,
            actorType: 'user');

        return $row;
    }

    /**
     * Admin approves a review request. Returns null when done, else the
     * message to show. $checks are the BR-M01.06-04 boxes that passed.
     *
     * @param  list<string>  $checks
     */
    public static function approve(AccountSecurityRequest $request, User $admin, array $checks, string $note): ?string
    {
        $tell = null;

        $error = DB::transaction(function () use ($request, $admin, $checks, $note, &$tell) {
            $row = AccountSecurityRequest::query()->lockForUpdate()->find($request->getKey());

            if ($row === null || ! $row->isPending() || ! $row->needsReview()) {
                return __('number_recovery.msg.invalid_transition');
            }

            if ($row->user_id === $admin->getKey()) {
                return __('number_recovery.msg.own_request');
            }

            $user = User::query()->lockForUpdate()->findOrFail($row->user_id);
            $review = ['reviewed_by' => $admin->getKey(), 'reviewed_at' => now(), 'checks_passed' => array_values($checks), 'review_note' => $note];

            if ($row->request_type === 'dormant_recovery') {
                if (self::inUse((string) $row->mobile(), $user)) {
                    return __('number_change.msg.in_use');
                }

                $days = (int) self::setting('recovery_valid_days', 7);
                $row->forceFill($review + ['status' => 'approved', 'approval_expires_at' => now()->addDays($days)])->save();

                Audit::record('core.account.security_request.approved', $row,
                    summary: __('number_recovery.audit.approved', ['type' => __('number_recovery.options.request_type.dormant_recovery', [], 'bn')], 'bn'),
                    changes: ['status' => ['pending', 'approved']],
                    meta: ['checks_passed' => array_values($checks)],
                    business: false,
                    actor: $admin,
                    actorType: 'admin');

                $tell = [$row->mobile(), __('number_change.msg.request_approved', ['days' => \App\Support\Display::number($days)], 'bn')];

                return null;
            }

            // number_release: still the same number and still dormant?
            if ($user->mobile !== $row->mobile() || ! self::isDormant($user)) {
                return __('number_change.msg.release_refused_active');
            }

            $user->forceFill([
                'mobile_last4' => Mobile::last4($user->mobile),
                'mobile' => null,
                'mobile_released_at' => now(),
                'status' => 'dormant',
                'remember_token' => Str::random(60),
            ])->save();

            $row->forceFill($review + ['status' => 'completed', 'completed_at' => now()])->save();

            Audit::record('core.account.security_request.approved', $row,
                summary: __('number_recovery.audit.approved', ['type' => __('number_recovery.options.request_type.number_release', [], 'bn')], 'bn'),
                changes: ['status' => ['pending', 'completed']],
                meta: ['checks_passed' => array_values($checks)],
                business: false,
                actor: $admin,
                actorType: 'admin');

            Audit::record('core.account.mobile.released', $user,
                summary: __('number_recovery.audit.released', ['last4' => $user->mobile_last4], 'bn'),
                changes: ['mobile_last4' => [$user->mobile_last4, null]],
                meta: ['request_id' => $row->getKey()],
                business: false,
                actor: $admin,
                actorType: 'admin');

            $tell = [$row->mobile(), __('number_change.notice.released_sms', [], 'bn'), $user];

            return null;
        });

        if ($error !== null) {
            return $error;
        }

        if (isset($tell[2])) {
            Devices::signOutOthers($tell[2], null, 'number_change', audit: false);
        }

        Notice::security($tell[0] ?? null, $tell[1] ?? '');

        return null;
    }

    /** @param  list<string>  $checks */
    public static function reject(AccountSecurityRequest $request, User $admin, array $checks, string $note): ?string
    {
        $mobile = null;

        $error = DB::transaction(function () use ($request, $admin, $checks, $note, &$mobile) {
            $row = AccountSecurityRequest::query()->lockForUpdate()->find($request->getKey());

            if ($row === null || ! $row->isPending() || ! $row->needsReview()) {
                return __('number_recovery.msg.invalid_transition');
            }

            if ($row->user_id === $admin->getKey()) {
                return __('number_recovery.msg.own_request');
            }

            $row->forceFill([
                'status' => 'rejected',
                'reviewed_by' => $admin->getKey(),
                'reviewed_at' => now(),
                'checks_passed' => array_values($checks),
                'review_note' => $note,
            ])->save();

            Audit::record('core.account.security_request.rejected', $row,
                summary: __('number_recovery.audit.rejected', ['type' => __('number_recovery.options.request_type.'.$row->request_type, [], 'bn')], 'bn'),
                changes: ['status' => ['pending', 'rejected']],
                meta: ['checks_passed' => array_values($checks)],
                business: false,
                actor: $admin,
                actorType: 'admin');

            $mobile = $row->mobile();

            return null;
        });

        if ($error === null) {
            Notice::security($mobile, __('number_change.notice.rejected_sms', [], 'bn'));
        }

        return $error;
    }

    /** The approved recovery waiting on this new number, if still usable. */
    public static function approvedRecovery(string $newMobile): ?AccountSecurityRequest
    {
        return AccountSecurityRequest::query()
            ->where('request_type', 'dormant_recovery')
            ->where('status', 'approved')
            ->where('new_mobile_hash', Mobile::hash($newMobile))
            ->where('approval_expires_at', '>', now())
            ->latest('reviewed_at')
            ->first();
    }

    /**
     * After approval: the claimant proved the new number again with a fresh
     * code; move the number, set the password, open the account.
     */
    public static function finishRecovery(string $newMobile, string $password): ?string
    {
        $user = null;
        $old = null;

        $error = DB::transaction(function () use ($newMobile, $password, &$user, &$old) {
            $approved = self::approvedRecovery($newMobile);
            $row = $approved ? AccountSecurityRequest::query()->lockForUpdate()->find($approved->getKey()) : null;

            if ($row === null || ! $row->isUsableApproval()) {
                return __('number_change.msg.no_approval');
            }

            $user = User::query()->lockForUpdate()->findOrFail($row->user_id);

            if (self::inUse($newMobile, $user)) {
                return __('number_change.msg.in_use');
            }

            $old = $user->mobile;
            self::moveNumber($user, $newMobile, [
                'password' => $password,
                'status' => 'active',
                'must_change_password' => false,
                'mobile_released_at' => null,
            ]);
            $row->forceFill(['status' => 'completed', 'completed_at' => now()])->save();

            Audit::record('core.account.mobile.changed', $user,
                summary: __('number_change.audit.changed', ['old' => Mobile::last4($old) ?? $user->mobile_last4, 'new' => Mobile::last4($newMobile)], 'bn'),
                changes: ['mobile_last4' => [Mobile::last4($old), Mobile::last4($newMobile)], 'password' => ['•', '•']],
                meta: ['path' => 'recovery', 'request_id' => $row->getKey()],
                business: false,
                actorType: 'user');

            return null;
        });

        if ($error !== null) {
            return $error;
        }

        Devices::signOutOthers($user, null, 'number_change', audit: false);
        self::tellChanged($old, $newMobile);
        self::tellBusinesses($user);

        return null;
    }

    /** Requests that end when the account is deleted (edge case "deleting a referenced record"). */
    public static function cancelOpenFor(User $user, string $why): int
    {
        return AccountSecurityRequest::query()
            ->where('user_id', $user->getKey())
            ->whereIn('status', ['pending', 'approved'])
            ->update(['status' => 'cancelled', 'review_note' => $why, 'updated_at' => now()]);
    }

    /** @param  array<string, mixed>  $extra */
    private static function moveNumber(User $user, string $newMobile, array $extra = []): void
    {
        $user->forceFill($extra + [
            'mobile' => $newMobile,
            'mobile_last4' => Mobile::last4($newMobile),
            'mobile_verified_at' => now(),
            'remember_token' => Str::random(60),
        ])->save();
    }

    /** Businesses that show this account something (M10.03) are asked whether it is still the same person (batch 26). */
    private static function tellBusinesses(User $user): void
    {
        try {
            \App\Modules\Parties\Support\PartyLinks::numberChanged($user->fresh() ?? $user);
        } catch (\Throwable $e) {
            // The number is changed already; the link is paused in any case and the job at night tells them.
            report($e);
        }
    }

    private static function tellChanged(?string $old, ?string $new): void
    {
        $text = __('number_change.msg.changed', [], 'bn');

        if ($old !== null && $old !== $new) {
            Notice::security($old, $text);
        }

        Notice::security($new, $text);
    }
}
