<?php

namespace App\Modules\SalonCommission\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Modules\SalonCommission\Models\CommissionPayment;
use App\Modules\SalonCommission\Requests\CommissionPaymentRequest;
use App\Modules\SalonCommission\Requests\CommissionReasonRequest;
use App\Modules\SalonCommission\Support\Payments;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M42.04 Commission still to be given, and what was given. Added by hand (batch 26). */
class CommissionPaymentController extends Controller
{
    use RefusesCommission;

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $open = Payments::open($business);
        $staff = SalonStaff::query()->whereKey(array_keys(array_filter($open)))->get()->sortBy(fn (SalonStaff $s) => $s->name)->values();
        $accounts = MoneyAccounts::options();
        $one = $request->query('staff');

        return view('salon_commission::pays.index', [
            'open' => $open, 'staff' => $staff, 'one' => is_string($one) && ($open[$one] ?? 0) > 0 ? $one : null, 'accounts' => $accounts, 'account' => Account::query()->pickable()->where('code', '1010')->value('id') ?? array_key_first($accounts),
            'payments' => CommissionPayment::query()->with(['staff', 'voucher'])->orderByDesc('paid_on')->orderByDesc('created_at')->paginate(25)->withQueryString(), 'today' => Carbon::now('Asia/Dhaka')->toDateString(), 'formKey' => (string) Str::uuid(),
        ]);
    }

    public function store(CommissionPaymentRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $v = $request->validated();
            $staff = SalonStaff::query()->findOrFail($v['staff_id']);
            Payments::pay(CurrentBusiness::get(), $staff, Money::toPaisa((string) $v['amount']), ['account_id' => (string) $v['account_id'], 'day' => (string) $v['day'], 'key' => strtolower((string) $v['form_key']), 'note' => $v['note'] ?? null], (string) $request->user()->getKey());

            return redirect()->route('panel.salon_commission.payments')->with('success', __('salon_commission.done.paid', ['name' => $staff->name]));
        });
    }

    public function undo(CommissionReasonRequest $request, CommissionPayment $payment): RedirectResponse
    {
        return $this->doing(function () use ($request, $payment) {
            VoucherAccess::assertMayTakeBack();
            Payments::undo($payment, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.salon_commission.payments')->with('success', __('salon_commission.done.payment_undone'));
        });
    }
}
