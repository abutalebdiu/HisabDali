<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Requests\Site\LoginRequest;
use App\Http\Requests\Site\RegisterRequest;
use App\Http\Requests\Site\ResetPasswordRequest;
use App\Http\Requests\Site\SetupRequest;
use App\Models\User;
use App\Support\Access\CurrentBusiness;
use App\Support\Access\StaffAccounts;
use App\Support\Business\BusinessSetup;
use App\Support\Site\BusinessGuide;
use App\Support\Site\SampleAccount;
use App\Support\Site\SiteContent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Log in, sign up (3 steps) and forgot password (PG-W01, PG-W02 first setup,
 * PG-W24). Accounts are real: sign-up makes the user, log in checks mobile
 * and password, and "start a business" makes the business with its roles
 * and modules (BusinessSetup). Still samples in MS1a: the OTP (any 6 digits
 * pass, so mobile_verified_at stays empty), joining by invite code, and
 * forgot password.
 */
class AuthPageController extends Controller
{
    // Wrong tries per number and address before a 15-minute wait: config('hisabdali.auth.site_max_tries') (OI-32).

    public const SIGNUP = 'site.signup';

    public const SETUP = 'site.setup';

    public function login(): View
    {
        return view('site.auth.login');
    }

    public function loginStore(LoginRequest $request): RedirectResponse
    {
        $key = 'login|'.$request->input('mobile').'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, config('hisabdali.auth.site_max_tries'))) {
            throw ValidationException::withMessages(['mobile' => __('account.errors.too_many', ['minutes' => ceil(RateLimiter::availableIn($key) / 60)])]);
        }

        $credentials = ['mobile' => $request->input('mobile'), 'password' => $request->input('password'), 'status' => 'active'];

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($key, 15 * 60);

            // One message for a wrong number and a wrong password, so the form never tells who has an account.
            throw ValidationException::withMessages(['mobile' => __('account.errors.login_failed')]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        Auth::user()->forceFill(['last_login_at' => now()])->save();

        // A temporary password from the owner is changed before anything else (BN-08).
        if (Auth::user()->must_change_password) {
            return redirect()->route('password.change');
        }

        return redirect()->intended(route('account.home'))->with('status', __('account.notice.logged_in'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->forget([self::SIGNUP, self::SETUP, CurrentBusiness::SESSION_KEY]);
        $request->session()->regenerateToken();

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

    /** Step 1 and 2: make the account and sign in, keep type and plan for step 3. */
    public function registerStore(RegisterRequest $request): RedirectResponse
    {
        $fields = $request->safe()->only(['name', 'mobile', 'district', 'upazila', 'password']) + ['locale' => app()->getLocale()];
        // The OTP is a sample in MS1a, so the number is not marked verified yet (M01.01).
        // Once it is real, a verified number may take over an account its owner-to-be's
        // shop made with a temporary password (BN-08, RegisterRequest lets that through).
        $claim = User::query()->where('mobile', $fields['mobile'])->first();

        if ($claim !== null && ! ($claim->isClaimable() && $this->otpVerified($request))) {
            throw ValidationException::withMessages(['mobile' => __('account.errors.mobile_taken')]);
        }

        if ($claim !== null) {
            $claim->forceFill($fields + ['must_change_password' => false, 'mobile_verified_at' => now()])->save();
            $user = $claim;
        } else {
            $user = User::create($fields);
        }

        // Invites already waiting for this number are tied to the new account; with a
        // verified number they join at once, otherwise they wait for "যোগ দিন" (BN-08).
        StaffAccounts::linkInvites($user);

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put(self::SIGNUP, $request->safe()->only(['name', 'mobile', 'district', 'upazila', 'type', 'plan']));
        // Location is taken once (M03.10): the shop, ads and services start from it.
        $request->session()->put('shop.location', $request->input('district'));
        $request->session()->put('shop.upazila', $request->input('upazila'));

        return redirect()->route('register.setup', array_filter(['type' => $request->input('type')]));
    }

    /** Step 3 "শুরু করুন": what to do first, with the business type picker (PG-W02). */
    public function setup(Request $request): View
    {
        $user = $request->user();
        $signup = $request->session()->get(self::SIGNUP, []) + ($user ? ['name' => $user->name, 'mobile' => $user->localMobile(), 'district' => $user->district, 'upazila' => $user->upazila] : []);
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

        if ($data['choice'] === 'business') {
            $business = BusinessSetup::create($request->user(), [
                'name' => $data['business_name'],
                'type' => $data['type'],
                'district' => $data['business_district'],
                'upazila' => $data['business_upazila'],
                'lat' => $data['lat'] ?? null,
                'lng' => $data['lng'] ?? null,
            ]);
            $request->session()->put(CurrentBusiness::SESSION_KEY, $business->getKey());
        }

        return match ($data['choice']) {
            'shop' => redirect()->route('shop.index')->with('status', __('account.notice.shop_ready')),
            'invite' => redirect()->route('account.home')->with('status', __('account.notice.invite_sent')),
            default => redirect()->route('panel.home')->with('success', __('account.notice.business_ready', ['name' => $data['business_name']])),
        };
    }

    /** First log in with a temporary password: pick your own (BN-08). */
    public function changePassword(Request $request): View|RedirectResponse
    {
        if (! $request->user()->must_change_password) {
            return redirect()->route('account.home');
        }

        return view('site.auth.change-password');
    }

    public function changePasswordStore(Request $request): RedirectResponse
    {
        $user = $request->user();

        $request->validate([
            'password' => ['required', 'string', 'min:8', 'max:64', 'confirmed', function ($attribute, $value, $fail) use ($user) {
                if (Hash::check($value, $user->password)) {
                    $fail(__('site.auth.change_same'));
                }
            }],
        ], [], ['password' => __('site.auth.new_password')]);

        $user->forceFill(['password' => $request->input('password'), 'must_change_password' => false])->save();
        $request->session()->regenerate();

        return redirect()->route($user->activeMemberships()->exists() ? 'panel.home' : 'account.home')
            ->with('success', __('site.auth.change_done'));
    }

    /**
     * True when the sign-up's OTP really proved the number. Always false in
     * MS1a, where the OTP is a sample, so no account is taken over yet.
     */
    private function otpVerified(Request $request): bool
    {
        return false;
    }

    public function forgotPassword(): View
    {
        return view('site.auth.forgot-password');
    }

    public function forgotStore(ResetPasswordRequest $request): RedirectResponse
    {
        // M26.05 (batch 18): the code is not checked and nothing is changed here yet, so the page must not say that it was.
        return redirect()->route('password.request')->withInput($request->only('mobile'))->withErrors(['mobile' => __('launch_review.reset_off')]);
    }
}
