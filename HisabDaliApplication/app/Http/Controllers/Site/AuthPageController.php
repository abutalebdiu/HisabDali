<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Requests\Site\LoginRequest;
use App\Http\Requests\Site\RegisterRequest;
use App\Http\Requests\Site\ResetPasswordRequest;
use App\Http\Requests\Site\SetupRequest;
use App\Support\Site\BusinessGuide;
use App\Support\Site\SampleAccount;
use App\Support\Site\SiteContent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Log in, sign up (3 steps) and forgot password (PG-W01, PG-W02 first setup,
 * PG-W24). MS1a sample: each form checks its fields and moves to the next
 * screen so the whole journey can be walked, but no account, OTP, session or
 * business is made. A flag in the session ("site.signed_in") only switches
 * the menus to "my account". The real logic comes with M01 and M31.02.
 */
class AuthPageController extends Controller
{
    public const SIGNED_IN = 'site.signed_in';

    public const SIGNUP = 'site.signup';

    public const SETUP = 'site.setup';

    public function login(): View
    {
        return view('site.auth.login');
    }

    public function loginStore(LoginRequest $request): RedirectResponse
    {
        $request->session()->put(self::SIGNED_IN, true);

        return redirect()->intended(route('account.home'))->with('status', __('account.notice.logged_in'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget([self::SIGNED_IN, self::SIGNUP, self::SETUP]);

        return redirect()->route('home')->with('status', __('account.notice.logged_out'));
    }

    /** Sign-up; ?type= and ?plan= come from a business type page or the pricing page. */
    public function register(Request $request): View
    {
        $type = SiteContent::businessTypes();
        $code = (string) $request->query('type', '');
        $chosen = null;
        foreach ($type as $t) {
            if ($t['code'] === $code) {
                $chosen = $t;
            }
        }
        $plans = __('site.pricing.tiers');
        $plan = is_numeric($request->query('plan')) && isset($plans[(int) $request->query('plan')]) ? (int) $request->query('plan') : null;

        return view('site.auth.register', ['chosenType' => $chosen, 'plan' => $plan, 'planName' => $plan !== null ? $plans[$plan]['name'] : null]);
    }

    /** Step 1 and 2 checked: keep name, place, type and plan for step 3 (no password is kept). */
    public function registerStore(RegisterRequest $request): RedirectResponse
    {
        $request->session()->put(self::SIGNUP, $request->safe()->only(['name', 'mobile', 'district', 'upazila', 'type', 'plan']));
        $request->session()->put(self::SIGNED_IN, true);
        // Location is taken once (M03.10): the shop, ads and services start from it.
        $request->session()->put('shop.location', $request->input('district'));
        $request->session()->put('shop.upazila', $request->input('upazila'));

        return redirect()->route('register.setup', array_filter(['type' => $request->input('type')]));
    }

    /** Step 3 "শুরু করুন": what to do first, with the business type picker (PG-W02). */
    public function setup(Request $request): View
    {
        $signup = $request->session()->get(self::SIGNUP, []);
        $selected = old('type', $request->query('type', $signup['type'] ?? null));
        $preview = is_string($selected) ? BusinessGuide::find($selected) : null;

        return view('site.auth.setup', [
            'signup' => $signup,
            'person' => SampleAccount::person($signup),
            'groups' => BusinessGuide::groups(),
            'types' => BusinessGuide::all(),
            'selected' => $preview ? $selected : null,
            'preview' => $preview,
            'choice' => old('choice', $preview ? 'business' : null),
        ]);
    }

    public function setupStore(SetupRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $request->session()->put(self::SETUP, $data);
        $request->session()->put(self::SIGNED_IN, true);

        return match ($data['choice']) {
            'shop' => redirect()->route('shop.index')->with('status', __('account.notice.shop_ready')),
            'invite' => redirect()->route('account.home')->with('status', __('account.notice.invite_sent')),
            default => redirect()->route('panel.home')->with('success', __('account.notice.business_ready', ['name' => $data['business_name']])),
        };
    }

    public function forgotPassword(): View
    {
        return view('site.auth.forgot-password');
    }

    public function forgotStore(ResetPasswordRequest $request): RedirectResponse
    {
        return redirect()->route('login')->with('status', __('account.notice.password_changed'));
    }
}
