<?php

namespace App\Modules\EduPay\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\EduBatches\Models\EduTeacher;
use App\Modules\EduBatches\Support\Teachers;
use App\Modules\EduPay\Models\EduPayPayment;
use App\Modules\EduPay\Requests\PayRequest;
use App\Modules\EduPay\Support\Pays;
use App\Modules\EduPay\Support\PaySettings;
use App\Modules\EduPay\Support\PayText;
use App\Modules\EduPay\Support\Reckon;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M74.04 Money given to one teacher or to all at once, with a receipt for each. By hand (batch 44), after MosquePay. */
class EduPayGiveController extends Controller
{
    use PayPages;

    public function index(): View
    {
        return view('edu_pay::payments', ['payments' => EduPayPayment::query()->with(['teacher.party', 'account', 'voucher'])->orderByDesc('paid_on')->orderByDesc('created_at')->orderBy('id')->paginate(PaySettings::get('per_page')), 'mayUndo' => self::mayUndo()]);
    }

    /** Who is owed what; ?teacher=… for one of them. */
    public function create(Request $request): View
    {
        $b = self::business();
        $one = is_string($request->query('teacher')) && Str::isUuid($request->query('teacher')) ? strtolower($request->query('teacher')) : null;
        $teachers = Teachers::all($b)->when($one !== null, fn ($c) => $c->filter(fn (EduTeacher $t) => (string) $t->getKey() === $one));
        $owed = array_filter(array_map(fn (array $x) => $x['owed'], Pays::balances($b, $teachers)), fn (int $v) => $v > 0);
        $accounts = MoneyAccounts::options();

        return view('edu_pay::give', ['teachers' => $teachers->filter(fn (EduTeacher $t) => isset($owed[(string) $t->getKey()]))->take(PaySettings::get('pay_max'))->values(), 'owed' => $owed, 'one' => $one, 'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'today' => Reckon::today(), 'formKey' => (string) Str::uuid()]);
    }

    public function store(PayRequest $request): RedirectResponse
    {
        $one = is_string($request->query('teacher')) && Str::isUuid($request->query('teacher')) ? $request->query('teacher') : null;

        return $this->doing(function () use ($request, $one) {
            $v = $request->validated();
            $paid = Pays::give(self::business(), $request->sums(), ['account_id' => (string) $v['account_id'], 'day' => $v['day'], 'key' => $request->key(), 'reference' => $v['reference'] ?? null], (string) $request->user()->getKey());

            return redirect()->to($one !== null ? route('panel.coaching_pay.teacher', $one) : route('panel.coaching_pay.payments'))->with('success', __('edu_pay.done.given', ['n' => Display::number($paid->count()), 'sum' => Money::show((int) $paid->sum('amount_paisa'))]));
        }, route('panel.coaching_pay.give', array_filter(['teacher' => $one])));
    }

    /** The paper of one payment, to print or to copy as text. */
    public function show(string $payment): View
    {
        $row = self::find($payment);
        $layout = PrintLayout::for(self::business(), 'receipt', null, 'a5');

        return view('edu_pay::print.payment', ['layout' => $layout, 'title' => __('edu_pay.receipt.title', [], $layout['language']), 'docNumber' => PrintLayout::num($layout, (string) $row->voucher->number), 'docDate' => PrintLayout::date($layout, $row->paid_on), 'payment' => $row, 'text' => PayText::payment($row, self::business())]);
    }

    public function undo(PayRequest $request, string $payment): RedirectResponse
    {
        $row = self::find($payment);
        $back = route('panel.coaching_pay.teacher', $row->teacher_id);

        return $this->doing(function () use ($request, $row, $back) {
            VoucherAccess::assertMayTakeBack();
            Pays::undo($row, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->to($back)->with('success', __('edu_pay.done.given_undone'));
        }, $back);
    }

    private static function find(string $id): EduPayPayment
    {
        return EduPayPayment::query()->with(['teacher.party', 'account', 'voucher'])->findOrFail($id);
    }
}
