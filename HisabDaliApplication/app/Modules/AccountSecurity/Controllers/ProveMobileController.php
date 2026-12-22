<?php

namespace App\Modules\AccountSecurity\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AccountSecurity\Support\CodeSms;
use App\Modules\AccountSecurity\Support\Mobile;
use App\Modules\AccountSecurity\Support\Otp;
use App\Support\Access\StaffAccounts;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M01.01 A person with an account proves that its mobile number is theirs
 * (/account/mobile/prove): accounts made before codes were real have a number
 * nobody checked. Needed for a personal ad (middleware mobile.proved) and to
 * take an invite. Added by hand (batch 19).
 */
class ProveMobileController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        if ($request->user()->mobile_verified_at !== null) {
            return redirect()->intended(route('account.home'));
        }

        return view('account_security::mobile.prove', [
            'mobile' => $request->user()->mobile, 'waiting' => Otp::waiting('prove_mobile', $request->user()->mobile), 'mode' => CodeSms::mode(),
        ]);
    }

    public function code(Request $request): RedirectResponse
    {
        abort_if($request->user()->mobile_verified_at !== null, 404);
        $error = Otp::send('prove_mobile', (string) $request->user()->mobile, $request->ip());

        return redirect()->route('mobile.prove')->with($error === null ? 'status' : 'error', $error ?? __('account_otp.sent', ['mobile' => Mobile::masked($request->user()->mobile)]));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->mobile_verified_at === null) {
            $code = BanglaInput::number($request->input('code'));

            if ($error = Otp::verify('prove_mobile', $user->mobile, is_scalar($code) ? $code : '')) {
                return redirect()->route('mobile.prove')->withErrors(['code' => $error]);
            }

            $user->forceFill(['mobile_verified_at' => now()])->save();
            StaffAccounts::linkInvites($user);
            Audit::record('core.account.mobile.proved', $user, summary: __('account_otp.audit.proved', ['last4' => Mobile::last4($user->mobile)], 'bn'), business: false);
        }

        return redirect()->intended(route('account.home'))->with('status', __('account_otp.proved'));
    }
}
