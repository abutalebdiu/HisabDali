<?php

namespace App\Modules\AccountSecurity\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\AccountSecurity\Models\DeletionRequest;
use App\Modules\AccountSecurity\Requests\DeletionCodeRequest;
use App\Modules\AccountSecurity\Requests\DeletionRequestRequest;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\AccountSecurity\Support\DeletionBlocked;
use App\Modules\AccountSecurity\Support\Mobile;
use App\Modules\AccountSecurity\Support\Otp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M01.05 Delete account: /account/delete. Written by hand.
 *
 * Signed in (PG-A68 on the website): the page lists what happens (own
 * businesses close, staff lose access, records the law needs are kept
 * without name or number, 30 days to cancel), warns an owner whose
 * businesses have other members (BR-M01.05-02, MSG-M01.05-06), then: code
 * to the account's number → code, reason, "মুছে ফেলুন" → request. An open
 * request shows its date and "বাতিল করুন".
 *
 * Signed out (public page PG-W22, FR-M01.05-03, the Google Play rule):
 * number → code → reason → confirm; the same request, channel web. Only a
 * signed-in session can cancel (FR-M01.05-04). After the code proves the
 * number the page may say that no account uses it (BR-M01.01-06).
 */
class AccountDeletionController extends Controller
{
    private const GUEST_MOBILE = 'account_deletion.mobile';

    public function show(Request $request): View
    {
        $user = $request->user();

        if ($user === null) {
            $mobile = $request->session()->get(self::GUEST_MOBILE);

            return view('account_security::deletion.show', [
                'user' => null,
                'open' => null,
                'owned' => collect(),
                'guestMobile' => $mobile ? Mobile::local($mobile) : null,
                'codeWaiting' => $mobile ? Otp::waiting('delete_account', $mobile) : false,
            ]);
        }

        return view('account_security::deletion.show', [
            'user' => $user,
            'open' => DeletionRequest::openFor($user),
            'whyNot' => AccountDeletion::whyNot($user),
            'owned' => AccountDeletion::ownedBusinesses($user),
            'guestMobile' => null,
            'codeWaiting' => Otp::waiting('delete_account', $user->mobile),
        ]);
    }

    public function code(DeletionCodeRequest $request): RedirectResponse
    {
        $mobile = $request->mobile();

        if ($request->user() === null) {
            $request->session()->put(self::GUEST_MOBILE, Mobile::normalize($mobile));
        }

        if ($error = Otp::send('delete_account', $mobile, $request->ip())) {
            return back()->withInput()->with('error', $error);
        }

        return redirect()->route('account.deletion.show')
            ->with('status', __('account_otp.sent', ['mobile' => Mobile::masked($mobile)]));
    }

    public function store(DeletionRequestRequest $request): RedirectResponse
    {
        $user = $request->user();
        $channel = 'web';

        if ($user === null) {
            $user = User::query()->where('mobile', Mobile::normalize($request->mobile()))->whereIn('status', ['active', 'locked', 'dormant'])->first();

            if ($user === null) {
                return back()->withInput($request->except('code'))->with('error', __('account_deletion.msg.no_account'));
            }

            $request->session()->forget(self::GUEST_MOBILE);
        }

        try {
            $deletion = AccountDeletion::request($user, $channel, $request->validated('reason'));
        } catch (DeletionBlocked $e) {
            return redirect()->route('account.deletion.show')->with('error', $e->getMessage());
        }

        $date = AccountDeletion::date($deletion->effective_at);

        return redirect()->route('account.deletion.show')->with('status', $request->user()
            ? __('account_deletion.msg.requested', ['date' => $date])
            : __('account_deletion.msg.requested_public', ['date' => $date]));
    }

    public function cancel(Request $request): RedirectResponse
    {
        $user = $request->user();
        $open = DeletionRequest::openFor($user);

        if ($open === null || ! AccountDeletion::cancel($open, $user)) {
            return redirect()->route('account.deletion.show')->with('error', __('account_deletion.msg.nothing_open'));
        }

        return redirect()->route('account.deletion.show')->with('status', __('account_deletion.msg.cancelled'));
    }
}
