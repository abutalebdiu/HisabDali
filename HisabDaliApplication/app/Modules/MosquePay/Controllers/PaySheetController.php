<?php

namespace App\Modules\MosquePay\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Support\Money;
use App\Modules\MosquePay\Models\MosqueWage;
use App\Modules\MosquePay\Requests\PayRequest;
use App\Modules\MosquePay\Support\MosquePay;
use App\Modules\MosquePay\Support\PayHouses;
use App\Modules\MosquePay\Support\PaySettings;
use App\Modules\MosquePay\Support\Wages;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M48.03 The pay of a month for everybody on one page, and the same on paper to sign. Added by hand (batch 30). */
class PaySheetController extends Controller
{
    use PayPages;

    public function show(Request $request): View
    {
        $month = $this->month($request);
        $business = self::business();
        $today = CarbonImmutable::parse(MosquePay::today());
        $first = CarbonImmutable::parse($month.'-01');
        $end = $first->endOfMonth()->startOfDay();
        $rows = Wages::sheet($business, $month);

        return view('mosque_pay::sheet', [
            'month' => $month, 'rows' => $rows, 'open' => array_values(array_filter($rows, fn (array $r) => $r['wage'] === null)), 'written' => array_values(array_filter($rows, fn (array $r) => $r['wage'] !== null)),
            'before' => $first->subMonth()->format('Y-m'), 'after' => $month < $today->format('Y-m') ? $first->addMonth()->format('Y-m') : null, 'day' => $end->lt($today) ? $end->toDateString() : $today->toDateString(),
            'own' => MosquePay::own($business), 'manage' => self::mayManage(), 'mayUndo' => self::mayUndo(), 'formKey' => (string) Str::uuid(),
        ]);
    }

    public function store(PayRequest $request): RedirectResponse
    {
        $month = (string) $request->validated('month');

        return $this->doing(function () use ($request, $month) {
            $done = Wages::write(self::business(), $month, $request->wages(), ['day' => (string) $request->validated('day'), 'key' => $request->key()], (string) $request->user()->getKey());

            return redirect()->to(PayHouses::route('sheet', ['month' => $month]))->with('success', PayHouses::say('done.written', ['month' => MosquePay::month($month), 'count' => Display::number($done->count()), 'sum' => Money::show((int) $done->sum('total_paisa'))]));
        }, PayHouses::route('sheet', ['month' => $month]));
    }

    /** The written pay of a month, with a place to sign. */
    public function paper(Request $request): View
    {
        $month = $this->month($request);
        $layout = PrintLayout::for(self::business(), 'receipt', null, 'a4');
        $rows = array_values(array_filter(Wages::sheet(self::business(), $month), fn (array $r) => $r['wage'] !== null));

        return view('mosque_pay::print.sheet', ['layout' => $layout, 'title' => PayHouses::say('sheet.paper', ['month' => MosquePay::month($month, $layout['language'])], $layout['language']), 'docNumber' => '', 'docDate' => PrintLayout::date($layout, MosquePay::today()), 'rows' => $rows, 'month' => $month]);
    }

    public function undo(PayRequest $request, MosqueWage $wage): RedirectResponse
    {
        $back = PayHouses::route('sheet', ['month' => $wage->month]);

        return $this->doing(function () use ($request, $wage, $back) {
            VoucherAccess::assertMayTakeBack();
            Wages::undo($wage, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->to($back)->with('success', PayHouses::say('done.wage_undone'));
        }, $back);
    }

    /** ?month=2026-11; else the month before while somebody waits for it, else this one. */
    private function month(Request $request): string
    {
        $today = CarbonImmutable::parse(MosquePay::today());
        $asked = $request->query('month');

        if (is_string($asked) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $asked) && $asked <= $today->format('Y-m') && $asked >= $today->subMonths((int) PaySettings::get('months_back'))->format('Y-m')) {
            return $asked;
        }

        $last = $today->subMonthNoOverflow()->format('Y-m');

        return collect(Wages::sheet(self::business(), $last))->contains(fn (array $r) => $r['wage'] === null && $r['pay'] !== null) ? $last : $today->format('Y-m');
    }
}
