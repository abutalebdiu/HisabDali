<?php

namespace App\Modules\LaundryClaims\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\LaundryBills\Controllers\SaysNo;
use App\Modules\LaundryClaims\Models\LaundryClaim;
use App\Modules\LaundryClaims\Models\LaundryClaimPayment;
use App\Modules\LaundryClaims\Requests\ClaimDecisionRequest;
use App\Modules\LaundryClaims\Requests\ClaimRulesRequest;
use App\Modules\LaundryClaims\Support\ClaimRules;
use App\Modules\LaundryClaims\Support\Claims;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Requests\VoucherReverseRequest;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M43.05 What is decided about a claim (service.laundry.claim.manage): agreed, paid, refused, found again; and the laundry's own rule. Added by hand (batch 27). */
class LaundryClaimDecisionController extends Controller
{
    use SaysNo;

    public function rules(): View
    {
        return view('laundry_claims::rules', ['rule' => ClaimRules::of(CurrentBusiness::get()), 'rows' => (int) LaundrySettings::get('claim_ages_max')]);
    }

    public function saveRules(ClaimRulesRequest $request): RedirectResponse
    {
        $times = $request->validated('times');
        ClaimRules::save(CurrentBusiness::get(), filled($times) ? (int) $times : null, $request->ages());

        return redirect()->route('panel.laundry_claims.rules')->with('success', __('laundry_claims.done.rules'));
    }

    public function agree(ClaimDecisionRequest $request, LaundryClaim $claim): RedirectResponse
    {
        return $this->done($claim, 'agreed', fn (string $by) => Claims::agree($claim, $request->agreed(), $request->boolean('let_off'), $by));
    }

    public function pay(ClaimDecisionRequest $request, LaundryClaim $claim): RedirectResponse
    {
        return $this->done($claim, 'paid', function (string $by) use ($request, $claim) {
            $payment = Claims::pay($claim, $request->payment(), $by);

            return ['sum' => Money::show($payment->money_paisa + $payment->credit_paisa)];
        });
    }

    public function refuse(VoucherReverseRequest $request, LaundryClaim $claim): RedirectResponse
    {
        return $this->done($claim, 'refused', fn (string $by) => Claims::refuse($claim, (string) $request->validated('reason'), $by));
    }

    public function found(Request $request, LaundryClaim $claim): RedirectResponse
    {
        // "The money comes back" takes vouchers back (batch 28).
        if ($request->boolean('back') && $claim->paid() > 0 && ($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->done($claim, 'found', fn (string $by) => Claims::found($claim, $request->boolean('back'), $by));
    }

    public function reopen(LaundryClaim $claim): RedirectResponse
    {
        return $this->done($claim, 'reopened', fn (string $by) => Claims::reopen($claim, $by));
    }

    public function takeBack(VoucherReverseRequest $request, LaundryClaimPayment $payment): RedirectResponse
    {
        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->done($payment->claim, 'taken_back', fn (string $by) => Claims::takeBack($payment, (string) $request->validated('reason'), $by));
    }

    private function done(LaundryClaim $claim, string $what, Closure $do): RedirectResponse
    {
        return $this->trying(function () use ($claim, $what, $do) {
            $values = $do((string) auth()->id());

            return redirect()->route('panel.laundry_claims.show', $claim)->with('success', __('laundry_claims.done.'.$what, ['no' => $claim->number()] + (is_array($values) ? $values : [])));
        });
    }
}
