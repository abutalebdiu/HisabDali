<?php

namespace App\Modules\NumberChange\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AccountSecurity\Support\Mobile;
use App\Modules\AccountSecurity\Support\Otp;
use App\Modules\NumberChange\Requests\RecoveryCodeRequest;
use App\Modules\NumberChange\Requests\RecoveryPasswordRequest;
use App\Modules\NumberChange\Requests\RecoveryRequest;
use App\Modules\NumberChange\Requests\ReleaseRequest;
use App\Modules\NumberChange\Support\MobileChange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M01.06 Public help page: /account-recovery. Written by hand. Three tabs:
 *  - recover: "পুরনো সিম নেই, পাসওয়ার্ডও মনে নেই" → old number, new
 *    number + code, identity answers, note → admin review; always the same
 *    answer (MSG-M01.06-05), so the page does not tell whether an account
 *    uses the old number;
 *  - release: "আমার নম্বরে অন্য কারো পুরনো অ্যাকাউন্ট" → number + code →
 *    review only for a dormant account (MSG-M01.06-07 otherwise);
 *  - password: after approval, a fresh code to the new number and a new
 *    password within 7 days (MSG-M01.06-06).
 */
class RecoveryController extends Controller
{
    public const TABS = ['recover', 'release', 'password'];

    private const MOBILE = 'number_change.recovery_mobile.';

    public function show(Request $request): View
    {
        $tab = in_array($request->query('show'), self::TABS, true) ? $request->query('show') : 'recover';
        $mobiles = [];
        $waiting = [];

        foreach (RecoveryCodeRequest::PURPOSES as $for => $purpose) {
            $mobile = $request->session()->get(self::MOBILE.$for);
            $mobiles[$for] = $mobile ? Mobile::local($mobile) : null;
            $waiting[$for] = $mobile ? Otp::waiting($purpose, $mobile) : false;
        }

        return view('number_change::recovery.show', [
            'tab' => $tab,
            'mobiles' => $mobiles,
            'waiting' => $waiting,
            'validDays' => (int) config('hisabdali.number_change.recovery_valid_days', 7),
        ]);
    }

    public function code(RecoveryCodeRequest $request): RedirectResponse
    {
        $for = (string) $request->input('for');
        $mobile = (string) $request->input('mobile');
        $request->session()->put(self::MOBILE.$for, $mobile);

        if ($error = Otp::send($request->purpose(), $mobile, $request->ip())) {
            return back()->withInput()->with('error', $error);
        }

        return redirect()->route('account_recovery.show', ['show' => $for])->withInput()
            ->with('status', __('account_otp.sent', ['mobile' => Mobile::masked($mobile)]));
    }

    public function recover(RecoveryRequest $request): RedirectResponse
    {
        $error = MobileChange::recover(
            (string) $request->input('account_mobile'),
            (string) $request->input('new_mobile'),
            (array) $request->input('answers', []),
            $request->input('claim_note'),
        );

        if ($error !== null) {
            return back()->withInput()->withErrors(['new_mobile' => $error]);
        }

        $request->session()->forget(self::MOBILE.'recover');

        return redirect()->route('account_recovery.show', ['show' => 'recover'])->with('status', __('number_change.msg.request_received'));
    }

    public function release(ReleaseRequest $request): RedirectResponse
    {
        $result = MobileChange::release((string) $request->input('mobile'), $request->input('claim_note'));

        if (is_string($result)) {
            return redirect()->route('account_recovery.show', ['show' => 'release'])->withInput()->with('error', $result);
        }

        $request->session()->forget(self::MOBILE.'release');

        return redirect()->route('account_recovery.show', ['show' => 'release'])->with('status', __('number_change.msg.request_received'));
    }

    public function password(RecoveryPasswordRequest $request): RedirectResponse
    {
        if ($error = MobileChange::finishRecovery((string) $request->input('mobile'), (string) $request->input('password'))) {
            return redirect()->route('account_recovery.show', ['show' => 'password'])->withInput($request->except('password', 'password_confirmation'))->with('error', $error);
        }

        $request->session()->forget(self::MOBILE.'password');

        return redirect()->route('login')->with('status', __('number_change.msg.recovered'));
    }
}
