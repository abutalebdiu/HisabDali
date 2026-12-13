<?php

namespace App\Modules\Privacy\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AccountSecurity\Models\DeletionRequest;
use App\Modules\AccountSecurity\Support\Devices;
use App\Modules\AccountSecurity\Support\Mobile;
use App\Modules\AccountSecurity\Support\Otp;
use App\Modules\Policies\Models\PolicyDocument;
use App\Modules\Privacy\Models\Consent;
use App\Modules\Privacy\Models\DataRequest;
use App\Modules\Privacy\Requests\AgreeRequest;
use App\Modules\Privacy\Requests\GuardianCodeRequest;
use App\Modules\Privacy\Requests\OptionalConsentRequest;
use App\Modules\Privacy\Support\Consents;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M26.04 "আমার সম্মতি": /account/consents (PG-A68 → "গোপনীয়তা" on the
 * website). Written by hand. Shows each consent with its state and the
 * version agreed to; asks again for terms or privacy when a new version
 * needs agreement (MSG-M26.04-03); switches AI entry and offers on or off
 * (a minor needs the guardian's code to switch on); lists the person's
 * data requests with a form for a new one; links to delete the account.
 */
class ConsentController extends Controller
{
    private const GUARDIAN = 'privacy.guardian';

    public function index(Request $request): View
    {
        $user = $request->user();
        $states = Consents::states($user);
        $policies = collect(Consent::REQUIRED)->mapWithKeys(fn ($t) => [$t => PolicyDocument::liveOf($t)]);
        $guardian = self::guardian($request);

        return view('privacy::consents.index', [
            'user' => $user,
            'states' => $states,
            'pending' => Consents::pendingRequired($user),
            'policies' => $policies,
            'guardian' => $guardian,
            'guardianMasked' => $guardian ? Mobile::masked($guardian['mobile']) : null,
            'guardianWaiting' => $guardian ? Otp::waiting('guardian_consent', $guardian['mobile']) : false,
            'requests' => DataRequest::query()->where('user_id', $user->getKey())->latest()->limit(10)->get(),
            'deletion' => DeletionRequest::openFor($user),
        ]);
    }

    public function agree(AgreeRequest $request): RedirectResponse
    {
        $user = $request->user();
        $types = Consents::pendingRequired($user);

        if ($types === []) {
            return redirect()->route('account.consents.index')->with('status', __('consents.msg.nothing_to_agree'));
        }

        Consents::agree($user, $types, 'web', Devices::current($request), $request->ip());

        return redirect()->route('account.consents.index')->with('status', __('consents.msg.agreed'));
    }

    public function optional(OptionalConsentRequest $request): RedirectResponse
    {
        $guardian = $request->needsGuardian() ? self::guardian($request) : null;

        $message = Consents::setOptional(
            $request->user(),
            (string) $request->input('type'),
            $request->turnOn(),
            'web',
            Devices::current($request),
            $request->ip(),
            $guardian,
        );

        if ($guardian !== null) {
            $request->session()->forget(self::GUARDIAN);
        }

        return redirect()->route('account.consents.index')->with('status', $message);
    }

    public function guardianCode(GuardianCodeRequest $request): RedirectResponse
    {
        $user = $request->user();

        if ($request->boolean('new_guardian')) {
            $guardian = [
                'name' => (string) $request->input('guardian_name'),
                'mobile' => (string) $request->input('guardian_mobile'),
                'relation' => (string) $request->input('guardian_relation'),
            ];
        } else {
            $guardian = Consents::guardianOnRecord($user);
        }

        if ($guardian === null) {
            return back()->withInput()->with('error', __('consents.msg.guardian_needed'));
        }

        if ($error = Consents::sendGuardianCode($user->mobile, $guardian['mobile'], $request->ip())) {
            return back()->withInput()->withErrors(['guardian_mobile' => $error]);
        }

        $request->session()->put(self::GUARDIAN, $guardian);

        return redirect()->route('account.consents.index')
            ->with('status', __('consents.msg.guardian_code_sent', ['mobile' => Mobile::masked($guardian['mobile'])]));
    }

    /** The guardian a code was just sent to, else the one on record. */
    public static function guardian(Request $request): ?array
    {
        $pending = $request->session()->get(self::GUARDIAN);

        if (is_array($pending) && isset($pending['mobile'], $pending['name'], $pending['relation'])) {
            return $pending;
        }

        return $request->user() ? Consents::guardianOnRecord($request->user()) : null;
    }
}
