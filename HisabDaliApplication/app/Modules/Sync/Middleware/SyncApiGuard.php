<?php

namespace App\Modules\Sync\Middleware;

use App\Modules\AccountSecurity\Models\UserDevice;
use App\Modules\AppVersions\Models\AppVersion;
use App\Modules\AppVersions\Support\VersionCheck;
use App\Modules\Sync\Support\SyncErrors;
use App\Modules\Sync\Support\SyncGate;
use App\Modules\Sync\Support\SyncSettings;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * M31.04 / M25.05 guard of the sync API (panel/api/sync/*). Every answer
 * that stops a request is JSON in the §3.0.3 shape. In order:
 *  1. signed in (else 401 UNAUTHENTICATED);
 *  2. the business the phone names (?business=, header X-Business-Id or
 *     body business_id) is the one OpenBusiness opened: a business the
 *     person is not an active member of falls back there, so a mismatch
 *     answers 404 NOT_FOUND (FR-M02.04, no hint that it exists);
 *  3. the sync module (core.sync, M25) is on: SyncGate::check
 *     (MODULE_DISABLED; NOT_FOUND for a non-member); writes on a suspended
 *     or closed business: BUSINESS_SUSPENDED. A limited business may still
 *     push what it typed offline unless sync.block_push_when_limited
 *     (FR-M31.04-11 hook: BUSINESS_LIMITED);
 *  4. the device (header X-Device-Id, or device_uuid / device_id in the
 *     request) is not signed out: a revoked device → 401 DEVICE_REVOKED
 *     (M01.05, M25.06);
 *  5. push only: the app build (header X-App-Build or app_build, platform
 *     X-App-Platform or platform, default android) may still push
 *     (VersionCheck::pushAllowed, FR-M25.07-01) → else 426
 *     APP_VERSION_UNSUPPORTED with the version answer; a JSON body
 *     (415-style VALIDATION_FAILED otherwise);
 *  6. rate limit per person and device: sync.push_rate_per_minute /
 *     pull_rate_per_minute → 429 RATE_LIMITED with Retry-After.
 * Per-entity module and permission checks are done per op (push) and per
 * entity (pull) by SyncScope. Added by hand; alias "sync.api" (SHARED CHANGES).
 *
 *     ->middleware('sync.api:push')   // push | pull | status
 */
class SyncApiGuard
{
    public const MODULE_KEY = 'core.sync';

    public function handle(Request $request, Closure $next, string $mode = 'pull'): Response
    {
        // Keys and memberships are read fresh for every sync request (a role may have just changed).
        SyncGate::flush();
        $user = $request->user();

        if ($user === null) {
            return SyncErrors::response(SyncErrors::UNAUTHENTICATED);
        }

        $business = CurrentBusiness::get();
        $named = self::namedBusiness($request);

        if ($business === null || ($named !== null && $named !== (string) $business->getKey())) {
            return SyncErrors::response(SyncErrors::NOT_FOUND);
        }

        $write = $mode === 'push';

        if (($code = SyncGate::check($business, $user, self::MODULE_KEY, null, $write)) !== null) {
            return SyncErrors::response($code, $code === SyncErrors::MODULE_DISABLED ? ['module' => self::MODULE_KEY] : []);
        }

        $deviceUuid = self::deviceUuid($request);

        if ($deviceUuid !== null && self::revoked((string) $user->getKey(), $deviceUuid)) {
            return SyncErrors::response(SyncErrors::DEVICE_REVOKED);
        }

        if ($write) {
            if (SyncSettings::get('require_json') && ! $request->isJson()) {
                return SyncErrors::response(SyncErrors::VALIDATION_FAILED, [], __('sync.errors.json_needed'));
            }

            if (($answer = self::versionBlock($request)) !== null) {
                return SyncErrors::response(SyncErrors::APP_VERSION_UNSUPPORTED, ['version' => $answer]);
            }
        }

        $limit = (int) SyncSettings::get($write ? 'push_rate_per_minute' : 'pull_rate_per_minute');
        $key = 'sync:'.$mode.':'.$user->getKey().':'.($deviceUuid ?? 'web');

        if ($limit > 0) {
            if (RateLimiter::tooManyAttempts($key, $limit)) {
                $wait = max(1, RateLimiter::availableIn($key));

                return SyncErrors::response(SyncErrors::RATE_LIMITED, ['retry_after' => $wait], null, ['Retry-After' => (string) $wait]);
            }

            RateLimiter::hit($key, 60);
        }

        $request->attributes->set('sync.device_uuid', $deviceUuid);

        return $next($request);
    }

    public static function namedBusiness(Request $request): ?string
    {
        $id = $request->query('business') ?? $request->header('X-Business-Id') ?? ($request->isJson() ? $request->json('business_id') : $request->input('business_id'));

        return is_string($id) && $id !== '' ? strtolower(trim($id)) : null;
    }

    public static function deviceUuid(Request $request): ?string
    {
        $id = $request->header('X-Device-Id')
            ?? ($request->isJson() ? ($request->json('device_uuid') ?? $request->json('device_id')) : null)
            ?? $request->input('device_uuid') ?? $request->input('device_id');

        if (! is_string($id)) {
            return null;
        }

        $id = trim($id);

        return $id !== '' && mb_strlen($id) <= 64 ? $id : null;
    }

    private static function revoked(string $userId, string $deviceUuid): bool
    {
        // user_devices.device_uuid is a uuid column: another id names no device there.
        if (! \Illuminate\Support\Str::isUuid($deviceUuid)) {
            return false;
        }

        try {
            return UserDevice::query()->where('user_id', $userId)->where('device_uuid', $deviceUuid)->whereNotNull('revoked_at')->exists()
                && ! UserDevice::query()->where('user_id', $userId)->where('device_uuid', $deviceUuid)->whereNull('revoked_at')->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    /** The version answer when this build may not push; null when it may (or sends no build: the web). @return array<string, mixed>|null */
    private static function versionBlock(Request $request): ?array
    {
        $build = $request->header('X-App-Build') ?? ($request->isJson() ? $request->json('app_build') : $request->input('app_build'));

        if (! is_numeric($build)) {
            return null;
        }

        $platform = (string) ($request->header('X-App-Platform') ?? ($request->isJson() ? $request->json('platform') : null) ?? SyncSettings::get('default_platform'));

        try {
            $thresholds = AppVersion::query()->where('platform', $platform)->first();

            return VersionCheck::pushAllowed($thresholds, (int) $build) ? null : VersionCheck::answer($platform, (int) $build);
        } catch (\Throwable) {
            return null;
        }
    }
}
