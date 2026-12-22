<?php

namespace App\Modules\Billing\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Models\PlatformInvoice;
use App\Modules\Billing\Requests\InvoicePaymentRequest;
use App\Modules\Billing\Support\InvoiceExpense;
use App\Modules\Billing\Support\InvoicePayments;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\SmsPurchases\Support\SmsPurchaseSettings;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * M32.03 The owner's invoices and payment history
 * (/panel/subscription/invoices). Added by hand: the list, one invoice with
 * how to pay, the payment form and its answer, a printable copy, and this
 * business's part written as its own expense. An invoice belongs to the
 * owner and may hold several businesses, so only the person it was made out
 * to can open it, whatever business is open.
 */
class OwnerInvoiceController extends Controller
{
    public function index(Request $request): View
    {
        return view('billing::subscription.invoices', [
            'invoices' => PlatformInvoice::query()
                ->with(['lines', 'payments'])
                ->where('owner_id', $request->user()->getKey())
                ->orderByDesc('issued_on')->orderByDesc('number')
                ->paginate(config('hisabdali.lists.per_page')),
        ]);
    }

    public function show(Request $request, PlatformInvoice $platformInvoice): View
    {
        $this->guard($request, $platformInvoice);
        $platformInvoice->load(['lines', 'payments']);

        $businessId = (string) CurrentBusiness::id();
        $share = InvoiceExpense::share($platformInvoice, $businessId);
        $canExpense = $platformInvoice->isPaid() && $share > 0 && Access::allows('core.ledger.expense.create');
        $pickers = $canExpense ? CategoryVouchers::pickers('expense') : null;

        return view('billing::subscription.invoice', [
            'invoice' => $platformInvoice,
            'methods' => SmsPurchaseSettings::methods(),
            'payTo' => InvoicePayments::payTo(),
            'share' => $share,
            'voucher' => $share > 0 ? InvoiceExpense::voucher($platformInvoice, $businessId) : null,
            'categories' => $pickers['categories'] ?? [],
            'accounts' => $pickers['payments'] ?? [],
            'canExpense' => $canExpense,
        ]);
    }

    public function print(Request $request, PlatformInvoice $platformInvoice): View
    {
        $this->guard($request, $platformInvoice);
        $platformInvoice->load(['lines', 'payments']);

        return view('billing::platform_invoices.print', ['invoice' => $platformInvoice, 'back' => route('panel.subscription.invoices.show', $platformInvoice)]);
    }

    public function pay(InvoicePaymentRequest $request, PlatformInvoice $platformInvoice): RedirectResponse
    {
        $this->guard($request, $platformInvoice);

        try {
            $payment = InvoicePayments::submit($platformInvoice, $request->paymentData(), $request->file('screenshot'), $request->user()?->getKey());
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->withErrors(['txn_id' => __('sms_payments.msg.txn_used')]);
        }

        return redirect()->route('panel.subscription.invoices.show', $platformInvoice)
            ->with($payment ? 'success' : 'error', $payment ? __('invoice_payments.msg.sent') : __('invoice_payments.msg.no_payment_now'));
    }

    /** This business's part as an expense in its own accounts. */
    public function expense(Request $request, PlatformInvoice $platformInvoice): RedirectResponse
    {
        $this->guard($request, $platformInvoice);
        $pickers = CategoryVouchers::pickers('expense');

        $data = $request->validate([
            'category' => ['required', 'string', Rule::in(array_map('strval', array_keys($pickers['categories'])))],
            'payment_account' => ['required', 'string', Rule::in(array_map('strval', array_keys($pickers['payments'])))],
        ], [], ['category' => __('platform_invoices.expense.category'), 'payment_account' => __('platform_invoices.expense.account')]);

        try {
            $voucher = InvoiceExpense::post($platformInvoice, CurrentBusiness::get(), $data['category'], $data['payment_account'], $request->user()?->getKey());
        } catch (\Throwable $e) {
            $message = Vouchers::message($e);

            if ($message === null) {
                throw $e;
            }

            return back()->withInput()->with('error', $message);
        }

        return redirect()->route('panel.subscription.invoices.show', $platformInvoice)
            ->with($voucher ? 'success' : 'error', $voucher
                ? __('platform_invoices.expense.done', ['amount' => Money::show((int) $voucher->total_paisa), 'number' => $voucher->number])
                : __('platform_invoices.expense.not_now'));
    }

    private function guard(Request $request, PlatformInvoice $invoice): void
    {
        abort_unless($invoice->belongsToOwner($request->user()?->getKey()), 404);
    }
}
