<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Requests\Site\GuardianCodeAtSignUpRequest;
use App\Http\Requests\Site\LoginRequest;
use App\Http\Requests\Site\RegisterRequest;
use App\Http\Requests\Site\ResetPasswordRequest;
use App\Http\Requests\Site\SetupRequest;
use App\Models\User;
use App\Modules\AccountSecurity\Requests\CodeRequest;
use App\Modules\AccountSecurity\Support\CodeSms;
use App\Modules\AccountSecurity\Support\Devices;
use App\Modules\AccountSecurity\Support\Mobile;
use App\Modules\AccountSecurity\Support\Otp;
use App\Modules\AccountSecurity\Support\PasswordReset;
use App\Modules\AccountSecurity\Support\PasswordRule;
use App\Modules\BusinessTypes\Support\BusinessTypeCatalog;
use App\Modules\Privacy\Support\Consents;
use App\Modules\Privacy\Support\GuardianFields;
use App\Modules\ServiceBookings\Support\KeptBooking;
use App\Support\Access\CurrentBusiness;
use App\Support\Access\StaffAccounts;
use App\Support\Business\BusinessSetup;
use App\Support\Site\BusinessGuide;
use App\Support\Site\SampleAccount;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Log in, sign up (3 steps) and forgot password (PG-W01, PG-W02 first setup,
 * PG-W24). Accounts are real: sign-up makes the user, log in checks mobile
 * and password, and "start a business" makes the business with its roles
 * and modules (BusinessSetup). Since batch 19 the code is real: it goes by
 * SMS (AccountSecurity Otp), an account opens only with the right one, and a
 * forgotten password is set again with one (PasswordReset). Whether a number
 * has an account is told only to somebody who typed its code (SEC-05).
 */
class AuthPageController extends Controller
{
    // Wrong tries per number and address before a 15-minute wait: config('hisabdali.auth.site_max_tries') (OI-32).

    public const SIGNUP = 'site.signup';

    public const SETUP = 'site.setup';

    /** What stays in the sign-up form while a code is sent; never a password. */
    private const KEPT = ['mobile', 'name', 'district', 'upazila', 'type', 'plan', 'consent', 'is_minor', ...GuardianFields::ALL];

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
        $code = $request->query('type');
        $chosen = is_string($code) && BusinessTypeCatalog::isOpen($code) ? BusinessTypeCatalog::guide($code) : null;
        $plans = __('site.pricing.tiers');
        $plan = is_numeric($request->query('plan')) && isset($plans[(int) $request->query('plan')]) ? (int) $request->query('plan') : null;

        return view('site.auth.register', ['chosenType' => $chosen, 'plan' => $plan, 'planName' => $plan !== null ? $plans[$plan]['name'] : null, 'mode' => CodeSms::mode()]);
    }

    /** "OTP পাঠান" on the sign-up page: what was typed so far stays in the form, passwords never do. */
    public function registerCode(CodeRequest $request): RedirectResponse
    {
        return $this->sendCode($request, 'sign_up', 'register', [...self::KEPT, 'guardian_otp']);
    }

    /** "অভিভাবকের নম্বরে কোড পাঠান" for somebody under 18 (M26.04, batch 49); what was typed stays here too. */
    public function registerGuardianCode(GuardianCodeAtSignUpRequest $request): RedirectResponse
    {
        $mobile = (string) $request->validated('guardian_mobile');
        $to = redirect()->route('register', array_filter($request->only(['type', 'plan']), fn ($v) => is_string($v) && $v !== ''))->withInput($request->only([...self::KEPT, 'otp']));

        if ($error = Consents::sendGuardianCode($request->validated('mobile'), $mobile, $request->ip(), $request->validated('name'))) {
            return $to->withErrors(['guardian_mobile' => $error]);
        }

        return $to->with('status', __('consents.msg.guardian_code_sent', ['mobile' => Mobile::masked($mobile)]));
    }

    /** Step 1 and 2: make the account and sign in, keep type and plan for step 3. RegisterRequest has checked the code. */
    public function registerStore(RegisterRequest $request): RedirectResponse
    {
        $fields = $request->safe()->only(['name', 'mobile', 'district', 'upazila', 'password']) + ['locale' => app()->getLocale()];
        $taken = fn () => ValidationException::withMessages(['mobile' => __('account.errors.mobile_taken')]);

        try {
            $user = DB::transaction(function () use ($fields, $request, $taken) {
                // The number is proved, so it may take over an account its owner-to-be's
                // shop made with a temporary password (BN-08); any other account stays.
                $user = User::query()->where('mobile', $fields['mobile'])->lockForUpdate()->first();

                if ($user !== null && ! $user->isClaimable()) {
                    throw $taken();
                }

                if ($user !== null) {
                    Devices::signOutOthers($user, null, 'others', audit: false);
                }

                $user = $user ?? new User;
                $user->fill($fields)->forceFill(['must_change_password' => false, 'mobile_verified_at' => now()])->save();
                // The box was ticked: kept with the version of each text that is published, with the age and the guardian (FR-M01.01-05, M26.04).
                Consents::recordRegistration($user, 'web', $request->isMinor(), $request->isMinor() ? GuardianFields::of($request->validated()) : null, null, $request->ip());

                // Invites already waiting for this number join at once (BN-08).
                StaffAccounts::linkInvites($user);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw $taken();
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put(self::SIGNUP, $request->safe()->only(['name', 'mobile', 'district', 'upazila', 'type', 'plan']));
        // Location is taken once (M03.10): the shop, ads and services start from it.
        $request->session()->put('shop.location', $request->input('district'));
        $request->session()->put('shop.upazila', $request->input('upazila'));

        // Batch 22 (M81.04): somebody who was booking a service goes on with that; a shop can be opened from the account page.
        if (($booking = KeptBooking::url($request)) !== null) {
            return redirect()->to($booking);
        }

        return redirect()->route('register.setup', array_filter(['type' => $request->input('type')]));
    }

    /** Step 3 "শুরু করুন": what to do first, with the business type picker (PG-W02). */
    public function setup(Request $request): View
    {
        $user = $request->user();
        $signup = $request->session()->get(self::SIGNUP, []) + ($user ? ['name' => $user->name, 'mobile' => $user->localMobile(), 'district' => $user->district, 'upazila' => $user->upazila] : []);
        $selected = old('type', $request->query('type', $signup['type'] ?? null));
        $preview = is_string($selected) && BusinessTypeCatalog::isOpen($selected) ? BusinessTypeCatalog::guide($selected) : null;

        return view('site.auth.setup', [
            'signup' => $signup,
            'person' => SampleAccount::person($signup),
            'groups' => BusinessGuide::groups(),
            'types' => BusinessTypeCatalog::guides(),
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
            'password' => [...PasswordRule::rules($user->mobile), function ($attribute, $value, $fail) use ($user) {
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

    public function forgotPassword(): View
    {
        return view('site.auth.forgot-password', ['mode' => CodeSms::mode()]);
    }

    /** The code for a forgotten password. The answer is the same with and without an account (FR-M01.01-02). */
    public function forgotCode(CodeRequest $request): RedirectResponse
    {
        return $this->sendCode($request, 'password_reset', 'password.request', ['mobile']);
    }

    /** ResetPasswordRequest has checked the code. */
    public function forgotStore(ResetPasswordRequest $request): RedirectResponse
    {
        $mobile = (string) $request->validated('mobile');

        if ($error = PasswordReset::run($mobile, (string) $request->validated('password'))) {
            return redirect()->route('password.request')->withInput($request->only('mobile'))->withErrors(['mobile' => $error]);
        }

        RateLimiter::clear('login|'.$mobile.'|'.$request->ip());

        return redirect()->route('login')->withInput($request->only('mobile'))->with('status', __('account_otp.reset_done'));
    }

    /** @param list<string> $keep */
    private function sendCode(CodeRequest $request, string $purpose, string $back, array $keep): RedirectResponse
    {
        $mobile = (string) $request->validated('mobile');
        $to = redirect()->route($back, array_filter($request->only(['type', 'plan']), fn ($v) => is_string($v) && $v !== ''))->withInput($request->only($keep));

        if ($error = Otp::send($purpose, $mobile, $request->ip())) {
            return $to->withErrors(['mobile' => $error]);
        }

        return $to->with('status', __('account_otp.sent', ['mobile' => Mobile::masked($mobile)]));
    }
}
