<?php

namespace App\Modules\DiagReferrers\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\DiagReferrers\Models\DiagReferral;
use App\Modules\DiagReferrers\Models\DiagReferralGate;
use App\Modules\DiagReferrers\Requests\ReferralGateRequest;
use App\Modules\DiagReferrers\Support\ReferralException;
use App\Modules\DiagReferrers\Support\ReferralGate;
use App\Modules\DiagReferrers\Support\ReferralGates;
use App\Support\Access\Access;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** M77.03 /admin/referral_fees: the lawyer's opinion without which no centre reckons money for a referring doctor. How many centres did, never which, for whom or how much. The way of ChamberPatients\Controllers\PatientGateController. Added by hand (batch 45). */
class ReferralGateController extends Controller
{
    public function index(): View
    {
        return view('diag_referrers::admin.index', [
            'gate' => ReferralGate::row(), 'past' => DiagReferralGate::query()->whereNotNull('shut_at')->with(['opener:id,name', 'shutter:id,name'])->latest()->limit(20)->get(),
            'centres' => DiagReferral::query()->withoutGlobalScope('business')->where('state', DiagReferral::OWED)->distinct()->count('business_id'), 'today' => CarbonImmutable::now('Asia/Dhaka')->toDateString(), 'may' => Access::allows('admin.referral_fee.update'),
        ]);
    }

    public function open(ReferralGateRequest $request): RedirectResponse
    {
        return $this->trying(fn () => ReferralGates::open($request->validated(), self::admin()), 'opened');
    }

    public function shut(Request $request, string $gate): RedirectResponse
    {
        $row = DiagReferralGate::query()->findOrFail($gate);
        $reason = $request->validate(['reason' => ['required', ...FieldRules::shortText(500), 'min:5']], attributes: ['reason' => __('diag_referral_gates.fields.reason')])['reason'];

        return $this->trying(fn () => ReferralGates::shut($row, $reason, self::admin()), 'shut');
    }

    private static function admin(): User
    {
        $user = Auth::guard('admin')->user();
        assert($user instanceof User);

        return $user;
    }

    /** @param Closure(): DiagReferralGate $do */
    private function trying(Closure $do, string $done): RedirectResponse
    {
        $to = redirect()->route('admin.referral_fees.index');

        try {
            $do();
        } catch (ReferralException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        }

        return $to->with('success', __('diag_referral_gates.done.'.$done));
    }
}
