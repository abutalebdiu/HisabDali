<?php

namespace App\Modules\AccountSecurity\Support;

use App\Models\User;
use App\Modules\AccountSecurity\Models\UserDevice;
use App\Support\Audit\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * M01.05 Devices and sessions. Added by hand.
 *
 * On the website a "device" is one browser sign-in. recordSignIn() makes
 * the row and keeps its id in the session (SESSION_KEY), so the row can be
 * found again and its session ended from another device. It runs from the
 * Login event (DeviceEvents::login, registered by the lead in
 * AppServiceProvider). Browser sessions that signed in before that hook
 * get a row the first time the person opens "আমার ডিভাইস" (sync()).
 *
 * Signing a device out sets revoked_at and the reason, deletes its row in
 * the sessions table (database session driver) and gives the account a new
 * remember-me token, so a "remember me" cookie on that browser cannot sign
 * it back in. Phone apps (MS2) will also lose their tokens here once
 * personal_access_tokens has device_id (FR-M01.02-03); until then every
 * token of the person is deleted when other devices are signed out.
 */
class Devices
{
    public const SESSION_KEY = 'account_security.device_id';

    /** A new device row for this sign-in, remembered in the session. */
    public static function recordSignIn(User $user, Request $request, bool $known = true): UserDevice
    {
        $device = new UserDevice([
            'platform' => 'web',
            'model' => UserAgentLabel::from((string) $request->userAgent()),
            'ip_area' => self::ipArea($request->ip()),
        ]);
        $device->forceFill([
            'user_id' => $user->getKey(),
            'device_uuid' => (string) Str::uuid(),
            'device_code' => UserDevice::newCode(),
            'signed_in_at' => $known ? now() : null,
            'last_seen_at' => now(),
        ])->save();

        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, $device->getKey());
        }

        return $device;
    }

    /** The device of this browser session, when it is still signed in; else null. */
    public static function current(Request $request): ?UserDevice
    {
        $user = $request->user();

        if ($user === null || ! $request->hasSession()) {
            return null;
        }

        $id = $request->session()->get(self::SESSION_KEY);

        if (! is_string($id) || ! Str::isUuid($id)) {
            return null;
        }

        return UserDevice::query()->active()->where('user_id', $user->getKey())->find($id);
    }

    /**
     * The current device, made now when this session has none (signed in
     * before the hook). Marks it seen.
     */
    public static function ensureCurrent(Request $request): ?UserDevice
    {
        $user = $request->user();

        if ($user === null) {
            return null;
        }

        $device = self::current($request) ?? self::recordSignIn($user, $request, known: false);
        $device->forceFill(['last_seen_at' => now(), 'ip_area' => self::ipArea($request->ip())])->save();

        return $device;
    }

    /**
     * Make rows for this person's browser sessions that have none, so the
     * list is complete. Returns the current device.
     */
    public static function sync(User $user, Request $request): ?UserDevice
    {
        $current = self::ensureCurrent($request);
        $currentSession = $request->hasSession() ? $request->session()->getId() : null;

        foreach (self::sessions($user) as $session) {
            if ($session['id'] === $currentSession) {
                continue;
            }

            if ($session['device_id'] !== null && UserDevice::query()->where('user_id', $user->getKey())->whereKey($session['device_id'])->exists()) {
                continue;
            }

            if (UserDevice::query()->where('user_id', $user->getKey())->where('session_hash', $session['hash'])->exists()) {
                continue;
            }

            $device = new UserDevice([
                'platform' => 'web',
                'model' => UserAgentLabel::from((string) $session['user_agent']),
                'ip_area' => self::ipArea($session['ip']),
            ]);
            $device->forceFill([
                'user_id' => $user->getKey(),
                'device_uuid' => (string) Str::uuid(),
                'device_code' => UserDevice::newCode(),
                'session_hash' => $session['hash'],
                'last_seen_at' => Carbon::createFromTimestamp($session['last_activity']),
            ])->save();
        }

        return $current;
    }

    /**
     * Browser sessions of this person in the sessions table, with the device
     * id found in each. Empty unless the session driver is "database".
     *
     * @return list<array{id: string, hash: string, device_id: ?string, last_activity: int, ip: ?string, user_agent: ?string}>
     */
    public static function sessions(User $user): array
    {
        $table = config('session.table', 'sessions');

        if (config('session.driver') !== 'database' || ! Schema::hasTable($table)) {
            return [];
        }

        return DB::table($table)->where('user_id', $user->getKey())->get()
            ->map(fn ($row) => [
                'id' => (string) $row->id,
                'hash' => hash('sha256', (string) $row->id),
                'device_id' => self::deviceIdIn((string) $row->payload),
                'last_activity' => (int) $row->last_activity,
                'ip' => $row->ip_address ?? null,
                'user_agent' => $row->user_agent ?? null,
            ])->all();
    }

    /** Last activity of each device's browser session: device id => unix time. @return array<string, int> */
    public static function sessionActivity(User $user): array
    {
        $out = [];
        $byHash = UserDevice::query()->where('user_id', $user->getKey())->whereNotNull('session_hash')->pluck('id', 'session_hash')->all();

        foreach (self::sessions($user) as $session) {
            $id = $session['device_id'] ?? ($byHash[$session['hash']] ?? null);

            if ($id !== null) {
                $out[$id] = max($out[$id] ?? 0, $session['last_activity']);
            }
        }

        return $out;
    }

    /** Sign one device out (FR-M01.05-02: never the current one; the caller checks). */
    public static function signOut(UserDevice $device, string $reason, bool $audit = true): void
    {
        DB::transaction(function () use ($device, $reason, $audit) {
            $device->forceFill(['revoked_at' => now(), 'revoke_reason' => $reason])->save();
            self::endSessions($device->user, [$device->getKey()], [$device->session_hash]);
            self::newRememberToken($device->user);

            if ($audit) {
                Audit::record('core.account.device.revoked', $device,
                    summary: __('devices.audit.revoked', ['device' => $device->label()], 'bn'),
                    meta: ['reason' => $reason, 'device_code' => $device->device_code],
                    business: false);
            }
        });
    }

    /**
     * Sign out every device of the person except $keep (or all when null).
     * Every other browser session ends too. Returns how many devices were
     * signed out.
     */
    public static function signOutOthers(User $user, ?UserDevice $keep, string $reason, ?string $keepSessionId = null, bool $audit = true): int
    {
        return DB::transaction(function () use ($user, $keep, $reason, $keepSessionId, $audit) {
            $devices = UserDevice::query()->active()->where('user_id', $user->getKey())
                ->when($keep, fn ($q) => $q->whereKeyNot($keep->getKey()))
                ->get();

            foreach ($devices as $device) {
                $device->forceFill(['revoked_at' => now(), 'revoke_reason' => $reason])->save();
            }

            $sessions = self::endAllSessions($user, $keepSessionId);

            if (Schema::hasTable('personal_access_tokens')) {
                DB::table('personal_access_tokens')
                    ->where('tokenable_type', $user->getMorphClass())
                    ->where('tokenable_id', $user->getKey())
                    ->delete();
            }

            self::newRememberToken($user);

            if ($audit) {
                Audit::record('core.account.device.revoked', $user,
                    summary: __('devices.audit.revoked_others', ['n' => $devices->count()], 'bn'),
                    meta: ['reason' => $reason, 'devices' => $devices->count(), 'sessions' => $sessions, 'kept' => $keep?->device_code],
                    business: false);
            }

            return $devices->count();
        });
    }

    /** The Logout event: this browser's device is no longer signed in. */
    public static function loggedOut(?User $user, Request $request): void
    {
        if ($user === null || ! $request->hasSession()) {
            return;
        }

        $id = $request->session()->get(self::SESSION_KEY);

        if (is_string($id) && Str::isUuid($id)) {
            UserDevice::query()->active()->where('user_id', $user->getKey())->whereKey($id)
                ->update(['revoked_at' => now(), 'revoke_reason' => 'logout', 'updated_at' => now()]);
        }
    }

    /** "103.112.54.9" → "103.112.x.x"; "2001:db8:85a3::8a2e" → "2001:db8:85a3:…". Only the area is kept. */
    public static function ipArea(?string $ip): ?string
    {
        if ($ip === null || $ip === '') {
            return null;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $ip);

            return $parts[0].'.'.$parts[1].'.x.x';
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $parts = explode(':', $ip);

            return implode(':', array_slice($parts, 0, 3)).':…';
        }

        return null;
    }

    /**
     * Delete the browser sessions of these devices. Returns how many.
     *
     * @param  list<string>  $deviceIds
     * @param  list<?string>  $hashes
     */
    private static function endSessions(User $user, array $deviceIds, array $hashes): int
    {
        $ids = [];

        foreach (self::sessions($user) as $session) {
            if (in_array($session['device_id'], $deviceIds, true) || in_array($session['hash'], array_filter($hashes), true)) {
                $ids[] = $session['id'];
            }
        }

        return $ids === [] ? 0 : DB::table(config('session.table', 'sessions'))->whereIn('id', $ids)->delete();
    }

    private static function endAllSessions(User $user, ?string $keepSessionId): int
    {
        $table = config('session.table', 'sessions');

        if (config('session.driver') !== 'database' || ! Schema::hasTable($table)) {
            return 0;
        }

        return DB::table($table)->where('user_id', $user->getKey())
            ->when($keepSessionId, fn ($q) => $q->where('id', '!=', $keepSessionId))
            ->delete();
    }

    private static function newRememberToken(User $user): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
    }

    /** The device id kept in a stored session, or null (JSON or PHP serialization, encrypted or not). */
    private static function deviceIdIn(string $payload): ?string
    {
        try {
            $data = base64_decode($payload, true);

            if ($data === false) {
                return null;
            }

            if (config('session.encrypt')) {
                $data = Crypt::decrypt($data);
            }

            $values = json_decode((string) $data, true);

            if (! is_array($values)) {
                $values = @unserialize((string) $data, ['allowed_classes' => false]);
            }

            $id = is_array($values) ? data_get($values, self::SESSION_KEY) : null;

            return is_string($id) && Str::isUuid($id) ? $id : null;
        } catch (Throwable) {
            return null;
        }
    }
}
