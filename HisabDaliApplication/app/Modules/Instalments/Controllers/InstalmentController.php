<?php

namespace App\Modules\Instalments\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Asset;
use App\Models\Voucher;
use App\Modules\Instalments\Models\InstalmentPlan;
use App\Modules\Instalments\Requests\InstalmentChangeRequest;
use App\Modules\Instalments\Requests\InstalmentPayRequest;
use App\Modules\Instalments\Requests\InstalmentPlanRequest;
use App\Modules\Instalments\Requests\InstalmentReasonRequest;
use App\Modules\Instalments\Support\InstalmentBook;
use App\Modules\Instalments\Support\InstalmentMoney;
use App\Modules\Instalments\Support\Instalments;
use App\Modules\Instalments\Support\InstalmentSettings;
use App\Modules\Ledger\Support\AssetAccounts;
use App\Modules\Ledger\Support\Money;
use App\Modules\Loans\Requests\LoanRequest;
use App\Modules\Loans\Support\Loans;
use App\Modules\Loans\Support\LoanSchedule;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M13.10 Instalments: one list of everything bought or borrowed in
 * instalments, a new purchase in instalments, and the page of one plan with
 * paying, paying all early, new terms and taking back. Added by hand
 * (batch 21).
 */
class InstalmentController extends Controller
{
    public const TABS = ['due', 'bought', 'taken', 'given', 'done'];

    public function index(Request $request): View
    {
        return view('instalments::instalments.index', $this->listData($request));
    }

    public function print(Request $request): View
    {
        return view('instalments::instalments.print', $this->listData($request) + ['business' => CurrentBusiness::get()]);
    }

    /** @return array<string, mixed> */
    private function listData(Request $request): array
    {
        $today = InstalmentSettings::today();
        $seesLoans = Access::allows('core.ledger.loan.view');
        $tabs = array_values(array_filter(self::TABS, fn (string $t) => $seesLoans || ! in_array($t, ['taken', 'given'], true)));
        $tab = in_array($request->query('tab'), $tabs, true) ? (string) $request->query('tab') : 'due';
        $search = trim((string) $request->query('q', ''));
        $items = InstalmentBook::open($today);
        $until = CarbonImmutable::parse($today)->addDays((int) InstalmentSettings::get('days_ahead'))->toDateString();
        $kinds = ['bought', 'taken', 'given', ...(in_array('sold', array_column($items, 'kind'), true) ? ['sold'] : [])]; // sold: batch 38 (M63.05)
        $kind = in_array($request->query('kind'), $kinds, true) ? (string) $request->query('kind') : null;
        $shown = array_values(array_filter($items, fn (array $i) => $i['due_on'] <= $until && ($kind === null || $i['kind'] === $kind) && $this->matches($i, $search)));

        return [
            'tab' => $tab, 'tabs' => $tabs, 'search' => $search, 'kind' => $kind, 'kinds' => $kinds, 'today' => $today, 'until' => $until, 'seesLoans' => $seesLoans,
            'sums' => InstalmentBook::sums($items, $today),
            'late' => array_values(array_filter($shown, fn (array $i) => $i['state'] === 'late')),
            'soon' => array_values(array_filter($shown, fn (array $i) => $i['state'] !== 'late')),
            'plans' => in_array($tab, ['bought', 'done'], true) ? $this->plans($tab === 'bought', $search) : [],
            'loans' => in_array($tab, ['taken', 'given'], true) ? $this->loans($tab === 'taken', $search) : [],
        ];
    }

    /** Name, code or person, with Bangla or English digits. @param array<string, mixed> $row */
    private function matches(array $row, string $search): bool
    {
        if ($search === '') {
            return true;
        }

        $plain = fn (string $text) => mb_strtolower((string) BanglaInput::digits($text));

        return str_contains($plain($row['what'].' '.$row['code'].' '.$row['who']), $plain($search));
    }

    /** Plans with their money and next instalment. @return list<array<string, mixed>> */
    private function plans(bool $running, string $search): array
    {
        $plans = InstalmentPlan::query()->where('state', $running ? '=' : '!=', InstalmentPlan::ACTIVE)->with(['rows', 'party', 'asset'])->latest('bought_on')->latest('created_at')->get()
            ->filter(fn (InstalmentPlan $p) => $this->matches(['what' => $p->asset->name, 'code' => $p->code, 'who' => $p->party->name], $search));
        $money = InstalmentMoney::ofMany($plans);

        return $plans->map(function (InstalmentPlan $plan) use ($money) {
            $rows = InstalmentMoney::rows($plan, $money[(string) $plan->getKey()]);

            return ['plan' => $plan, 'money' => $money[(string) $plan->getKey()], 'next' => InstalmentMoney::next($rows), 'paid' => count(array_filter($rows, fn (array $r) => $r['state'] === 'paid'))];
        })->values()->all();
    }

    /** Open loans with what is left and the next instalment; they are paid on their own page. @return list<array<string, mixed>> */
    private function loans(bool $taken, string $search): array
    {
        $loans = InstalmentBook::openLoans()->filter(fn ($loan) => $loan->isTaken() === $taken && $this->matches(['what' => $loan->name, 'code' => $loan->code, 'who' => (string) $loan->party?->name], $search))->values();
        $balances = Loans::balances($loans);
        $paid = InstalmentBook::paidOnLoans($loans);

        return $loans->map(fn ($loan) => ['loan' => $loan, 'left' => max(0, $balances[$loan->getKey()] ?? 0),
            'next' => $loan->hasPlan() ? LoanSchedule::next($loan, $paid[(string) $loan->operation_id] ?? 0) : null])->all();
    }

    public function create(Request $request): View
    {
        return view('instalments::instalments.create', [
            'types' => InstalmentPlanRequest::newTypes(),
            'assets' => $this->assets(),
            'assetId' => (string) $request->query('asset', ''),
            'parties' => $this->parties(),
            'partyId' => (string) $request->query('party', ''),
            'accounts' => LoanRequest::paymentAccounts(),
            'defaultAccount' => $this->defaultAccount(),
            'assetAccounts' => AssetAccounts::query((string) CurrentBusiness::id())->get()->mapWithKeys(fn (Account $a) => [(string) $a->id => $a->optionLabel()])->all(),
            'today' => InstalmentSettings::today(),
            'mayOpen' => InstalmentSettings::get('opening_enabled') && Access::allows('core.ledger.opening.create'),
        ]);
    }

    /** Shows first what the plan comes to; it is saved when the person has seen exactly those sums. */
    public function store(InstalmentPlanRequest $request): RedirectResponse
    {
        $data = $request->serviceData();

        try {
            $quote = Instalments::quote($data);
            $sign = implode('|', [$quote['whole'], $quote['financed'], $quote['charge'], count($quote['rows']), $data['first_due_on'], $data['freq'], $data['every']]);

            if ($request->input('step') !== 'save' || $request->input('seen') !== $sign) {
                return back()->withInput()->with('quote', $quote + ['sign' => $sign]);
            }

            $plan = Instalments::create(CurrentBusiness::get(), $data, $request->user()?->getKey());
        } catch (\Throwable $e) {
            return $this->failed($e, 'price');
        }

        return redirect()->route('panel.instalments.show', $plan)->with('success', __('instalments.done.saved', ['name' => $plan->asset->name, 'code' => $plan->code]));
    }

    public function show(InstalmentPlan $plan): View
    {
        return view('instalments::instalments.show', $this->planData($plan) + [
            'accounts' => LoanRequest::paymentAccounts(),
            'defaultAccount' => $this->defaultAccount(),
            'changes' => $plan->termChanges()->with('creator:id,name')->get(),
            'reverseBlock' => VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner() ? __('vouchers.owner_must_reverse') : null,
        ]);
    }

    public function printPlan(InstalmentPlan $plan): View
    {
        return view('instalments::instalments.print_plan', $this->planData($plan) + ['business' => CurrentBusiness::get()]);
    }

    /** @return array<string, mixed> */
    private function planData(InstalmentPlan $plan): array
    {
        $plan->load(['party', 'asset', 'account', 'creator:id,name', 'rows']);
        $money = InstalmentMoney::of($plan);
        $rows = InstalmentMoney::rows($plan, $money);

        return [
            'plan' => $plan, 'money' => $money, 'rows' => $rows, 'next' => InstalmentMoney::next($rows),
            'late' => array_sum(array_map(fn (array $r) => $r['state'] === 'late' ? $r['left'] : 0, $rows)),
            'early' => $plan->isActive() ? InstalmentMoney::early($plan, $money) : null,
            'vouchers' => Voucher::query()->where('operation_id', $plan->operation_id)->with('lines')->orderBy('voucher_date')->orderBy('created_at')->get(),
            'today' => InstalmentSettings::today(),
        ];
    }

    public function pay(InstalmentPayRequest $request, InstalmentPlan $plan): RedirectResponse
    {
        try {
            $voucher = Instalments::pay($plan, $request->serviceData(), $request->user()?->getKey());
        } catch (\Throwable $e) {
            return $this->failed($e, 'amount', '#pay');
        }

        return $this->paid($plan, $voucher);
    }

    public function settle(InstalmentPayRequest $request, InstalmentPlan $plan): RedirectResponse
    {
        try {
            $voucher = Instalments::settle($plan, $request->serviceData(), $request->user()?->getKey());
        } catch (\Throwable $e) {
            return $this->failed($e, 'settle_amount', '#settle', ['voucher_date' => 'settle_voucher_date', 'account_id' => 'settle_account_id', 'amount' => 'settle_amount']);
        }

        return $this->paid($plan, $voucher);
    }

    private function paid(InstalmentPlan $plan, Voucher $voucher): RedirectResponse
    {
        $plan->refresh();

        return redirect()->route('panel.instalments.show', $plan)->with('success', $plan->isSettled()
            ? __('instalments.done.settled', ['number' => $voucher->number, 'name' => $plan->asset->name])
            : __('instalments.done.paid', ['number' => $voucher->number, 'left' => Money::show(InstalmentMoney::of($plan)['left'])]));
    }

    public function terms(InstalmentPlan $plan): View|RedirectResponse
    {
        if (! $plan->isActive()) {
            return redirect()->route('panel.instalments.show', $plan)->with('error', __('instalments.errors.not_running'));
        }

        return view('instalments::instalments.change', $this->planData($plan));
    }

    public function change(InstalmentChangeRequest $request, InstalmentPlan $plan): RedirectResponse
    {
        try {
            Instalments::change($plan, $request->serviceData(), $request->user()?->getKey());
        } catch (\Throwable $e) {
            return $this->failed($e, 'first_due_on');
        }

        return redirect()->route('panel.instalments.show', $plan)->with('success', __('instalments.done.changed'));
    }

    public function reverse(InstalmentReasonRequest $request, InstalmentPlan $plan): RedirectResponse
    {
        $voucher = Voucher::query()->findOrFail($request->validated('voucher_id'));

        return $this->takeBack($plan, $voucher, $request);
    }

    public function cancel(InstalmentReasonRequest $request, InstalmentPlan $plan): RedirectResponse
    {
        return $this->takeBack($plan, Voucher::query()->findOrFail($plan->first_voucher_id), $request);
    }

    private function takeBack(InstalmentPlan $plan, Voucher $voucher, InstalmentReasonRequest $request): RedirectResponse
    {
        if (VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner()) {
            return back()->with('error', __('vouchers.owner_must_reverse'));
        }

        try {
            Instalments::reverse($plan, $voucher, $request->reason(), $request->user()?->getKey());
        } catch (\Throwable $e) {
            return $this->failed($e, $request->reasonField(), '', ['reason' => $request->reasonField()]);
        }

        $plan->refresh();

        return redirect()->route('panel.instalments.show', $plan)->with('success', $plan->isCancelled()
            ? __('instalments.done.cancelled', ['name' => $plan->asset->name])
            : __('instalments.done.reversed', ['number' => $voucher->number, 'left' => Money::show(InstalmentMoney::of($plan)['left'])]));
    }

    /** Own things that can still get a plan. @return array<string, string> */
    private function assets(): array
    {
        $taken = InstalmentPlan::query()->running()->pluck('asset_id');

        return Asset::query()->active()->where('ownership', 'own')->whereNotIn('id', $taken)->orderBy('asset_type')->orderBy('code')->get(['id', 'code', 'name'])
            ->mapWithKeys(fn (Asset $a) => [(string) $a->id => $a->label()])->all();
    }

    /** @return array<string, string> */
    private function parties(): array
    {
        return Party::query()->pickable()->orderBy('name')->get()->mapWithKeys(fn (Party $p) => [(string) $p->id => $p->name.($p->mobileLast4() ? ' (…'.$p->mobileLast4().')' : '')])->all();
    }

    private function defaultAccount(): ?string
    {
        return Account::query()->where('code', (string) InstalmentSettings::get('payment_account_default'))->value('id');
    }

    /** A refusal goes under its field; anything else is a fault and is thrown on. @param array<string, string> $names */
    private function failed(\Throwable $e, string $field, string $at = '', array $names = []): RedirectResponse
    {
        $message = Vouchers::message($e) ?? throw $e;
        $key = $e instanceof VoucherException ? ($e->field() ?? $field) : $field;

        return redirect()->to(url()->previous().$at)->withInput()->withErrors([$names[$key] ?? $key => $message]);
    }
}
