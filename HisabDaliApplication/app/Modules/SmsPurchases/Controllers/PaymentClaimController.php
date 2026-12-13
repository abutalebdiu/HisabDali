<?php

namespace App\Modules\SmsPurchases\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Support\Money;
use App\Modules\SmsPurchases\Models\PaymentClaim;
use App\Modules\SmsPurchases\Requests\PaymentDecisionRequest;
use App\Modules\SmsPurchases\Support\SmsOrders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M32.04 Manual payment check, admin side (SRS R1 Part 7 §7.11). Generated
 * by "php artisan hisab:crud sms_payments" (PaymentClaimController), then
 * hand-edited: no add, edit or delete; the queue by status (oldest waiting
 * first), search by transaction ID, order number or business; one claim
 * with its order and the business's earlier claims; approve (the SMS go to
 * the balance at once, SmsOrders::approve) or reject with a reason; the
 * screenshot opened through this controller only. Every decision is audited.
 */
class PaymentClaimController extends Controller
{
    public function index(Request $request): View
    {
        SmsOrders::cancelStale();

        $tab = in_array($request->query('show'), PaymentClaim::STATUSES, true) ? $request->query('show') : PaymentClaim::PENDING;
        $search = trim((string) $request->query('q', ''));

        $claims = PaymentClaim::query()
            ->with(['order', 'business'])
            ->where('status', $tab)
            ->search($search)
            ->orderBy('created_at', $tab === PaymentClaim::PENDING ? 'asc' : 'desc')
            ->paginate(config('hisabdali.lists.per_page'))
            ->withQueryString();

        $counts = PaymentClaim::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('sms_purchases::sms_payments.index', [
            'claims' => $claims,
            'tab' => $tab,
            'search' => $search,
            'counts' => collect(PaymentClaim::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)])->all(),
        ]);
    }

    public function show(PaymentClaim $paymentClaim): View
    {
        $paymentClaim->load(['order', 'business', 'creator', 'decider']);

        $others = PaymentClaim::query()
            ->where('order_id', $paymentClaim->order_id)
            ->whereKeyNot($paymentClaim->getKey())
            ->orderByDesc('created_at')
            ->get();

        return view('sms_purchases::sms_payments.show', ['claim' => $paymentClaim, 'others' => $others]);
    }

    public function approve(PaymentDecisionRequest $request, PaymentClaim $paymentClaim): RedirectResponse
    {
        $data = $request->validated();
        $done = SmsOrders::approve(
            $paymentClaim,
            Money::toPaisa((string) $data['amount_received']),
            (bool) ($data['amount_mismatch'] ?? false),
            $data['mismatch_note'] ?? null,
            $data['txn_id_corrected'] ?? null,
            $request->user('admin')?->getKey(),
        );

        $order = $paymentClaim->order;

        return $this->done($paymentClaim, $done, __('sms_payments.msg.approved', ['number' => $order?->number, 'sms' => \App\Support\Display::quantity($order?->sms_total ?? 0)]));
    }

    public function reject(PaymentDecisionRequest $request, PaymentClaim $paymentClaim): RedirectResponse
    {
        $done = SmsOrders::reject($paymentClaim, (string) $request->validated()['reject_reason'], $request->user('admin')?->getKey());

        return $this->done($paymentClaim, $done, __('sms_payments.msg.rejected', ['number' => $paymentClaim->order?->number]));
    }

    /** The business's screenshot (private disk, behind the SMS permission). */
    public function screenshot(PaymentClaim $paymentClaim): StreamedResponse
    {
        $path = $paymentClaim->screenshot_path;
        abort_if($path === null || ! SmsOrders::disk()->exists($path), 404);

        return SmsOrders::disk()->response($path);
    }

    private function done(PaymentClaim $claim, bool $done, string $message): RedirectResponse
    {
        return redirect()
            ->route('admin.sms_payments.show', $claim)
            ->with($done ? 'success' : 'error', $done ? $message : __('sms_payments.msg.not_pending'));
    }
}
