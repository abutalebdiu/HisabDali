<?php

namespace App\Modules\BigListings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BigListings\Models\BigListingFee;
use App\Modules\BigListings\Requests\BigFeeDecisionRequest;
use App\Modules\BigListings\Support\BigFees;
use App\Modules\BigListings\Support\BigListingException;
use App\Modules\BigListings\Support\BigSettings;
use App\Modules\BigListings\Support\BigTerms;
use App\Modules\Ledger\Support\Money;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M15.14 The check of listing fees (admin): the queue, one payment, approve or refuse. Added by hand (batch 17), like SellerPaymentController. */
class BigListingFeeController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $tab = in_array($request->query('show'), BigListingFee::STATES, true) ? (string) $request->query('show') : BigListingFee::PENDING;
        $counts = BigListingFee::query()->toBase()->selectRaw('state, count(*) as n')->groupBy('state')->pluck('n', 'state');

        return view('big_listings::admin.fees', [
            'fees' => BigListingFee::query()->with(['business', 'big.listing'])->where('state', $tab)->search($search)
                ->orderBy('created_at', $tab === BigListingFee::PENDING ? 'asc' : 'desc')->paginate((int) BigSettings::get('per_page'))->withQueryString(),
            'tab' => $tab,
            'search' => $search,
            'counts' => collect(BigListingFee::STATES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)])->all(),
            'fee' => BigTerms::fee(),
        ]);
    }

    public function show(BigListingFee $bigListingFee): View
    {
        return view('big_listings::admin.fee', ['fee' => $bigListingFee->load(['business', 'big.listing', 'creator', 'decider'])]);
    }

    public function approve(BigFeeDecisionRequest $request, BigListingFee $bigListingFee): RedirectResponse
    {
        $data = $request->validated();

        return $this->act($bigListingFee, 'fee_approved', fn () => BigFees::approve($bigListingFee, Money::toPaisa((string) $data['amount_received']), $data['note'] ?? null, $data['txn_id_corrected'] ?? null, (string) $request->user('admin')->getKey()));
    }

    public function reject(BigFeeDecisionRequest $request, BigListingFee $bigListingFee): RedirectResponse
    {
        return $this->act($bigListingFee, 'fee_rejected', fn () => BigFees::reject($bigListingFee, (string) $request->validated('reject_reason'), (string) $request->user('admin')->getKey()));
    }

    private function act(BigListingFee $fee, string $done, Closure $step): RedirectResponse
    {
        $to = redirect()->route('admin.big_listing_fees.show', $fee);

        try {
            $step();
        } catch (BigListingException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $to->with('success', __('big_listings.msg.'.$done));
    }
}
