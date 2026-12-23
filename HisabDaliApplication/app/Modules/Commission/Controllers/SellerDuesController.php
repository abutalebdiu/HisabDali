<?php

namespace App\Modules\Commission\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Commission\Models\CommissionInvoice;
use App\Modules\Commission\Models\SellerLedgerEntry;
use App\Modules\Commission\Models\SellerPayment;
use App\Modules\Commission\Requests\SellerPaymentRequest;
use App\Modules\Commission\Support\CommissionSettings;
use App\Modules\Commission\Support\DuesParts;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\Commission\Support\SellerPayments;
use App\Modules\Billing\Support\InvoicePayments;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\SmsPurchases\Support\SmsPurchaseSettings;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M18.05, M18.09, M18.12 The seller's own page (/panel/seller/dues): what they owe HisabDali, how to pay, their invoices, and a payment as an expense in their books. Added by hand (batch 14). */
class SellerDuesController extends Controller
{
    public function index(): View
    {
        $business = CurrentBusiness::get();
        $id = $business->getKey();
        $canExpense = Access::allows('core.ledger.expense.create');
        $pickers = $canExpense ? CategoryVouchers::pickers('expense') : null;

        return view('commission::panel.index', [
            'account' => SellerLedger::account($business),
            // Batch 23: a shop, a provider of services or both; each reads what counts for it.
            'parts' => DuesParts::of($business),
            'enabled' => CommissionSettings::enabled(),
            'serviceFees' => (bool) array_filter(['commission_on', 'buyer_fee_on', 'job_fee_on', 'monthly_fee_on'], fn (string $k) => ServiceSettings::get($k)),
            'entries' => SellerLedgerEntry::query()->where('business_id', $id)->with(['order', 'orderReturn', 'payment'])->orderByDesc('entry_no')->paginate((int) CommissionSettings::get('per_page')),
            'invoices' => CommissionInvoice::query()->where('business_id', $id)->orderByDesc('period')->limit(24)->get(),
            'payments' => SellerPayment::query()->where('business_id', $id)->orderByDesc('created_at')->limit(12)->get(),
            'waiting' => SellerPayments::waiting($business),
            'methods' => SmsPurchaseSettings::methods(),
            'payTo' => InvoicePayments::payTo(),
            'canExpense' => $canExpense,
            'categories' => $pickers['categories'] ?? [],
            'accounts' => $pickers['payments'] ?? [],
        ]);
    }

    public function pay(SellerPaymentRequest $request): RedirectResponse
    {
        try {
            $payment = SellerPayments::submit(CurrentBusiness::get(), $request->paymentData(), $request->file('screenshot'), $request->user()?->getKey());
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->withErrors(['txn_id' => __('sms_payments.msg.txn_used')]);
        }

        return redirect()->route('panel.seller_dues.index')->with($payment ? 'success' : 'error', $payment ? __('seller_dues.pay.sent') : __('seller_dues.errors.one_waits'));
    }

    public function expense(Request $request, SellerPayment $sellerPayment): RedirectResponse
    {
        abort_unless((string) $sellerPayment->business_id === (string) CurrentBusiness::id(), 404);
        $pickers = CategoryVouchers::pickers('expense');
        $data = $request->validate([
            'category' => ['required', 'string', Rule::in(array_map('strval', array_keys($pickers['categories'])))],
            'payment_account' => ['required', 'string', Rule::in(array_map('strval', array_keys($pickers['payments'])))],
        ], [], ['category' => __('platform_invoices.expense.category'), 'payment_account' => __('platform_invoices.expense.account')]);

        try {
            $voucher = SellerPayments::writeExpense($sellerPayment, CurrentBusiness::get(), $data['category'], $data['payment_account'], $request->user()?->getKey());
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', Vouchers::message($e) ?? throw $e);
        }

        return redirect()->route('panel.seller_dues.index')->with($voucher ? 'success' : 'error', $voucher
            ? __('platform_invoices.expense.done', ['amount' => Money::show((int) $voucher->total_paisa), 'number' => $voucher->number]) : __('platform_invoices.expense.not_now'));
    }

    public function print(CommissionInvoice $commissionInvoice): View
    {
        abort_unless((string) $commissionInvoice->business_id === (string) CurrentBusiness::id(), 404);

        return view('commission::invoices.print', ['invoice' => $commissionInvoice->load(['entries.order', 'entries.orderReturn', 'entries.payment']), 'back' => route('panel.seller_dues.index')]);
    }
}
