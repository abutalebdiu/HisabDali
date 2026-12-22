<?php

namespace App\Modules\PaymentSecurity\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\OnlinePayments\Models\PaymentGateway;
use App\Modules\PaymentSecurity\Models\PaymentSecurityRun;
use App\Modules\PaymentSecurity\Models\PaymentSecuritySign;
use App\Modules\PaymentSecurity\Requests\SecuritySettingsRequest;
use App\Modules\PaymentSecurity\Requests\SignRequest;
use App\Modules\PaymentSecurity\Requests\WithdrawRequest;
use App\Modules\PaymentSecurity\Support\PaymentSecurity;
use App\Modules\PaymentSecurity\Support\PaymentSecurityException;
use App\Modules\PaymentSecurity\Support\SecuritySettings;
use App\Modules\SystemHealth\Support\StepUp;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * M26.09 /admin/payment_security: which payment company may take real money
 * and why not, the last test with how to put each finding right, the points
 * a person signs with a fresh authenticator code, and earlier tests. Added
 * by hand (batch 16).
 */
class PaymentSecurityController extends Controller
{
    public function index(): View
    {
        $scope = PaymentSecurity::scope();
        $points = [];

        foreach (PaymentSecurity::POINTS as $point => $about) {
            foreach ($about['each'] ? $scope->pluck('key')->all() : [null] as $gateway) {
                $sign = PaymentSecurity::sign($point, $gateway)?->load('signer');
                $points[] = ['point' => $point, 'gateway' => $gateway, 'must' => $about['must'], 'sign' => $sign, 'fresh' => PaymentSecurity::isFresh($sign)];
            }
        }

        return view('payment_security::admin.index', [
            'gateways' => $scope->map(fn (PaymentGateway $g) => ['gateway' => $g] + PaymentSecurity::stateOf($g->key)),
            'run' => PaymentSecurityRun::query()->with('runner')->orderByDesc('created_at')->orderByDesc('id')->first(),
            'runs' => PaymentSecurityRun::query()->with('runner')->orderByDesc('created_at')->orderByDesc('id')->paginate((int) SecuritySettings::get('per_page')),
            'points' => $points, 'settings' => SecuritySettings::all(),
        ]);
    }

    public function show(string $run): View
    {
        return view('payment_security::admin.show', ['run' => PaymentSecurityRun::query()->with('runner')->findOrFail($run)]);
    }

    public function run(): RedirectResponse
    {
        $run = PaymentSecurity::run('admin', (string) Auth::guard('admin')->id());

        return redirect()->route('admin.payment_security.index')->with($run->passed ? 'success' : 'error', __('payment_security.done.'.($run->passed ? 'passed' : 'failed'), ['count' => Display::number($run->failed)]));
    }

    public function sign(SignRequest $request): RedirectResponse
    {
        $data = $request->validated();

        return $this->withCode($request, function () use ($data) {
            PaymentSecurity::putSign($data['point'], $data['gateway'] ?? null, $data['done_on'], $data['note'], (string) Auth::guard('admin')->id());

            return 'signed';
        });
    }

    public function withdraw(WithdrawRequest $request, string $sign): RedirectResponse
    {
        try {
            PaymentSecurity::withdraw(PaymentSecuritySign::query()->findOrFail($sign), (string) $request->validated('withdraw_note'), (string) Auth::guard('admin')->id());
        } catch (PaymentSecurityException $e) {
            return redirect()->route('admin.payment_security.index')->withErrors(['point' => $e->userMessage()]);
        }

        return redirect()->route('admin.payment_security.index')->with('success', __('payment_security.done.withdrawn'));
    }

    public function settings(SecuritySettingsRequest $request): RedirectResponse
    {
        return $this->withCode($request, function () use ($request) {
            SecuritySettings::save(['valid_days' => (int) $request->validated('valid_days'), 'sign_days' => (int) $request->validated('sign_days')], (string) $request->validated('change_reason'));

            return 'settings';
        });
    }

    /** @param \Closure(): string $do */
    private function withCode(SignRequest|SecuritySettingsRequest $request, \Closure $do): RedirectResponse
    {
        $back = redirect()->route('admin.payment_security.index');

        if (! StepUp::verify(Auth::guard('admin')->user(), (string) $request->validated('code'))) {
            return $back->withErrors(['code' => __('system_health.restore_errors.step_up')])->withInput($request->except('code'));
        }

        try {
            return $back->with('success', __('payment_security.done.'.$do()));
        } catch (PaymentSecurityException $e) {
            return $back->withErrors(['point' => $e->userMessage()])->withInput($request->except('code'));
        }
    }
}
