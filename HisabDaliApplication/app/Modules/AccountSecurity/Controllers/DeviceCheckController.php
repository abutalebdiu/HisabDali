<?php

namespace App\Modules\AccountSecurity\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AccountSecurity\Models\UserDevice;
use App\Modules\AccountSecurity\Support\DeviceProtection;
use App\Modules\AccountSecurity\Support\Devices;
use App\Support\BanglaInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * M25.06 The phone's side of device protection (JSON). Added by hand.
 * Routes in routes/site/device_protection.php (website area, so a person
 * removed from every business still reaches them):
 *
 *   GET  /me/devices                    me.devices.index      signed in: the person's phones (SRS §10)
 *   GET  /me/devices/current/check      me.devices.check      what this phone must do now
 *   POST /me/devices/current/wipe-done  me.devices.wipe_done  the phone deleted data (SRS §10, 204)
 *   POST /me/devices/current/integrity  me.devices.integrity  rooted / emulator verdict (FR-M25.06-10)
 *
 * The phone names itself with the X-Device-Uuid header (its install id,
 * user_devices.device_uuid); a browser is found from its session. A signed-in
 * phone with no row yet gets one at its first check (stand-in for the app
 * sign-in API of M01.02). A phone that was signed out has no sign-in any more:
 * it sends its own user id (X-User-Id or user_id) with the install id, and
 * only a signed-out device is found that way, so check answers wipe_now /
 * DEVICE_REVOKED and wipe-done records the whole wipe.
 *
 * Errors use the SRS shape {"error": {"code", "message", "fields"}}:
 * UNAUTHENTICATED 401, NOT_FOUND 404, VALIDATION_FAILED 422, CONFLICT 409.
 */
class DeviceCheckController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $current = DeviceProtection::fromRequest($request, $user);
        $tz = 'Asia/Dhaka';
        $iso = fn ($time) => $time?->copy()->timezone($tz)->toIso8601String();

        $devices = UserDevice::query()->active()->where('user_id', $user->getKey())->orderByDesc('last_seen_at')->limit(100)->get()
            ->map(fn (UserDevice $d) => [
                'id' => (string) $d->getKey(),
                'device_code' => $d->device_code,
                'platform' => $d->platform,
                'model' => $d->model,
                'last_push_at' => $iso($d->last_push_at),
                'last_pull_at' => $iso($d->last_pull_at),
                'last_seen_at' => $iso($d->last_seen_at),
                'current' => $current !== null && $current->is($d),
                'locked' => $d->isLocked(),
                'wipe_pending' => $d->wipeBusinessIds() !== [],
                'lost_phone' => DeviceProtection::lostPhoneWarning($d),
            ])->values();

        return response()->json($devices, 200, ['Cache-Control' => 'private, no-store']);
    }

    public function check(Request $request): JsonResponse
    {
        $info = $this->info($request);

        if ($info === null) {
            return $this->error('VALIDATION_FAILED', __('device_protection.api.invalid'), 422, ['app_build' => __('device_protection.api.invalid')]);
        }

        $user = $request->user();

        if ($user === null) {
            $revoked = DeviceProtection::revokedFromRequest($request);

            return $revoked !== null
                ? $this->json(DeviceProtection::check($revoked, [], $request))
                : $this->error('UNAUTHENTICATED', __('device_protection.api.unauthenticated'), 401);
        }

        $device = DeviceProtection::fromRequest($request, $user);
        $uuid = DeviceProtection::uuidFrom($request);

        if ($device === null) {
            $device = $uuid !== null ? DeviceProtection::register($user, $uuid, $info, $request) : Devices::ensureCurrent($request);
        } elseif ($device->revoked_at !== null && $device->wiped_at !== null) {
            // Wiped after a sign-out and signed in again: start afresh on the same install id.
            $device = DeviceProtection::reactivate($device);
        }

        if ($device === null) {
            return $this->error('NOT_FOUND', __('device_protection.api.no_device'), 404);
        }

        return $this->json(DeviceProtection::check($device, $info, $request));
    }

    public function wipeDone(Request $request): Response|JsonResponse
    {
        $scope = (string) $request->input('scope', 'business');
        $ids = $request->input('business_ids', []);
        $unsent = BanglaInput::digits($request->input('unsent_rejected', 0));
        $perBusiness = $request->input('unsent_by_business', []);
        $fields = [];

        if (! in_array($scope, ['business', 'all'], true)) {
            $fields['scope'] = __('device_protection.api.invalid');
        }

        if (! is_array($ids) || count($ids) > 50 || array_filter($ids, fn ($id) => ! is_string($id) || ! Str::isUuid($id)) !== []) {
            $fields['business_ids'] = __('device_protection.api.invalid');
        }

        if (! is_numeric($unsent) || (int) $unsent < 0 || (int) $unsent > 1000000 || (string) (int) $unsent !== (string) $unsent) {
            $fields['unsent_rejected'] = __('device_protection.api.invalid');
        }

        if (! is_array($perBusiness) || array_filter(array_keys($perBusiness), fn ($k) => ! Str::isUuid((string) $k)) !== []) {
            $fields['unsent_by_business'] = __('device_protection.api.invalid');
        }

        if ($fields !== []) {
            return $this->error('VALIDATION_FAILED', __('device_protection.api.invalid'), 422, $fields);
        }

        $user = $request->user();
        $device = $user !== null ? DeviceProtection::fromRequest($request, $user) : DeviceProtection::revokedFromRequest($request);

        if ($device === null) {
            return $this->error($user === null ? 'UNAUTHENTICATED' : 'NOT_FOUND', __($user === null ? 'device_protection.api.unauthenticated' : 'device_protection.api.no_device'), $user === null ? 401 : 404);
        }

        if ($scope === 'all' && $device->revoked_at === null) {
            return $this->error('CONFLICT', __('device_protection.api.not_revoked'), 409);
        }

        $per = [];
        foreach ((array) $perBusiness as $businessId => $n) {
            $n = BanglaInput::digits($n);
            $per[strtolower((string) $businessId)] = is_numeric($n) ? max(0, (int) $n) : 0;
        }

        DeviceProtection::wipeDone($device, array_values((array) $ids), (int) $unsent, $scope === 'all', $per);

        return response()->noContent();
    }

    public function integrity(Request $request): JsonResponse
    {
        $verdict = $request->input('verdict');

        if (! is_string($verdict) || strlen($verdict) > 20) {
            return $this->error('VALIDATION_FAILED', __('device_protection.api.invalid'), 422, ['verdict' => __('device_protection.api.invalid')]);
        }

        $device = DeviceProtection::fromRequest($request, $request->user());

        if ($device === null || $device->revoked_at !== null) {
            return $this->error('NOT_FOUND', __('device_protection.api.no_device'), 404);
        }

        $warning = DeviceProtection::recordIntegrity($device, $verdict);

        return response()->json([
            'verdict' => $device->fresh()?->integrity_verdict,
            'warning' => $warning ? __('device_protection.msg.integrity_warning') : null,
            'blocks' => false,
        ]);
    }

    /**
     * What the phone sent about itself, cleaned; null when it is not valid.
     *
     * @return array{model?: ?string, os_version?: ?string, app_build?: ?int}|null
     */
    private function info(Request $request): ?array
    {
        $build = trim((string) BanglaInput::digits((string) ($request->header('X-App-Build') ?? $request->input('app_build', ''))));

        if ($build !== '' && preg_match('/^\d{1,9}$/', $build) !== 1) {
            return null;
        }

        $model = $request->input('model');
        $os = $request->input('os_version');

        return [
            'model' => is_string($model) ? mb_substr(trim($model), 0, 60) : null,
            'os_version' => is_string($os) ? mb_substr(trim($os), 0, 60) : null,
            'app_build' => $build === '' ? null : (int) $build,
        ];
    }

    /** @param array<string, mixed> $body */
    private function json(array $body): JsonResponse
    {
        return response()->json($body, 200, ['Cache-Control' => 'private, no-store']);
    }

    /** @param array<string, string> $fields */
    private function error(string $code, string $message, int $status, array $fields = []): JsonResponse
    {
        return response()->json(['error' => array_filter(['code' => $code, 'message' => $message, 'fields' => $fields ?: null])], $status);
    }
}
