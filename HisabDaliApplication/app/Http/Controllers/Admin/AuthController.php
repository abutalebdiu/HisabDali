<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AdminAccess;
use App\Http\Requests\Admin\AdminLoginRequest;
use App\Models\AdminMfa;
use App\Models\User;
use App\Support\Auth\Totp;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Admin sign-in (PG-D01, M24.01): mobile and password on the separate
 * "admin" guard, then an authenticator code (TOTP). The first time, the
 * admin links an authenticator app and gets 10 recovery codes, shown once.
 * 5 wrong passwords or codes block the account for 15 minutes; every
 * failure shows the same message (FR-M24.01-01 to -04).
 */
class AuthController extends Controller
{
    // Tries, block time and recovery codes: config/hisabdali.php, 'admin'.

    private const ENROL_SECRET = 'admin.enrol_secret';

    private const NEW_CODES = 'admin.recovery_codes';

    public function login(): View
    {
        return view('admin.auth.login');
    }

    public function loginStore(AdminLoginRequest $request): RedirectResponse
    {
        $key = 'admin-login|'.$request->input('mobile');
        $this->ensureNotBlocked($key);

        $ok = Auth::guard('admin')->attempt([
            'mobile' => $request->input('mobile'),
            'password' => $request->input('password'),
            'status' => 'active',
        ]);

        /** @var User|null $user */
        $user = Auth::guard('admin')->user();

        if (! $ok || ! $user?->isPlatformAdmin()) {
            Auth::guard('admin')->logout();
            RateLimiter::hit($key, config('hisabdali.admin.block_seconds'));

            throw ValidationException::withMessages(['mobile' => __('admin_auth.failed')]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->put(AdminAccess::SIGNED_IN_AT, time());
        $request->session()->forget(AdminAccess::MFA_AT);

        return redirect()->route('admin.mfa');
    }

    /** Step 2: enter the code, or link an authenticator the first time. */
    public function mfa(Request $request): View|RedirectResponse
    {
        if ($request->session()->has(AdminAccess::MFA_AT)) {
            return redirect()->route('admin.home');
        }

        $user = Auth::guard('admin')->user();
        $mfa = AdminMfa::find($user->getKey());

        if ($mfa?->confirmed_at) {
            return view('admin.auth.verify', ['user' => $user]);
        }

        $secret = $request->session()->get(self::ENROL_SECRET) ?? Totp::newSecret();
        $request->session()->put(self::ENROL_SECRET, $secret);

        return view('admin.auth.enrol', [
            'user' => $user,
            'secret' => Totp::grouped($secret),
            'uri' => Totp::uri($secret, $user->localMobile()),
        ]);
    }

    public function mfaStore(Request $request): RedirectResponse
    {
        $user = Auth::guard('admin')->user();
        $key = 'admin-mfa|'.$user->getKey();
        $this->ensureNotBlocked($key, $request);

        $code = trim((string) BanglaInput::digits((string) $request->input('code')));
        $request->validate(['code' => ['required', 'string', 'max:20']]);

        $mfa = AdminMfa::find($user->getKey());

        if ($mfa?->confirmed_at) {
            $ok = $this->checkCode($mfa, $code) || $this->useRecoveryCode($mfa, $code);
        } else {
            $ok = $this->enrol($request, $user, $code);
        }

        if (! $ok) {
            RateLimiter::hit($key, config('hisabdali.admin.block_seconds'));

            throw ValidationException::withMessages(['code' => __('admin_auth.failed')]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->put(AdminAccess::MFA_AT, time());
        $request->session()->put(AdminAccess::LAST_SEEN, time());
        $user->forceFill(['last_login_at' => now()])->save();

        if ($request->session()->has(self::NEW_CODES)) {
            return redirect()->route('admin.mfa.codes');
        }

        return redirect()->intended(route('admin.home'));
    }

    /** The 10 recovery codes, shown once right after linking the authenticator. */
    public function recoveryCodes(Request $request): View|RedirectResponse
    {
        $codes = $request->session()->pull(self::NEW_CODES);

        if (! $codes) {
            return redirect()->route('admin.home');
        }

        return view('admin.auth.codes', ['codes' => $codes]);
    }

    public function logout(Request $request): RedirectResponse
    {
        AdminAccess::signOut($request);

        return redirect()->route('admin.login')->with('success', __('admin_auth.signed_out'));
    }

    private function ensureNotBlocked(string $key, ?Request $request = null): void
    {
        if (! RateLimiter::tooManyAttempts($key, config('hisabdali.admin.max_tries'))) {
            return;
        }

        if ($request) {
            AdminAccess::signOut($request);
        }

        throw ValidationException::withMessages([
            $request ? 'code' : 'mobile' => __('admin_auth.blocked', ['minutes' => ceil(RateLimiter::availableIn($key) / 60)]),
        ]);
    }

    private function checkCode(AdminMfa $mfa, string $code): bool
    {
        $step = Totp::verify($mfa->secret, $code, $mfa->last_used_step);

        if ($step === null) {
            return false;
        }

        $mfa->forceFill(['last_used_step' => $step])->save();

        return true;
    }

    private function useRecoveryCode(AdminMfa $mfa, string $code): bool
    {
        $code = strtolower(preg_replace('/[^a-z0-9]/i', '', $code));
        $left = (array) $mfa->recovery_codes;

        foreach ($left as $i => $hash) {
            if (Hash::check($code, $hash)) {
                unset($left[$i]);
                $mfa->forceFill(['recovery_codes' => array_values($left)])->save();

                return true;
            }
        }

        return false;
    }

    /** First code from the new authenticator: save the secret and make the recovery codes. */
    private function enrol(Request $request, User $user, string $code): bool
    {
        $secret = (string) $request->session()->get(self::ENROL_SECRET);
        $step = $secret !== '' ? Totp::verify($secret, $code) : null;

        if ($step === null) {
            return false;
        }

        $codes = [];

        for ($i = 0; $i < config('hisabdali.admin.recovery_codes'); $i++) {
            $codes[] = strtolower(Str::random(4).'-'.Str::random(4));
        }

        AdminMfa::updateOrCreate(['user_id' => $user->getKey()], [
            'secret' => $secret,
            'confirmed_at' => now(),
            'last_used_step' => $step,
            'recovery_codes' => array_map(fn ($c) => Hash::make(str_replace('-', '', $c)), $codes),
        ]);

        $request->session()->forget(self::ENROL_SECRET);
        $request->session()->put(self::NEW_CODES, $codes);

        return true;
    }
}
