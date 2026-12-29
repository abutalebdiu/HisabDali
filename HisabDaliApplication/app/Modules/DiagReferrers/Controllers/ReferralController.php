<?php

namespace App\Modules\DiagReferrers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\DiagReferrers\Models\DiagReferral;
use App\Modules\DiagReferrers\Models\DiagReferralPay;
use App\Modules\DiagReferrers\Requests\ReferralRequest;
use App\Modules\DiagReferrers\Support\ReferralGate;
use App\Modules\DiagReferrers\Support\ReferralRates;
use App\Modules\DiagReferrers\Support\ReferralReport;
use App\Modules\DiagReferrers\Support\Referrals;
use App\Modules\DiagReferrers\Support\Referrers;
use App\Modules\DiagTests\Models\DiagTest;
use App\Modules\Ledger\Support\Money;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M77.03 Rates, reckoning with a look before, money given, its slip, and the account of a referring doctor. A process, so written by hand (batch 45). */
class ReferralController extends Controller
{
    use ReferrerPages;

    public function rates(): View
    {
        $b = self::business();
        $open = ReferralGate::open($b);
        abort_unless($open || Referrals::any($b), 404);
        $groups = collect(DiagTest::KINDS)->mapWithKeys(fn (string $k) => ['k:'.$k => __('diag_referrers.rates.group', ['name' => __('diag_tests.options.kind.'.$k)])])->all();

        return view('diag_referrers::rates', ['open' => $open, 'rates' => ReferralRates::all($b), 'doctors' => ReferralRates::doctors($b), 'today' => Referrals::today(), 'mayManage' => Access::allows('health.diagnostic.referrer.manage'),
            'tests' => $groups + DiagTest::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('active', true)->orderByRaw('lower(name)')->pluck('name', 'id')->all()]);
    }

    public function addRate(ReferralRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            ReferralRates::add(self::business(), $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.diag_referrers.rates')->with('success', __('diag_referrers.done.rate'));
        });
    }

    public function removeRate(string $rate): RedirectResponse
    {
        ReferralRates::remove(self::business(), $rate);

        return redirect()->route('panel.diag_referrers.rates')->with('success', __('diag_referrers.done.rate_off'));
    }

    /** What a reckoning up to a day would hold; nothing is written. */
    public function look(Request $request, string $diagReferrer): View|RedirectResponse
    {
        $b = self::business();
        $row = Referrers::find($b, $diagReferrer);
        $until = min(self::dayOf($request->query('until'), Referrals::today()), Referrals::today());

        return ReferralGate::open($b)
            ? view('diag_referrers::reckon', ['diagReferrer' => $row, 'until' => $until, 'today' => Referrals::today(), 'all' => Referrals::preview($b, $row, $until), 'formKey' => (string) Str::uuid7()])
            : redirect()->route('panel.diag_referrers.show', $row)->with('error', __('diag_referrers.errors.shut'));
    }

    public function reckon(ReferralRequest $request, string $diagReferrer): RedirectResponse
    {
        return $this->doing(function () use ($request, $diagReferrer) {
            $b = self::business();
            $v = $request->validated();
            $referral = Referrals::write($b, Referrers::find($b, $diagReferrer), (string) $v['until'], (int) $v['seen'], (string) $v['form_key'], (string) $request->user()->getKey());

            return redirect()->route('panel.diag_referrers.referral', $referral)->with('success', __('diag_referrers.done.reckoned'));
        });
    }

    public function referral(string $referral): View
    {
        $row = $this->oneReferral($referral);
        $row->load(['referrer', 'voucher:id,number', 'lines.bill:id,number,day']);

        return view('diag_referrers::referral', ['referral' => $row, 'mayManage' => Access::allows('health.diagnostic.referrer.manage'),
            'rows' => $row->lines->groupBy(fn ($l) => $l->bill_id.$l->kind)->map(fn ($g) => ['label' => $g[0]->bill->label(), 'day' => $g[0]->bill->day, 'n' => (int) $g[0]->bill->number, 'tests' => $g->count(), 'base' => (int) $g->sum('base_paisa'), 'fee' => (int) $g->sum('fee_paisa'), 'back' => $g[0]->kind === 'fee' ? null : $g[0]->kind])->sortBy([['day', 'asc'], ['n', 'asc']])->values()->all()]);
    }

    public function undo(ReferralRequest $request, string $referral): RedirectResponse
    {
        return $this->doing(function () use ($request, $referral) {
            VoucherAccess::assertMayTakeBack();
            $row = $this->oneReferral($referral);
            Referrals::undo($row, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.diag_referrers.show', $row->referrer_id)->with('success', __('diag_referrers.done.undone'));
        });
    }

    public function give(ReferralRequest $request, string $diagReferrer): RedirectResponse
    {
        return $this->doing(function () use ($request, $diagReferrer) {
            $b = self::business();
            $v = $request->validated();
            $pay = Referrals::give($b, Referrers::find($b, $diagReferrer), Money::toPaisa((string) $v['amount']), ['account_id' => (string) $v['account_id'], 'day' => (string) $v['day'], 'form_key' => (string) $v['form_key']], (string) $request->user()->getKey());

            return redirect()->route('panel.diag_referrers.show', $pay->referrer_id)->with('success', __('diag_referrers.done.given'));
        });
    }

    public function undoPay(ReferralRequest $request, string $pay): RedirectResponse
    {
        return $this->doing(function () use ($request, $pay) {
            VoucherAccess::assertMayTakeBack();
            $row = $this->onePay($pay);
            Referrals::undoPay($row, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.diag_referrers.show', $row->referrer_id)->with('success', __('diag_referrers.done.pay_undone'));
        });
    }

    /** The slip of money given: name, day and sum. */
    public function slip(string $pay): View
    {
        $b = self::business();
        $row = $this->onePay($pay)->load(['referrer', 'voucher:id,number']);
        $layout = PrintLayout::for($b, 'receipt', null, 'a4');

        return view('diag_referrers::print.slip', ['layout' => $layout, 'title' => __('diag_referrers.slip.title', [], $layout['language']), 'docNumber' => PrintLayout::num($layout, (string) $row->voucher?->number), 'docDate' => PrintLayout::date($layout, $row->day), 'pay' => $row]);
    }

    /** His account by day: number of the bill and sum, never whose and never which test. */
    public function statement(Request $request, string $diagReferrer): View|Response
    {
        $b = self::business();
        $row = Referrers::find($b, $diagReferrer);
        abort_unless(ReferralGate::open($b) || Referrals::any($b), 404);
        $period = ReportPeriod::fromRequest($request);
        $entry = ReportRegistry::find(ReferralReport::REPORT);
        $statement = Referrals::statement($b, $row, $period->from->toDateString(), $period->to->toDateString());
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return ReferralReport::respond($b, $request->user(), $entry, $period, $row, $statement, $format);
        }

        return view('diag_referrers::statement', ['diagReferrer' => $row, 'entry' => $entry, 'period' => $period, 'columns' => ReferralReport::columns(), 'rows' => ReferralReport::rows($statement), 'totals' => ReferralReport::after($statement), 'statement' => $statement]);
    }

    private function oneReferral(string $id): DiagReferral
    {
        return Referrals::referrals(self::business())->findOrFail($id);
    }

    private function onePay(string $id): DiagReferralPay
    {
        return Referrals::pays(self::business())->findOrFail($id);
    }
}
