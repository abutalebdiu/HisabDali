<?php

namespace App\Modules\AccountSecurity\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\AccountSecurity\Models\DeviceBusinessWipe;
use App\Modules\AccountSecurity\Models\UserDevice;
use App\Modules\Notifications\Support\Notify;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * M25.06 Device protection, lock and wipe: the server side (SRS R1 Part 3a
 * M25.06). Added by hand (batch 8). The phone part (PIN screen, fingerprint,
 * FLAG_SECURE, private photos, two accounts, deleting files and keys) is the
 * Flutter app's; this class decides what a phone must do and records what it
 * reported.
 *
 * What a phone is told at each device check (status()):
 *
 *   wipe_now + scope "all"       the device was signed out (by the person,
 *                                "everywhere else", support, a number change,
 *                                account delete) or a whole wipe was asked:
 *                                code DEVICE_REVOKED, delete every database,
 *                                key, file and the PIN of that user (FR-M25.06-06)
 *   locked                       a remote lock is on: code DEVICE_LOCKED, the app
 *                                goes to "password_required" and keeps its data
 *   wipe_now + scope "business"  wipe_business_ids holds businesses: push their
 *                                unsent entries first, then delete their
 *                                database, key and files, then call wipe-done
 *                                (FR-M25.06-07/-08, wait at most 72 hours)
 *   allowed                      nothing to do
 *
 * Who may ask:
 *   - the person, for their own phones (lock, unlock, whole wipe);
 *   - a business owner, for a staff member's phone and only that business's
 *     data: wipeBusiness(reason "owner"), which also keeps the phone out of
 *     the business until lifted (isBlocked(), for the sync and API checks);
 *   - support admins (admin.user.update): lock, unlock, whole wipe;
 *   - the system: a removed member (memberRemoved(), MembershipWatcher) and a
 *     closed business (businessClosed()).
 *
 * Audit events: core.sync.device.lock_requested, core.sync.device.unlocked,
 * core.sync.device.wipe_requested, core.sync.device.wipe_queued,
 * core.sync.device.wipe_lifted, core.sync.device.wiped (SRS §11),
 * core.sync.device.integrity_warning (SRS §11), core.sync.device.revoked_seen.
 * The phone's person and the owner who asked are told with Notify::send
 * (type security.notice).
 */
final class DeviceProtection
{
    public const ALLOWED = 'allowed';

    public const LOCKED = 'locked';

    public const WIPE_NOW = 'wipe_now';

    /** Header the phone sends with its install id (user_devices.device_uuid). */
    public const DEVICE_HEADER = 'X-Device-Uuid';

    /**
     * The device a request comes from: the phone's X-Device-Uuid header (or a
     * device_uuid field) for this person, else the browser session's device.
     * Null when none is known.
     */
    public static function fromRequest(Request $request, ?User $user): ?UserDevice
    {
        $uuid = self::uuidFrom($request);

        if ($uuid !== null) {
            if ($user === null) {
                return null;
            }

            return UserDevice::query()->where('user_id', $user->getKey())->where('device_uuid', $uuid)->first();
        }

        return $user !== null ? Devices::current($request) : null;
    }

    /**
     * A signed-out device found without a sign-in: the phone sends its own
     * user id and install id. Only a device that is no longer signed in is
     * returned, so this tells nothing about an active device (ids are random
     * UUIDs the phone keeps in secure storage).
     */
    public static function revokedFromRequest(Request $request): ?UserDevice
    {
        $uuid = self::uuidFrom($request);
        $userId = $request->input('user_id', $request->header('X-User-Id'));

        if ($uuid === null || ! is_string($userId) || ! Str::isUuid($userId)) {
            return null;
        }

        return UserDevice::query()->where('user_id', $userId)->where('device_uuid', $uuid)->whereNotNull('revoked_at')->first();
    }

    /** The install id in the request, or null. */
    public static function uuidFrom(Request $request): ?string
    {
        $uuid = $request->header(self::DEVICE_HEADER) ?: $request->input('device_uuid');

        return is_string($uuid) && Str::isUuid($uuid) ? strtolower($uuid) : null;
    }

    /**
     * A phone that has no row yet (the app's sign-in API, M01.02 MS2, is not
     * built: until then the first device check makes the row).
     *
     * @param  array{model?: ?string, os_version?: ?string, app_build?: ?int}  $info
     */
    public static function register(User $user, string $uuid, array $info, ?Request $request = null): UserDevice
    {
        $device = new UserDevice([
            'platform' => 'android',
            'model' => self::short($info['model'] ?? null, 60),
            'os_version' => self::short($info['os_version'] ?? null, 60),
            'app_build' => $info['app_build'] ?? null,
            'ip_area' => $request ? Devices::ipArea($request->ip()) : null,
        ]);
        $device->forceFill([
            'user_id' => $user->getKey(),
            'device_uuid' => strtolower($uuid),
            'device_code' => UserDevice::newCode(),
            'signed_in_at' => now(),
            'last_seen_at' => now(),
        ])->save();

        return $device;
    }

    /**
     * A phone that wiped everything after DEVICE_REVOKED and was signed in
     * again (the sign-out ended its old session, so a signed-in call means a
     * new sign-in with the password): the same install id starts afresh.
     */
    public static function reactivate(UserDevice $device): UserDevice
    {
        DB::transaction(function () use ($device) {
            $device->forceFill([
                'revoked_at' => null, 'revoke_reason' => null, 'revoked_seen_at' => null,
                'wipe_requested_at' => null, 'wipe_requested_by' => null, 'wipe_requested_by_type' => null, 'wiped_at' => null,
                'wipe_business_ids' => [], 'signed_in_at' => now(), 'last_seen_at' => now(),
            ])->save();

            Audit::record('core.sync.device.reactivated', $device,
                summary: __('device_protection.audit.reactivated', ['device' => $device->label()], 'bn'),
                meta: ['device_code' => $device->device_code],
                business: false);
        });

        return $device;
    }

    /**
     * One device check (GET /me/devices/current/check): note the contact and
     * what the phone sent, then answer status(). A signed-out device's first
     * contact after the sign-out is logged (revoked_seen_at).
     *
     * @param  array{model?: ?string, os_version?: ?string, app_build?: ?int}  $info
     * @return array<string, mixed>
     */
    public static function check(UserDevice $device, array $info = [], ?Request $request = null): array
    {
        DB::transaction(function () use ($device, $info, $request) {
            $device = UserDevice::query()->lockForUpdate()->find($device->getKey()) ?? $device;
            $fill = ['last_check_at' => now()];

            if ($device->revoked_at !== null) {
                if ($device->revoked_seen_at === null) {
                    $fill['revoked_seen_at'] = now();
                    Audit::record('core.sync.device.revoked_seen', $device,
                        summary: __('device_protection.audit.revoked_seen', ['device' => $device->label()], 'bn'),
                        meta: ['device_code' => $device->device_code, 'revoked_at' => $device->revoked_at?->toIso8601String(), 'reason' => $device->revoke_reason],
                        business: false, actorType: 'system');
                }
            } else {
                $fill['last_seen_at'] = now();

                foreach (['model' => 60, 'os_version' => 60] as $key => $max) {
                    if (! empty($info[$key])) {
                        $fill[$key] = self::short($info[$key], $max);
                    }
                }

                if (! empty($info['app_build'])) {
                    $fill['app_build'] = (int) $info['app_build'];
                }

                if ($request !== null && ($area = Devices::ipArea($request->ip())) !== null) {
                    $fill['ip_area'] = $area;
                }

                // The phone now knows of its pending business wipes: the 72-hour clock starts (FR-M25.06-08).
                if ($device->wipeBusinessIds() !== []) {
                    DeviceBusinessWipe::withoutGlobalScopes()->where('device_id', $device->getKey())->pending()->whereNull('learned_at')
                        ->update(['learned_at' => now(), 'updated_at' => now()]);
                }
            }

            $device->forceFill($fill)->save();
        });

        return self::status($device->fresh() ?? $device);
    }

    /**
     * What the phone must do now, with the lock policy (the JSON answer of the
     * device check).
     *
     * @return array<string, mixed>
     */
    public static function status(UserDevice $device): array
    {
        $tz = 'Asia/Dhaka';
        $iso = fn (?Carbon $time) => $time?->copy()->timezone($tz)->toIso8601String();
        $businessIds = $device->wipeBusinessIds();
        $blocked = $device->revoked_at === null ? self::blockedBusinessIds($device) : [];
        $wipe = null;
        $code = null;

        if ($device->revoked_at !== null) {
            $status = self::WIPE_NOW;
            $code = 'DEVICE_REVOKED';
            $wipe = ['scope' => 'all', 'requested_at' => $iso($device->wipe_requested_at ?? $device->revoked_at), 'done' => $device->wiped_at !== null];
        } else {
            if ($businessIds !== []) {
                $learned = DeviceBusinessWipe::withoutGlobalScopes()->where('device_id', $device->getKey())->pending()->min('learned_at');
                $wipe = [
                    'scope' => 'business',
                    'business_ids' => $businessIds,
                    'push_first' => true,
                    'wait_hours' => (int) (DeviceProtectionSettings::policy()['wipe_wait_hours'] ?? 72),
                    'learned_at' => $learned ? $iso(Carbon::parse($learned)) : $iso(now()),
                ];
            }

            if ($device->isLocked()) {
                $status = self::LOCKED;
                $code = 'DEVICE_LOCKED';
            } else {
                $status = $wipe !== null ? self::WIPE_NOW : self::ALLOWED;
            }
        }

        return [
            'status' => $status,
            'code' => $code,
            'device' => [
                'id' => (string) $device->getKey(),
                'device_code' => $device->device_code,
                'platform' => $device->platform,
            ],
            'wipe' => $wipe,
            'blocked_business_ids' => $blocked,
            'lock' => $device->isLocked() ? [
                'since' => $iso($device->lock_requested_at),
                'by' => $device->lock_requested_by_type,
                'reason' => $device->lock_reason,
                'message' => __('device_protection.phone.locked'),
            ] : null,
            'integrity' => [
                'verdict' => $device->integrity_verdict,
                'checked_at' => $iso($device->integrity_checked_at),
                'warning' => self::integrityWarning($device->integrity_verdict) ? __('device_protection.msg.integrity_warning') : null,
            ],
            'policy' => DeviceProtectionSettings::policy(),
            'messages' => self::phoneMessages(),
            'server_time' => $iso(now()),
        ];
    }

    /** Lock a phone remotely (data kept; the app asks for the password). */
    public static function lock(UserDevice $device, string $byType, ?string $byId, ?string $reason = null): bool
    {
        if ($device->revoked_at !== null || $device->isLocked()) {
            return false;
        }

        DB::transaction(function () use ($device, $byType, $byId, $reason) {
            $device->forceFill([
                'lock_requested_at' => now(),
                'lock_requested_by' => $byId,
                'lock_requested_by_type' => self::byType($byType),
                'lock_reason' => self::short($reason, 200),
            ])->save();

            Audit::record('core.sync.device.lock_requested', $device,
                summary: __('device_protection.audit.locked', ['device' => $device->label()], 'bn'),
                meta: ['device_code' => $device->device_code, 'by' => $byType, 'reason' => self::short($reason, 200)],
                business: false);

            if ($byType === 'admin') {
                self::tellUser($device->user_id, __('device_protection.notify.locked_title', [], 'bn'), __('device_protection.notify.locked_body', ['device' => $device->label()], 'bn'));
            }
        });

        return true;
    }

    /** Lift a remote lock. */
    public static function unlock(UserDevice $device, string $byType, ?string $reason = null): bool
    {
        if (! $device->isLocked()) {
            return false;
        }

        DB::transaction(function () use ($device, $byType, $reason) {
            $since = $device->lock_requested_at;
            $device->forceFill(['lock_requested_at' => null, 'lock_requested_by' => null, 'lock_requested_by_type' => null, 'lock_reason' => null])->save();

            Audit::record('core.sync.device.unlocked', $device,
                summary: __('device_protection.audit.unlocked', ['device' => $device->label()], 'bn'),
                meta: ['device_code' => $device->device_code, 'by' => $byType, 'locked_since' => $since?->toIso8601String(), 'reason' => self::short($reason, 200)],
                business: false);
        });

        return true;
    }

    /**
     * Whole wipe: sign the device out (it gets DEVICE_REVOKED at its next
     * contact and deletes everything of that user) and note who asked. A
     * device signed out earlier only gets the request noted.
     */
    public static function wipe(UserDevice $device, string $byType, ?string $byId, ?string $reason = null): bool
    {
        if ($device->wipe_requested_at !== null) {
            return false;
        }

        DB::transaction(function () use ($device, $byType, $byId, $reason) {
            if ($device->revoked_at === null) {
                Devices::signOut($device, $byType === 'admin' ? 'admin' : 'user');
                $device->refresh();
            }

            $device->forceFill([
                'wipe_requested_at' => now(),
                'wipe_requested_by' => $byId,
                'wipe_requested_by_type' => self::byType($byType),
                'lock_requested_at' => null, 'lock_requested_by' => null, 'lock_requested_by_type' => null, 'lock_reason' => null,
            ])->save();

            Audit::record('core.sync.device.wipe_requested', $device,
                summary: __('device_protection.audit.wipe_requested', ['device' => $device->label()], 'bn'),
                meta: ['device_code' => $device->device_code, 'by' => $byType, 'reason' => self::short($reason, 200), 'scope' => 'all'],
                business: false);

            if ($byType === 'admin') {
                self::tellUser($device->user_id, __('device_protection.notify.wiped_title', [], 'bn'), __('device_protection.notify.wipe_body', ['device' => $device->label()], 'bn'));
            }
        });

        return true;
    }

    /**
     * Remove one business's data from one phone. Reason "owner" (the owner cut
     * a staff phone off: also blocks the phone from the business until lifted),
     * "member_removed" or "business_closed". Returns the open order (an open
     * one is reused, never doubled).
     */
    public static function wipeBusiness(UserDevice $device, Business $business, string $reason, ?User $by = null, ?string $note = null, bool $notify = true): DeviceBusinessWipe
    {
        $reason = in_array($reason, DeviceBusinessWipe::REASONS, true) ? $reason : 'owner';

        return DB::transaction(function () use ($device, $business, $reason, $by, $note, $notify) {
            $device = UserDevice::query()->lockForUpdate()->find($device->getKey()) ?? $device;
            $businessId = (string) $business->getKey();

            $open = DeviceBusinessWipe::withoutGlobalScopes()->where('device_id', $device->getKey())->where('business_id', $businessId)
                ->where(fn ($q) => $q->where('status', 'pending')->orWhere(fn ($q) => $q->where('blocks_access', true)->where('status', 'done')))
                ->orderByDesc('created_at')->first();

            if ($open !== null) {
                // An owner order on top of a removal order turns it into a block.
                if ($reason === 'owner' && ! $open->blocks_access) {
                    $open->forceFill(['blocks_access' => true, 'reason' => 'owner', 'note' => self::short($note, 200) ?? $open->note, 'requested_by' => $by?->getKey() ?? $open->requested_by])->save();
                }

                return $open;
            }

            $wipe = new DeviceBusinessWipe(['reason' => $reason, 'note' => self::short($note, 200)]);
            $wipe->forceFill([
                'device_id' => $device->getKey(),
                'business_id' => $businessId,
                'user_id' => $device->user_id,
                'blocks_access' => $reason === 'owner',
                'status' => 'pending',
                'requested_by' => $by?->getKey(),
            ])->save();

            // A signed-out phone wipes everything anyway; the order is still kept for the record.
            if ($device->revoked_at === null) {
                $device->forceFill(['wipe_business_ids' => array_values(array_unique([...$device->wipeBusinessIds(), $businessId]))])->save();
            }

            Audit::record('core.sync.device.wipe_queued', $wipe,
                summary: __('device_protection.audit.wipe_queued', ['device' => $device->label(), 'business' => $business->name], 'bn'),
                meta: ['device_code' => $device->device_code, 'reason' => $reason, 'note' => self::short($note, 200), 'blocks_access' => $reason === 'owner'],
                business: $business, actor: $by, actorType: $by ? null : 'system');

            if ($notify && $reason === 'owner') {
                self::tellMember($business, (string) $device->user_id,
                    __('device_protection.notify.business_wipe_title', [], 'bn'),
                    __('device_protection.notify.business_wipe_body', ['business' => $business->name, 'device' => $device->label()], 'bn'),
                    self::accountUrl());
            }

            return $wipe;
        });
    }

    /** The owner lifts an order: the phone may use the business again; a wipe not yet done is cancelled. */
    public static function lift(DeviceBusinessWipe $wipe, ?User $by = null): bool
    {
        if ($wipe->status === 'lifted') {
            return false;
        }

        DB::transaction(function () use ($wipe, $by) {
            $device = UserDevice::query()->lockForUpdate()->find($wipe->device_id);
            $wasPending = $wipe->status === 'pending';

            $wipe->forceFill(['status' => 'lifted', 'lifted_at' => now(), 'lifted_by' => $by?->getKey()])->save();

            if ($device !== null && $wasPending) {
                $still = DeviceBusinessWipe::withoutGlobalScopes()->where('device_id', $device->getKey())->where('business_id', $wipe->business_id)->pending()->exists();

                if (! $still) {
                    $device->forceFill(['wipe_business_ids' => array_values(array_diff($device->wipeBusinessIds(), [(string) $wipe->business_id]))])->save();
                }
            }

            Audit::record('core.sync.device.wipe_lifted', $wipe,
                summary: __('device_protection.audit.wipe_lifted', ['device' => $device?->label() ?? '—'], 'bn'),
                meta: ['device_code' => $device?->device_code, 'was' => $wasPending ? 'pending' : 'done', 'reason' => $wipe->reason],
                business: (string) $wipe->business_id, actor: $by, actorType: $by ? null : 'system');
        });

        return true;
    }

    /**
     * A member was removed (M02.03): every phone of theirs deletes that
     * business at its next contact, after pushing what it may (BR-M25.06-04).
     * Returns how many phones got the order.
     */
    public static function memberRemoved(Membership $membership): int
    {
        if (empty($membership->user_id)) {
            return 0;
        }

        $business = Business::query()->find($membership->business_id);

        if ($business === null) {
            return 0;
        }

        $n = 0;

        foreach (self::phonesOf((string) $membership->user_id) as $device) {
            self::wipeBusiness($device, $business, 'member_removed', Auth::guard('web')->user(), $membership->removed_reason, notify: false);
            $n++;
        }

        return $n;
    }

    /** The member is active again: removal orders not yet done are lifted, so the phone keeps its copy. */
    public static function memberRestored(Membership $membership): int
    {
        if (empty($membership->user_id)) {
            return 0;
        }

        $orders = DeviceBusinessWipe::withoutGlobalScopes()->where('business_id', $membership->business_id)->where('user_id', $membership->user_id)
            ->where('reason', 'member_removed')->pending()->get();

        foreach ($orders as $order) {
            self::lift($order, Auth::guard('web')->user());
        }

        return $orders->count();
    }

    /** The business closed: every member's phone deletes it. Returns how many phones got the order. */
    public static function businessClosed(Business $business): int
    {
        $userIds = Membership::withoutGlobalScopes()->where('business_id', $business->getKey())->whereNotNull('user_id')->pluck('user_id')->map(fn ($id) => (string) $id)->all();
        $n = 0;

        foreach ($userIds as $userId) {
            foreach (self::phonesOf($userId) as $device) {
                self::wipeBusiness($device, $business, 'business_closed', Auth::guard('web')->user(), null, notify: false);
                $n++;
            }
        }

        return $n;
    }

    /**
     * The phone reports a wipe (POST /me/devices/current/wipe-done): either
     * the businesses it deleted, or everything ($all, after DEVICE_REVOKED).
     * Ids that were not asked are ignored and listed back.
     *
     * @param  list<string>  $businessIds
     * @param  array<string, int>  $perBusiness  optional unsent count per business
     * @return array{done: list<string>, ignored: list<string>}
     */
    public static function wipeDone(UserDevice $device, array $businessIds, int $unsentRejected = 0, bool $all = false, array $perBusiness = []): array
    {
        return DB::transaction(function () use ($device, $businessIds, $unsentRejected, $all, $perBusiness) {
            $device = UserDevice::query()->lockForUpdate()->find($device->getKey()) ?? $device;
            $asked = $device->wipeBusinessIds();
            $pendingIds = DeviceBusinessWipe::withoutGlobalScopes()->where('device_id', $device->getKey())->pending()->pluck('business_id')->map(fn ($id) => (string) $id)->all();
            $known = array_values(array_unique([...$asked, ...$pendingIds]));
            $sent = array_values(array_unique(array_filter(array_map(fn ($id) => is_string($id) && Str::isUuid($id) ? strtolower($id) : null, $businessIds))));

            if ($all) {
                $done = $known;
                $ignored = array_values(array_diff($sent, $known));
            } else {
                $done = array_values(array_intersect($sent, $known));
                $ignored = array_values(array_diff($sent, $known));
            }

            $single = count($done) === 1;

            foreach ($done as $businessId) {
                $count = array_key_exists($businessId, $perBusiness) ? max(0, (int) $perBusiness[$businessId]) : ($single ? $unsentRejected : null);
                $orders = DeviceBusinessWipe::withoutGlobalScopes()->where('device_id', $device->getKey())->where('business_id', $businessId)->pending()->get();

                foreach ($orders as $order) {
                    $order->forceFill(['status' => 'done', 'done_at' => now(), 'unsent_rejected' => $count])->save();
                }

                $business = Business::query()->find($businessId);

                Audit::record('core.sync.device.wiped', $device,
                    summary: __('device_protection.audit.wiped_business', ['device' => $device->label(), 'n' => self::bnDigits((string) ($count ?? 0))], 'bn'),
                    meta: ['device_code' => $device->device_code, 'scope' => $all ? 'all' : 'business', 'unsent_rejected' => $count, 'unsent_rejected_total' => $unsentRejected],
                    business: $business ?? false, actorType: 'system');

                foreach ($orders->where('reason', 'owner')->pluck('requested_by')->filter()->unique() as $ownerId) {
                    if ($business !== null) {
                        self::tellMember($business, (string) $ownerId,
                            __('device_protection.notify.wipe_done_title', [], 'bn'),
                            __('device_protection.notify.wipe_done_body', ['device' => $device->label(), 'n' => self::bnDigits((string) ($count ?? 0))], 'bn'),
                            self::panelUrl());
                    }
                }
            }

            $fill = ['wipe_business_ids' => array_values(array_diff($asked, $done)), 'last_check_at' => now()];

            if ($all) {
                $fill['wiped_at'] = now();
                $fill['wipe_business_ids'] = [];

                Audit::record('core.sync.device.wiped', $device,
                    summary: __('device_protection.audit.wiped_all', ['device' => $device->label(), 'n' => self::bnDigits((string) $unsentRejected)], 'bn'),
                    meta: ['device_code' => $device->device_code, 'scope' => 'all', 'businesses' => $done, 'unsent_rejected' => $unsentRejected],
                    business: false, actorType: 'system');
            }

            $device->forceFill($fill)->save();

            return ['done' => $done, 'ignored' => $ignored];
        });
    }

    /**
     * The phone's integrity verdict at sign-in (FR-M25.06-10): stored, a
     * warning audited when it is not "ok". Never blocks. Returns true when the
     * person should see MSG-M25.06-06.
     */
    public static function recordIntegrity(UserDevice $device, ?string $verdict): bool
    {
        $allowed = (array) DeviceProtectionSettings::get('integrity_verdicts');
        $verdict = is_string($verdict) && in_array(strtolower($verdict), $allowed, true) ? strtolower($verdict) : 'unknown';
        $changed = $device->integrity_verdict !== $verdict;

        DB::transaction(function () use ($device, $verdict, $changed) {
            $device->forceFill(['integrity_verdict' => $verdict, 'integrity_checked_at' => now()])->save();

            if ($changed && self::integrityWarning($verdict)) {
                Audit::record('core.sync.device.integrity_warning', $device,
                    summary: __('device_protection.audit.integrity_warning', ['device' => $device->label(), 'verdict' => $verdict], 'bn'),
                    meta: ['device_code' => $device->device_code, 'verdict' => $verdict],
                    business: false);
            }
        });

        return self::integrityWarning($verdict);
    }

    /**
     * Is this phone kept out of the business by an owner order? For the sync
     * push and pull (M25.05) and the JSON API: answer 403 FORBIDDEN for that
     * business. A device given by install id needs the person too.
     */
    public static function isBlocked(Business|string $business, UserDevice|string|null $device, User|string|null $user = null): bool
    {
        $businessId = $business instanceof Business ? (string) $business->getKey() : $business;

        if ($device === null || ! Str::isUuid($businessId)) {
            return false;
        }

        if (is_string($device)) {
            $userId = $user instanceof User ? (string) $user->getKey() : $user;

            if (! is_string($userId) || ! Str::isUuid($device)) {
                return false;
            }

            $device = UserDevice::query()->where('user_id', $userId)->where('device_uuid', strtolower($device))->first();

            if ($device === null) {
                return false;
            }
        }

        try {
            return DeviceBusinessWipe::withoutGlobalScopes()->where('device_id', $device->getKey())->where('business_id', $businessId)->blocking()->exists();
        } catch (Throwable) {
            return false;
        }
    }

    /** @return list<string> businesses this phone is kept out of */
    public static function blockedBusinessIds(UserDevice $device): array
    {
        try {
            return DeviceBusinessWipe::withoutGlobalScopes()->where('device_id', $device->getKey())->blocking()
                ->pluck('business_id')->map(fn ($id) => (string) $id)->unique()->values()->all();
        } catch (Throwable) {
            return [];
        }
    }

    /** When the phone last sent data: its last push, else last pull, else last seen. */
    public static function lastSent(UserDevice $device): ?Carbon
    {
        return $device->last_push_at ?? $device->last_pull_at ?? $device->last_seen_at;
    }

    /** MSG-M25.06-05 for an app phone that has not synced for longer than lost_phone_after_hours (FR-M25.06-09); else null. */
    public static function lostPhoneWarning(UserDevice $device): ?string
    {
        if ($device->platform !== 'android') {
            return null;
        }

        $last = self::lastSent($device);
        $hours = (int) DeviceProtectionSettings::get('lost_phone_after_hours');

        if ($last === null || $last->greaterThan(now()->subHours($hours))) {
            return null;
        }

        $local = $last->copy()->timezone('Asia/Dhaka');

        return __('device_protection.msg.lost_phone', ['time' => Display::date($local).' '.Display::digits($local->format('H:i'))]);
    }

    public static function integrityWarning(?string $verdict): bool
    {
        return in_array($verdict, ['rooted', 'emulator'], true);
    }

    /** App phones of a person that are still signed in. @return \Illuminate\Support\Collection<int, UserDevice> */
    public static function phonesOf(string $userId): \Illuminate\Support\Collection
    {
        return UserDevice::query()->active()->where('user_id', $userId)->where('platform', 'android')->get();
    }

    /** The texts the phone shows (MSG-M25.06-01 to -08), in the person's language. @return array<string, string> */
    public static function phoneMessages(): array
    {
        return (array) __('device_protection.phone_messages');
    }

    private static function tellUser(string $userId, string $title, string $body): void
    {
        if (! class_exists(Notify::class)) {
            return;
        }

        try {
            Notify::send(null, [$userId], 'security.notice', ['title' => $title, 'body' => $body]);
        } catch (Throwable) {
            // A notice that cannot be written never stops the protection step.
        }
    }

    private static function tellMember(Business $business, string $userId, string $title, string $body, ?string $url = null): void
    {
        if (! class_exists(Notify::class)) {
            return;
        }

        try {
            Notify::send($business, [$userId], 'security.notice', ['title' => $title, 'body' => $body], $url);
        } catch (Throwable) {
            // As above.
        }
    }

    private static function accountUrl(): ?string
    {
        return \Illuminate\Support\Facades\Route::has('account.device_protection.index') ? route('account.device_protection.index', absolute: false) : null;
    }

    private static function panelUrl(): ?string
    {
        return \Illuminate\Support\Facades\Route::has('panel.staff_devices.index') ? route('panel.staff_devices.index', absolute: false) : null;
    }

    /** "2" → "২" for texts stored in Bangla whatever the page language. */
    private static function bnDigits(string $value): string
    {
        return strtr($value, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
    }

    private static function byType(string $type): string
    {
        return $type === 'admin' ? 'admin' : 'user';
    }

    private static function short(mixed $text, int $max): ?string
    {
        if (! is_string($text)) {
            return null;
        }

        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

        return $text === '' ? null : mb_substr($text, 0, $max);
    }
}
