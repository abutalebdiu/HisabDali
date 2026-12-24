<?php

namespace App\Modules\CoopLoans\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\CoopLoans\Models\CoopLoan;
use App\Modules\CoopLoans\Models\CoopLoanLet;
use App\Modules\CoopLoans\Requests\LoanMoneyFormRequest;
use App\Modules\CoopLoans\Support\LoanFigures;
use App\Modules\CoopLoans\Support\LoanReport;
use App\Modules\CoopLoans\Support\MemberLoans;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\Ledger\Support\Money;
use App\Modules\Loans\Requests\LoanRequest;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M49.03 The money of members' loans: paid out, instalments one by one or a whole day at once, all at once, let off, undone, and the report. Added by hand (batch 30). */
class CoopLoanMoneyController extends Controller
{
    use LoanPages;

    public function pay(LoanMoneyFormRequest $request, string $loan): RedirectResponse
    {
        $row = self::loan($loan);

        return $this->step(function () use ($request, $row) {
            MemberLoans::payOut($row, $request->safe()->only(['day', 'account_id', 'first_due_on', 'note', 'form_key']), (string) $request->user()->getKey());

            return redirect()->route('panel.coop_loans.show', $row)->with('success', __('coop_loans.done.paid'));
        });
    }

    public function take(LoanMoneyFormRequest $request, string $loan): RedirectResponse
    {
        $row = self::loan($loan);

        return $this->step(function () use ($request, $row) {
            MemberLoans::take($row, ['paisa' => $request->paisa('sum')] + $request->safe()->only(['day', 'account_id', 'note', 'form_key']), (string) $request->user()->getKey());

            return self::taken($row);
        });
    }

    /** Everything that is left, less what is let off of the charge. */
    public function close(LoanMoneyFormRequest $request, string $loan): RedirectResponse
    {
        $row = self::loan($loan);

        return $this->step(function () use ($request, $row) {
            $let = $request->paisa('let_charge');
            $left = $row->loan === null ? 0 : LoanFigures::one($row)['left'];
            MemberLoans::take($row, ['paisa' => max(0, $left - $let), 'let_charge' => $let] + $request->safe()->only(['day', 'account_id', 'note', 'form_key', 'reason']), (string) $request->user()->getKey());

            return self::taken($row);
        });
    }

    public function let(LoanMoneyFormRequest $request, string $loan): RedirectResponse
    {
        $row = self::loan($loan);

        return $this->step(function () use ($request, $row) {
            MemberLoans::letOff($row, ['charge' => $request->paisa('charge'), 'loan' => $request->paisa('loan')] + $request->safe()->only(['day', 'reason', 'form_key']), (string) $request->user()->getKey());

            return redirect()->route('panel.coop_loans.show', $row)->with('success', __('coop_loans.done.let'));
        });
    }

    /** "what" is v:<voucher> or l:<let off>. */
    public function undo(LoanMoneyFormRequest $request, string $loan): RedirectResponse
    {
        $row = self::loan($loan);
        [$kind, $id] = explode(':', (string) $request->validated('what'));

        return $this->step(function () use ($request, $row, $kind, $id) {
            self::assertMayUndo();
            abort_unless(Str::isUuid($id), 404);
            [$reason, $by] = [(string) $request->validated('reason'), (string) $request->user()->getKey()];

            if ($kind === 'l') {
                MemberLoans::undoLet(CoopLoanLet::query()->where('coop_loan_id', $row->getKey())->findOrFail($id), $reason, $by);
            } else {
                MemberLoans::undo($row, Voucher::query()->findOrFail($id), $reason, $by);
            }

            return redirect()->route('panel.coop_loans.show', $row)->with('success', __('coop_loans.done.undone'));
        });
    }

    /** The day's collecting: everybody whose instalment is expected until that day. */
    public function sheet(Request $request): View
    {
        $business = self::business();
        $day = min(CoopSettings::today(), LedgerReport::pickDate($request->query('day'), CoopSettings::today()));
        $all = $request->boolean('all');

        return view('coop_loans::sheet', ['rows' => MemberLoans::dueOn($business, $day, $all), 'day' => $day, 'all' => $all, 'today' => CoopSettings::today(), 'accounts' => LoanRequest::paymentAccounts(), 'cash' => (string) SalesBook::cashAccountId($business), 'key' => (string) old('form_key', Str::uuid())]);
    }

    public function saveSheet(LoanMoneyFormRequest $request): RedirectResponse
    {
        return $this->step(function () use ($request) {
            $made = MemberLoans::takeMany(self::business(), $request->sums(), $request->safe()->only(['day', 'account_id', 'form_key']), (string) $request->user()->getKey());

            return redirect()->route('panel.coop_loans.sheet')->with('success', __('coop_loans.done.many', ['n' => Display::number(count($made)), 'sum' => Money::show((int) array_sum(array_map(fn (Voucher $v) => $v->paid_paisa, $made)))]));
        });
    }

    public function report(Request $request): View|Response
    {
        $period = ReportPeriod::fromRequest($request, 'this_month');
        $entry = ReportRegistry::find(LoanReport::KEY);
        $made = LoanReport::of(self::business(), $period->from->toDateString(), $period->to->toDateString());
        $format = $request->query('export');

        return is_string($format) && $format !== '' && $period->error === null
            ? ReportExport::respond(self::business(), $request->user(), $entry, $period, $made['columns'], $made['rows'], $made['totals'], $format, true)
            : view('coop_loans::report', ['entry' => $entry, 'period' => $period] + $made);
    }

    private static function taken(CoopLoan $row): RedirectResponse
    {
        $left = LoanFigures::one($row->load('loan'))['left'];

        return redirect()->route('panel.coop_loans.show', $row)->with('success', $left > 0 ? __('coop_loans.done.taken', ['sum' => Money::show($left)]) : __('coop_loans.done.closed'));
    }
}
