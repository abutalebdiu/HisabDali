<?php

namespace App\Modules\PressOutside\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Parties\Models\Party;
use App\Modules\PressOutside\Models\PressOutsideBill;
use App\Modules\PressOutside\Models\PressOutsideRow;
use App\Modules\PressOutside\Requests\BillRequest;
use App\Modules\PressOutside\Requests\ReasonRequest;
use App\Modules\PressOutside\Support\Outside;
use App\Modules\PressOutside\Support\OutsideBills;
use App\Modules\PressOutside\Support\OutsideList;
use App\Modules\PressOutside\Support\OutsideReport;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M46.05 Bills of suppliers for work done outside, what is owed to them, and the report. Added by hand (batch 29). */
class PressOutsideBillController extends Controller
{
    use RefusesOutside;

    public function suppliers(): View
    {
        $business = CurrentBusiness::get();

        return view('press_outside::suppliers', ['rows' => OutsideList::bySupplier($business), 'owed' => Suppliers::owedAll($business)]);
    }

    /** ?party=… and ?work=… to take only the rows of one paper as a start. */
    public function create(Request $request): View|RedirectResponse
    {
        $business = CurrentBusiness::get();
        $wanted = old('party_id', $request->query('party'));
        $party = Str::isUuid($wanted) ? Party::query()->find($wanted) : null;

        if ($party === null) {
            return redirect()->route('panel.press_outside.suppliers');
        }

        $work = Str::isUuid($request->query('work')) ? (string) $request->query('work') : null;

        return view('press_outside::bill', [
            'party' => $party, 'rows' => OutsideBills::open($business, (string) $party->getKey())->sortBy(fn (PressOutsideRow $r) => (string) $r->work_id === $work ? 0 : 1)->values(), 'work' => $work, 'accounts' => SalesBook::paymentAccounts($business), 'cash' => SalesBook::cashAccountId($business),
            'today' => PressSettings::today(), 'key' => (string) old('form_key', Str::uuid()), 'owed' => Suppliers::owed($business, (string) $party->getKey()),
        ]);
    }

    public function store(BillRequest $request): RedirectResponse
    {
        $party = Party::query()->findOrFail($request->validated('party_id'));

        return $this->trying(function () use ($request, $party) {
            $bill = OutsideBills::write(CurrentBusiness::get(), $party, $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.press_outside.bills.show', $bill)->with('success', __('press_outside.done.billed', ['party' => $party->name]));
        });
    }

    public function show(PressOutsideBill $bill): View
    {
        $bill->load(['party', 'voucher', 'rows.row.work', 'rows.row.job']);

        return view('press_outside::bill_show', ['bill' => $bill, 'owed' => Suppliers::owed(CurrentBusiness::get(), (string) $bill->party_id), 'manages' => ! VoucherAccess::ownerOnlyReverse() || VoucherAccess::isOwner()]);
    }

    public function undo(ReasonRequest $request, PressOutsideBill $bill): RedirectResponse
    {
        return $this->trying(function () use ($request, $bill) {
            VoucherAccess::assertMayTakeBack();
            OutsideBills::undo($bill, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.press_outside.bills.show', $bill)->with('success', __('press_outside.done.bill_undone'));
        });
    }

    /** Without the right to see prices the report is there without money. */
    public function report(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $by = in_array($request->query('by'), OutsideReport::BY, true) ? (string) $request->query('by') : OutsideReport::BY[0];
        $entry = ReportRegistry::find(OutsideReport::KEY);
        $money = Outside::seesMoney();
        $columns = OutsideReport::columns($by, $money);
        $data = OutsideReport::of($business, $by, $period->from->toDateString(), $period->to->toDateString(), $money);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return ReportExport::respond($business, $request->user(), $entry, $period, $columns, $data['rows'], $data['totals'], $format, $money);
        }

        return view('press_outside::report', ['entry' => $entry, 'period' => $period, 'by' => $by, 'columns' => $columns, 'rows' => $data['rows'], 'totals' => $data['totals']]);
    }
}
