<?php

namespace App\Modules\AccountSecurity\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\AccountSecurity\Models\UserDevice;
use App\Modules\AccountSecurity\Requests\DeviceActionRequest;
use App\Modules\AccountSecurity\Support\DeviceProtection;
use App\Modules\AccountSecurity\Support\DeviceProtectionSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * M25.06 Phones for support (admin "ফোন ও ডিভাইস", /admin/devices). Added by
 * hand. The SRS lets an admin lock an account, which signs out every phone
 * (M24.02, already on PG-D04); here support acts on one phone a person
 * reports lost:
 *  - find it by its 4-character device code or model, or open a person's
 *    phones from their user page (?user=<id>);
 *  - lock it (the app asks for the password, data kept), lift the lock, or
 *    wipe it (signed out with reason "admin": DEVICE_REVOKED at its next
 *    contact). Every action needs a reason of 10–200 characters and is
 *    written to the audit log; the person gets a security notice.
 * No token, session id, push token or full IP address is shown.
 * Viewing: admin.user.view; changing: admin.user.update.
 */
class DeviceAdminController extends Controller
{
    public const FILTERS = ['all', 'active', 'locked', 'warning', 'signed_out'];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $filter = in_array($request->query('status'), self::FILTERS, true) ? (string) $request->query('status') : 'all';
        $userId = is_string($request->query('user')) && Str::isUuid($request->query('user')) ? (string) $request->query('user') : null;

        $devices = UserDevice::query()->with('user:id,name')
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->when($search !== '', function ($q) use ($search) {
                $code = strtoupper(preg_replace('/\s+/', '', $search));

                $q->where(fn ($q) => $q->where('device_code', $code)->orWhere(fn ($q) => $q->search($search)));
            })
            ->when($filter === 'active', fn ($q) => $q->whereNull('revoked_at')->whereNull('lock_requested_at'))
            ->when($filter === 'locked', fn ($q) => $q->whereNull('revoked_at')->whereNotNull('lock_requested_at'))
            ->when($filter === 'warning', fn ($q) => $q->whereIn('integrity_verdict', ['rooted', 'emulator']))
            ->when($filter === 'signed_out', fn ($q) => $q->whereNotNull('revoked_at'))
            ->orderByRaw('case when revoked_at is null then 0 else 1 end')
            ->orderByDesc('last_seen_at')
            ->paginate((int) DeviceProtectionSettings::get('per_page'))
            ->withQueryString();

        return view('account_security::admin_devices.index', [
            'devices' => $devices,
            'search' => $search,
            'filter' => $filter,
            'person' => $userId ? User::query()->find($userId, ['id', 'name']) : null,
        ]);
    }

    public function lock(DeviceActionRequest $request, UserDevice $device): RedirectResponse
    {
        $done = DeviceProtection::lock($device, 'admin', $this->adminId(), $request->validated('reason'));

        return back()->with($done ? 'success' : 'error', __($done ? 'device_protection.msg.locked' : 'device_protection.msg.already_locked', ['device' => $device->label()]));
    }

    public function unlock(DeviceActionRequest $request, UserDevice $device): RedirectResponse
    {
        $done = DeviceProtection::unlock($device, 'admin', $request->validated('reason'));

        return back()->with($done ? 'success' : 'error', __($done ? 'device_protection.msg.unlocked' : 'device_protection.msg.not_locked', ['device' => $device->label()]));
    }

    public function wipe(DeviceActionRequest $request, UserDevice $device): RedirectResponse
    {
        $done = DeviceProtection::wipe($device, 'admin', $this->adminId(), $request->validated('reason'));

        return back()->with($done ? 'success' : 'error', __($done ? 'device_protection.msg.wipe_requested' : 'device_protection.msg.already_wiping', ['device' => $device->label()]));
    }

    private function adminId(): ?string
    {
        $id = Auth::guard('admin')->id();

        return is_string($id) && Str::isUuid($id) ? $id : null;
    }
}
