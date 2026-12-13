<?php

namespace App\Modules\NumberChange\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\AccountSecurity\Support\Devices;
use App\Modules\AccountSecurity\Support\Mobile;
use App\Modules\AccountSecurity\Support\Otp;
use App\Modules\NumberChange\Models\AccountSecurityRequest;
use App\Modules\NumberChange\Requests\MobileChangeRequest;
use App\Modules\NumberChange\Requests\MobileCodeRequest;
use App\Modules\NumberChange\Support\MobileChange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M01.06 Change mobile number: /account/mobile (PG-A60 on the website).
 * Written by hand. One page: "Do you still have the old SIM?", password,
 * code to the old number (path A only), new number, code to the new number.
 * Path A moves the number at once (MSG-M01.06-01); path B waits 72 hours
 * (MSG-M01.06-02) and the waiting change shows here with "বাতিল করুন"
 * on every signed-in device.
 */
class MobileChangeController extends Controller
{
    private const NEW_MOBILE = 'number_change.new_mobile';

    public function edit(Request $request): View
    {
        $user = $request->user();
        $new = $request->session()->get(self::NEW_MOBILE);

        return view('number_change::mobile.edit', [
            'user' => $user,
            'open' => MobileChange::openChange($user),
            'cooldown' => MobileChange::cooldownUntil($user),
            'newMobile' => $new ? Mobile::local($new) : null,
            'oldWaiting' => Otp::waiting('change_mobile_old', $user->mobile),
            'newWaiting' => $new ? Otp::waiting('change_mobile_new', $new) : false,
            'holdHours' => MobileChange::holdHours(),
        ]);
    }

    public function code(MobileCodeRequest $request): RedirectResponse
    {
        $user = $request->user();

        if ($request->input('target') === 'new') {
            $mobile = (string) $request->input('new_mobile');

            if ($mobile === $user->mobile) {
                return back()->withInput()->withErrors(['new_mobile' => __('number_change.msg.same_number')]);
            }

            // The new number must be free before a code is spent on it.
            if (MobileChange::inUse($mobile, $user)) {
                return back()->withInput()->withErrors(['new_mobile' => __('number_change.msg.in_use')]);
            }

            $request->session()->put(self::NEW_MOBILE, $mobile);
            $purpose = 'change_mobile_new';
        } else {
            $mobile = (string) $user->mobile;
            $purpose = 'change_mobile_old';
        }

        if ($error = Otp::send($purpose, $mobile, $request->ip())) {
            return back()->withInput()->with('error', $error);
        }

        return redirect()->route('account.mobile.edit')->withInput($request->except('password'))
            ->with('status', __('account_otp.sent', ['mobile' => Mobile::masked($mobile)]));
    }

    public function store(MobileChangeRequest $request): RedirectResponse
    {
        $user = $request->user();
        $new = (string) $request->input('new_mobile');
        $device = Devices::ensureCurrent($request);

        if ($request->oldSimInHand()) {
            $old = $user->mobile;

            if ($error = MobileChange::changeNow($user, $new, $device, $request->session()->getId())) {
                return back()->withInput($request->except('password'))->withErrors(['new_mobile' => $error]);
            }

            Otp::consume('change_mobile_old', $old);
            Otp::consume('change_mobile_new', $new);
            $request->session()->forget(self::NEW_MOBILE);

            return redirect()->route('account.mobile.edit')->with('status', __('number_change.msg.changed'));
        }

        $result = MobileChange::hold($user, $new, $device);

        if (is_string($result)) {
            return back()->withInput($request->except('password'))->withErrors(['new_mobile' => $result]);
        }

        Otp::consume('change_mobile_new', $new);
        $request->session()->forget(self::NEW_MOBILE);

        return redirect()->route('account.mobile.edit')
            ->with('status', __('number_change.msg.change_pending', ['date' => AccountDeletion::date($result->effective_at)]));
    }

    public function cancel(Request $request, AccountSecurityRequest $securityRequest): RedirectResponse
    {
        abort_unless($securityRequest->user_id === $request->user()->getKey(), 404);

        if (! MobileChange::cancel($securityRequest, $request->user())) {
            return redirect()->route('account.mobile.edit')->with('error', __('number_change.msg.nothing_open'));
        }

        return redirect()->route('account.mobile.edit')->with('status', __('number_change.msg.cancelled'));
    }
}
