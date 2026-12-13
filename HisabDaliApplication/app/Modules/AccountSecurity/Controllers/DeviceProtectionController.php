<?php

namespace App\Modules\AccountSecurity\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\AccountSecurity\Models\DeviceBusinessWipe;
use App\Modules\AccountSecurity\Models\UserDevice;
use App\Modules\AccountSecurity\Requests\DeviceActionRequest;
use App\Modules\AccountSecurity\Support\DeviceProtection;
use App\Modules\AccountSecurity\Support\DeviceProtectionSettings;
use App\Modules\AccountSecurity\Support\Devices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M25.06 "ফোনের সুরক্ষা" (PG-A60 → নিরাপত্তা → ফোন; website
 * /account/device-protection). Added by hand, next to M01.05 "আমার ডিভাইস":
 *  - the person's own app phones with model, device code and when each last
 *    sent data; MSG-M25.06-05 for a phone quiet more than a day (FR-M25.06-09);
 *  - lock a lost phone (the app asks for the password, data kept), lift the
 *    lock, or wipe it (signed out; it deletes everything at its next contact);
 *  - businesses waiting to be deleted from a phone, and the rooted / emulator
 *    warning (MSG-M25.06-06);
 *  - the lock policy the phones follow (lock after, fingerprint, two accounts).
 * The current device (this browser) is never locked or wiped from here: use
 * Log out (FR-M01.05-02).
 */
class DeviceProtectionController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $current = Devices::ensureCurrent($request);

        $devices = UserDevice::query()
            ->where('user_id', $user->getKey())
            ->where(fn ($q) => $q->whereNull('revoked_at')->orWhere(fn ($q) => $q->whereNotNull('wipe_requested_at')->whereNull('wiped_at')))
            ->orderByRaw("case when platform = 'android' then 0 else 1 end")
            ->orderByDesc('last_seen_at')
            ->paginate((int) DeviceProtectionSettings::get('per_page'))
            ->withQueryString();

        $orders = DeviceBusinessWipe::withoutGlobalScopes()
            ->whereIn('device_id', $devices->pluck('id'))
            ->where(fn ($q) => $q->where('status', 'pending')->orWhere(fn ($q) => $q->blocking()))
            ->get()
            ->groupBy('device_id');

        $businesses = Business::query()->whereIn('id', $orders->flatten()->pluck('business_id')->unique())->pluck('name', 'id');

        return view('account_security::device_protection.index', [
            'devices' => $devices,
            'current' => $current,
            'orders' => $orders,
            'businesses' => $businesses,
            'policy' => DeviceProtectionSettings::policy(),
        ]);
    }

    public function lock(DeviceActionRequest $request, UserDevice $device): RedirectResponse
    {
        if ($blocked = $this->guard($request, $device)) {
            return $blocked;
        }

        $done = DeviceProtection::lock($device, 'user', (string) $request->user()->getKey(), $request->validated('reason'));

        return redirect()->route('account.device_protection.index')
            ->with($done ? 'status' : 'error', __($done ? 'device_protection.msg.locked' : 'device_protection.msg.already_locked', ['device' => $device->label()]));
    }

    public function unlock(DeviceActionRequest $request, UserDevice $device): RedirectResponse
    {
        abort_unless($device->user_id === $request->user()->getKey(), 404);

        $done = DeviceProtection::unlock($device, 'user', $request->validated('reason'));

        return redirect()->route('account.device_protection.index')
            ->with($done ? 'status' : 'error', __($done ? 'device_protection.msg.unlocked' : 'device_protection.msg.not_locked', ['device' => $device->label()]));
    }

    public function wipe(DeviceActionRequest $request, UserDevice $device): RedirectResponse
    {
        if ($blocked = $this->guard($request, $device, allowSignedOut: true)) {
            return $blocked;
        }

        $done = DeviceProtection::wipe($device, 'user', (string) $request->user()->getKey(), $request->validated('reason'));

        return redirect()->route('account.device_protection.index')
            ->with($done ? 'status' : 'error', __($done ? 'device_protection.msg.wipe_requested' : 'device_protection.msg.already_wiping', ['device' => $device->label()]));
    }

    /** Only the person's own device, never this browser, and (unless allowed) still signed in. */
    private function guard(Request $request, UserDevice $device, bool $allowSignedOut = false): ?RedirectResponse
    {
        abort_unless($device->user_id === $request->user()->getKey(), 404);

        $current = Devices::current($request);

        if ($current !== null && $current->is($device)) {
            return back()->with('error', __('device_protection.msg.current'));
        }

        if (! $allowSignedOut && ! $device->isActive()) {
            return back()->with('error', __('devices.msg.already_out'));
        }

        return null;
    }
}
