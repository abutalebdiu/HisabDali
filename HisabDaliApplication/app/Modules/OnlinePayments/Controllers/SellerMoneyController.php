<?php

namespace App\Modules\OnlinePayments\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Commission\Support\DuesParts;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\OnlinePayments\Models\PaymentHold;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\OnlinePayments\Support\OnlinePaymentException;
use App\Modules\OnlinePayments\Support\OnlinePaymentSettings;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/** M18.04 The seller's page for money their buyers paid online (/panel/seller/online_money): what is held, what came, and writing it into their books. Added by hand (batch 15). */
class SellerMoneyController extends Controller
{
    public function index(): View
    {
        $canWrite = Access::allows('core.ledger.expense.create');
        $pickers = $canWrite ? CategoryVouchers::pickers('expense') : null;

        return view('online_payments::panel.index', [
            'parts' => DuesParts::of(CurrentBusiness::get()),
            'summary' => Holds::summary(CurrentBusiness::get()),
            'holds' => PaymentHold::query()->with(['order', 'bill.booking', 'payment'])->orderByRaw("CASE state WHEN 'held' THEN 0 WHEN 'released' THEN 1 ELSE 2 END")->orderByDesc('created_at')->orderBy('id')
                ->paginate((int) OnlinePaymentSettings::get('per_page')),
            'canWrite' => $canWrite,
            'categories' => $pickers['categories'] ?? [],
            'accounts' => $pickers === null ? [] : array_diff_key($pickers['payments'], [(string) Holds::ownAccount(CurrentBusiness::get()) => 1]),
        ]);
    }

    public function write(Request $request, string $hold): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $row = PaymentHold::query()->findOrFail($hold);
        $pickers = CategoryVouchers::pickers('expense');
        $data = $request->validate([
            'account_id' => ['required', 'string', Rule::in(array_map('strval', array_keys($pickers['payments'])))],
            'category_id' => ['nullable', 'string', Rule::in(array_map('strval', array_keys($pickers['categories'])))],
        ], [], ['account_id' => __('online_payment.books.account'), 'category_id' => __('online_payment.books.category')]);

        try {
            Holds::write($business, $row, $data['account_id'], ($data['category_id'] ?? null) ?: null, (string) $request->user()->getKey());
        } catch (OnlinePaymentException $e) {
            return back()->withInput()->with('error', $e->userMessage());
        } catch (Throwable $e) {
            return back()->withInput()->with('error', Vouchers::message($e) ?? throw $e);
        }

        return redirect()->route('panel.online_money.index')->with('success', __('online_payment.books.done'));
    }
}
