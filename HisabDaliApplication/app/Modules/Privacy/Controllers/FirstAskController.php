<?php

namespace App\Modules\Privacy\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Site\RegisterRequest;
use App\Modules\AccountSecurity\Support\CodeSms;
use App\Modules\AccountSecurity\Support\Devices;
use App\Modules\AccountSecurity\Support\Mobile;
use App\Modules\Policies\Models\PolicyDocument;
use App\Modules\Privacy\Requests\FirstAskCodeRequest;
use App\Modules\Privacy\Requests\FirstAskRequest;
use App\Modules\Privacy\Support\Asking;
use App\Modules\Privacy\Support\Consents;
use App\Modules\Privacy\Support\GuardianFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * M26.04 "/account/before": what a person is asked before the account and the
 * panel open (middleware AskFirst). First the new texts and the age, then,
 * for somebody under 18, the guardian and the code. Written by hand (batch
 * 49). Nothing about the age is ever changed here once it is said; the way
 * back is the privacy page (ConsentController::cameOfAge).
 */
class FirstAskController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        $needs = Consents::needs($user);

        if ($needs === ['policies' => [], 'age' => false, 'guardian' => false]) {
            return $this->onward($request);
        }

        // The guardian agrees to both texts, also where the person did already.
        $types = $needs['guardian'] ? Consents::published() : $needs['policies'];
        $states = Consents::states($user);

        return view('privacy::ask.show', [
            'user' => $user,
            'needs' => $needs,
            'docs' => collect($types)->mapWithKeys(fn (string $t) => [$t => PolicyDocument::liveOf($t)])->filter()->all(),
            'agreed' => array_map(fn (array $s) => $s['state'] === 'outdated' ? $s['agreed_version'] : null, $states),
            'seen' => RegisterRequest::versions(),
            'canSend' => CodeSms::ready(),
            'mayWait' => Asking::mayWait($user),
        ]);
    }

    public function store(FirstAskRequest $request): RedirectResponse
    {
        $user = $request->user();
        $needs = $request->needs();
        $device = Devices::current($request);

        DB::transaction(function () use ($request, $user, $needs, $device) {
            if ($needs['age']) {
                Consents::sayAge($user, $request->saysMinor());
            }

            if ($needs['guardian']) {
                Consents::guardianAgrees($user, GuardianFields::of($request->validated()), 'web', $device, $request->ip());
            } elseif ($needs['policies'] !== [] && ! $request->saysMinor()) {
                Consents::agree($user, $needs['policies'], 'web', $device, $request->ip());
            }
        });

        // Under 18: the guardian is next, on the same page.
        return Consents::needs($user)['guardian']
            ? redirect()->route('account.ask.show')->with('status', __('consents.msg.guardian_next'))
            : $this->onward($request)->with('status', __('consents.ask.thanks'));
    }

    public function code(FirstAskCodeRequest $request): RedirectResponse
    {
        $user = $request->user();
        $mobile = (string) $request->validated('guardian_mobile');
        $to = redirect()->route('account.ask.show')->withInput($request->only([...GuardianFields::ALL, 'accept']));

        if ($error = Consents::sendGuardianCode($user->mobile, $mobile, $request->ip(), $user->name)) {
            return $to->withErrors(['guardian_mobile' => $error]);
        }

        return $to->with('status', __('consents.msg.guardian_code_sent', ['mobile' => Mobile::masked($mobile)]));
    }

    /** "এখন না": only for the guardian's code, and only while it may wait. */
    public function later(Request $request): RedirectResponse
    {
        if (! Asking::mayWait($request->user())) {
            return redirect()->route('account.ask.show');
        }

        Asking::settle($request->session(), $request->user(), 12 * 60);

        return $this->onward($request);
    }

    /** To the page the person was going to. */
    private function onward(Request $request): RedirectResponse
    {
        $next = $request->session()->pull(Asking::NEXT);
        $home = (string) url('/');

        // Our own pages only; it was written by AskFirst, not by the browser.
        return redirect()->to(is_string($next) && str_starts_with($next, $home) ? $next : route('account.home'));
    }
}
