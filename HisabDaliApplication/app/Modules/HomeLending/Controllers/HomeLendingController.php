<?php

namespace App\Modules\HomeLending\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\HomeLending\Requests\LendingMoneyRequest;
use App\Modules\HomeLending\Requests\LendingRequest;
use App\Modules\HomeLending\Support\Lending;
use App\Modules\HomeSavings\Controllers\TellsWhy;
use App\Modules\Ledger\Support\Money;
use App\Modules\Loans\Models\Loan;
use App\Modules\Loans\Support\Loans;
use App\Modules\Loans\Support\LoanSchedule;
use App\Modules\Parties\Models\Party;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * M52.04 Who owes me, whom I owe. Written by hand, not generated: there is no
 * table of its own, every page is a step on a loan of M13.05 (Support\Lending
 * asks Loans). Added by hand (batch 32).
 */
class HomeLendingController extends Controller
{
    use TellsWhy;

    public function index(): View
    {
        $business = self::home();
        $figures = Lending::figures($business);
        $open = [...array_column($figures[Lending::LENT], 'loan'), ...array_column($figures[Lending::BORROWED], 'loan')];

        return view('home_lending::index', [
            // By person, in the order of the day that comes first.
            'people' => array_map(fn (array $rows) => collect($rows)->groupBy(fn (array $r) => (string) $r['loan']->party_id)->values(), $figures),
            'totals' => array_map(fn (array $rows) => array_sum(array_column($rows, 'left')), $figures),
            'over' => Lending::query($business)->with('firstVoucher')->whereNotIn('loans.id', array_map(fn (Loan $l) => $l->getKey(), $open))->orderByDesc('updated_at')->limit(50)->get(),
            'may' => self::may(), 'full' => Access::allows('core.ledger.loan.view'),
        ]);
    }

    public function create(Request $request): View
    {
        $side = old('side', $request->query('side'));
        $parties = Party::query()->pickable()->orderBy('name')->get()->mapWithKeys(fn (Party $p) => [(string) $p->id => $p->name.($p->mobileLast4() ? ' (…'.Display::digits($p->mobileLast4()).')' : '')])->all();

        return view('home_lending::create', ['side' => $side === Lending::BORROWED ? Lending::BORROWED : Lending::LENT, 'parties' => $parties, 'party' => is_string($request->query('party')) ? $request->query('party') : null,
            'today' => Lending::today(), 'key' => (string) old('form_key', Str::uuid())] + self::places());
    }

    public function store(LendingRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $loan = Lending::add(self::home(), $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.home_lending.show', $loan)->with('success', __('home_lending.done.added'));
        }, ['voucher_date' => 'day', 'due_on' => 'return_on'], 'amount');
    }

    public function show(Request $request, Loan $loan): View
    {
        // A loan of an association to its member has its own page and its own right.
        abort_if($loan->isMemberLoan(), 404);
        $loan->load(['party', 'firstVoucher']);
        $entries = Voucher::query()->where('operation_id', $loan->operation_id)->with('lines.account')->orderByDesc('voucher_date')->orderByDesc('created_at')->limit(300)->get();
        // Entries of other pages that touch it (a deduction, for example) name it only on a line.
        $more = Voucher::query()->whereIn('id', DB::table('voucher_lines')->where('business_id', $loan->business_id)->where('operation_id', $loan->operation_id)->select('voucher_id'))->whereNotIn('id', $entries->modelKeys())->with('lines.account')->limit(100)->get();
        $left = Loans::balance($loan);
        $paid = Loans::paidTowardPlan($loan);
        $next = $loan->isSettled() ? null : (LoanSchedule::next($loan, $paid)['due_on'] ?? ($loan->hasPlan() ? null : $loan->due_on?->toDateString()));

        return view('home_lending::show', [
            'loan' => $loan, 'side' => Lending::side($loan), 'left' => $left, 'entries' => $entries->concat($more)->sortByDesc(fn (Voucher $v) => [$v->voucher_date->toDateString(), (string) $v->created_at])->values(), 'next' => $next,
            'days' => $loan->plan_freq !== null && $loan->plan_freq !== 'once' ? LoanSchedule::instalments($loan, $paid) : [], 'interest' => Loans::interestTotal($loan), 'mistake' => Lending::wasMistake($loan),
            'today' => Lending::today(), 'may' => self::may(), 'full' => Access::allows('core.ledger.loan.view'), 'sum' => $request->boolean('sum'), 'key' => (string) old('form_key', Str::uuid()),
        ] + self::places($entries));
    }

    public function back(LendingMoneyRequest $request, Loan $loan): RedirectResponse
    {
        return $this->trying(function () use ($request, $loan) {
            $voucher = Lending::back($loan, $request->values(), (string) $request->user()->getKey());

            return self::to($loan, $loan->refresh()->isSettled() ? 'home_lending.done.settled' : 'home_lending.done.back', ['sum' => Money::show((int) $voucher->total_paisa), 'left' => Money::show(Loans::balance($loan))]);
        }, ['voucher_date' => 'day', 'principal' => 'amount'], 'amount');
    }

    public function day(Request $request, Loan $loan): RedirectResponse
    {
        $request->merge(['why' => BanglaInput::text($request->input('why'))]);
        $data = $request->validate(['return_on' => ['nullable', ...FieldRules::planDate(), 'before_or_equal:2099-12-31'], 'why' => ['nullable', ...FieldRules::shortText(200)]], attributes: (array) __('home_lending.fields'));

        return $this->trying(function () use ($data, $request, $loan) {
            $day = filled($data['return_on'] ?? null) ? $data['return_on'] : null;
            Lending::newDay($loan, $day, $data['why'] ?? null, (string) $request->user()->getKey());

            return self::to($loan, $day === null ? 'home_lending.done.no_day' : 'home_lending.done.day', ['date' => $day === null ? '' : Display::date(CarbonImmutable::parse($day))]);
        });
    }

    public function letOff(LendingMoneyRequest $request, Loan $loan): RedirectResponse
    {
        return $this->trying(function () use ($request, $loan) {
            Lending::letOff($loan, $request->values(), (string) $request->user()->getKey());

            return self::to($loan, $loan->refresh()->isSettled() ? 'home_lending.done.settled' : 'home_lending.done.let_off', ['left' => Money::show(Loans::balance($loan))]);
        }, ['voucher_date' => 'day'], 'amount');
    }

    public function undo(Request $request, Loan $loan, Voucher $voucher): RedirectResponse
    {
        $reason = self::reason($request);

        return $this->trying(function () use ($reason, $request, $loan, $voucher) {
            Lending::undo($loan, $voucher, $reason, (string) $request->user()->getKey());

            return self::to($loan, 'home_lending.done.undone');
        }, [], 'reason');
    }

    /** @param array<string, string> $values */
    private static function to(Loan $loan, string $words, array $values = []): RedirectResponse
    {
        return redirect()->route('panel.home_lending.show', $loan)->with('success', __($words, $values));
    }

    private static function may(): bool
    {
        return Access::allows('home.personal.lending.manage');
    }
}
