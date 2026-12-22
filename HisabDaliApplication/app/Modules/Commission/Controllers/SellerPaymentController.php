<?php

namespace App\Modules\Commission\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Commission\Models\SellerPayment;
use App\Modules\Commission\Requests\SellerPaymentDecisionRequest;
use App\Modules\Commission\Support\CommissionSettings;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\Commission\Support\SellerPayments;
use App\Modules\Ledger\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** M18.09 The check of commission payments (admin): the queue, one payment, approve or refuse, its picture. Added by hand (batch 14), like InvoicePaymentController. */
class SellerPaymentController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $tab = in_array($request->query('show'), SellerPayment::STATUSES, true) ? (string) $request->query('show') : SellerPayment::PENDING;
        $counts = SellerPayment::query()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('commission::payments.index', [
            'payments' => SellerPayment::query()->with('business')->where('status', $tab)->search($search)
                ->orderBy('created_at', $tab === SellerPayment::PENDING ? 'asc' : 'desc')->paginate((int) CommissionSettings::get('per_page'))->withQueryString(),
            'tab' => $tab,
            'search' => $search,
            'counts' => collect(SellerPayment::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)])->all(),
        ]);
    }

    public function show(SellerPayment $sellerPayment): View
    {
        $sellerPayment->load(['business', 'creator', 'decider']);

        return view('commission::payments.show', ['payment' => $sellerPayment, 'account' => SellerLedger::account((string) $sellerPayment->business_id)]);
    }

    public function approve(SellerPaymentDecisionRequest $request, SellerPayment $sellerPayment): RedirectResponse
    {
        $data = $request->validated();
        $done = SellerPayments::approve($sellerPayment, Money::toPaisa((string) $data['amount_received']), $data['note'] ?? null, $data['txn_id_corrected'] ?? null, $request->user('admin')?->getKey());

        return $this->done($sellerPayment, $done, 'approved');
    }

    public function reject(SellerPaymentDecisionRequest $request, SellerPayment $sellerPayment): RedirectResponse
    {
        return $this->done($sellerPayment, SellerPayments::reject($sellerPayment, (string) $request->validated('reject_reason'), $request->user('admin')?->getKey()), 'rejected');
    }

    public function screenshot(SellerPayment $sellerPayment): StreamedResponse
    {
        $path = $sellerPayment->screenshot_path;
        abort_if($path === null || ! SellerPayments::disk()->exists($path), 404);

        return SellerPayments::disk()->response($path);
    }

    private function done(SellerPayment $payment, bool $done, string $key): RedirectResponse
    {
        return redirect()->route('admin.seller_payments.show', $payment)->with($done ? 'success' : 'error', $done ? __('seller_dues.pay.'.$key) : __('invoice_payments.msg.not_pending'));
    }
}
