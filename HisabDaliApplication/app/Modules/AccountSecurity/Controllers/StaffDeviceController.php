<?php

namespace App\Modules\AccountSecurity\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Modules\AccountSecurity\Models\DeviceBusinessWipe;
use App\Modules\AccountSecurity\Models\UserDevice;
use App\Modules\AccountSecurity\Requests\DeviceActionRequest;
use App\Modules\AccountSecurity\Support\DeviceProtection;
use App\Modules\AccountSecurity\Support\DeviceProtectionSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M25.06 "কর্মীদের ফোন" in the business panel (/panel/staff-devices). Generated
 * by "php artisan hisab:crud device_wipes" (DeviceBusinessWipeController),
 * then rewritten by hand: no add, edit or delete form.
 *
 *  - lists the app phones of this business's members (not the viewer's own:
 *    those are on "ফোনের সুরক্ষা"), with when each last sent data and
 *    MSG-M25.06-05 for a phone quiet more than a day, so the owner knows from
 *    when entries may be missing (M25.06 "Lost phone" step 3);
 *  - "এই ফোন থেকে ব্যবসার তথ্য মুছুন" (owner, core.business.member.delete):
 *    the phone sends what it has, deletes this business's data and is kept
 *    out of the business until the owner lifts it; the member keeps their
 *    account and other businesses (the owner may also remove the member, M02.03);
 *  - "তুলে নিন" lifts an owner order;
 *  - removal orders (member removed) are shown read-only with their result.
 * Everything is limited to the open business (BelongsToBusiness scope and
 * the membership check).
 */
class StaffDeviceController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $search = trim((string) $request->query('q', ''));
        $viewer = (string) $request->user()->getKey();

        $members = Membership::query()->with('role')
            ->whereNotNull('user_id')
            ->where('user_id', '!=', $viewer)
            ->whereIn('status', [Membership::ACTIVE, Membership::REMOVED])
            ->search($search)
            ->get()
            ->keyBy(fn (Membership $m) => (string) $m->user_id);

        $devices = UserDevice::query()
            ->whereIn('user_id', $members->keys()->all())
            ->where('platform', 'android')
            ->where(fn ($q) => $q->whereNull('revoked_at')->orWhereIn('id', DeviceBusinessWipe::query()->select('device_id')))
            ->orderByDesc('last_seen_at')
            ->paginate((int) DeviceProtectionSettings::get('per_page'))
            ->withQueryString();

        $orders = DeviceBusinessWipe::query()
            ->whereIn('device_id', $devices->pluck('id'))
            ->orderByDesc('created_at')
            ->get()
            ->groupBy('device_id');

        return view('account_security::staff_devices.index', [
            'business' => $business,
            'devices' => $devices,
            'members' => $members,
            'orders' => $orders,
            'search' => $search,
        ]);
    }

    public function block(DeviceActionRequest $request, UserDevice $device): RedirectResponse
    {
        $membership = $this->membershipOf($request, $device);

        if ($membership === null) {
            abort(404);
        }

        if ($membership->isOwner()) {
            return back()->with('error', __('staff_devices.msg.owner_phone'));
        }

        if (! $device->isActive()) {
            return back()->with('error', __('staff_devices.msg.signed_out'));
        }

        if (DeviceProtection::isBlocked(CurrentBusiness::get(), $device)) {
            return back()->with('error', __('staff_devices.msg.already_blocked', ['device' => $device->label()]));
        }

        DeviceProtection::wipeBusiness($device, CurrentBusiness::get(), 'owner', $request->user(), $request->validated('reason'));

        return redirect()->route('panel.staff_devices.index')
            ->with('success', __('staff_devices.msg.blocked', ['device' => $device->label(), 'name' => $membership->name]));
    }

    public function lift(Request $request, DeviceBusinessWipe $wipe): RedirectResponse
    {
        // The business scope already hides other businesses' orders (404).
        if ($wipe->reason !== 'owner' || $wipe->status === 'lifted') {
            return back()->with('error', __('staff_devices.msg.cannot_lift'));
        }

        DeviceProtection::lift($wipe, $request->user());

        return redirect()->route('panel.staff_devices.index')->with('success', __('staff_devices.msg.lifted'));
    }

    /** The member of the open business who owns this phone; null when none (or it is the viewer's own). */
    private function membershipOf(Request $request, UserDevice $device): ?Membership
    {
        if ((string) $device->user_id === (string) $request->user()->getKey() || $device->platform !== 'android') {
            return null;
        }

        return Membership::query()->with('role')->where('user_id', $device->user_id)
            ->whereIn('status', [Membership::ACTIVE, Membership::REMOVED])->first();
    }
}
