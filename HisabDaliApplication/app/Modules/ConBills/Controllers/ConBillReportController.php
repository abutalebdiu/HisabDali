<?php

namespace App\Modules\ConBills\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ConBills\Models\ConDeduction;
use App\Modules\ConBills\Requests\StepRequest;
use App\Modules\ConBills\Support\BillException;
use App\Modules\ConBills\Support\BillReports;
use App\Modules\ConBills\Support\BillSettings;
use App\Modules\ConBills\Support\Deductions;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Vouchers\Support\VoucherAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M45.05 For the desk and the accountant: passed bills of a time, what clients owe by age, what they took off as VAT and income tax, and settling that. Added by hand (batch 28). */
class ConBillReportController extends Controller
{
    use ForContractor;

    /** Passed bills of a time. */
    public function bills(Request $request): View|Response
    {
        $period = ReportPeriod::fromRequest($request, 'this_fy');
        $sheet = BillReports::bills(self::business(), $period->from->toDateString(), $period->to->toDateString());

        return BillReports::export($request, BillReports::BILLS, fn () => $sheet, $period) ?? view('con_bills::report', ['entry' => ReportRegistry::find(BillReports::BILLS), 'period' => $period, 'at' => 'report'] + $sheet);
    }

    public function dues(Request $request): View|Response
    {
        $dues = BillReports::dueRows(self::business());

        return BillReports::export($request, BillReports::DUES, fn () => BillReports::dues($dues['rows'])) ?? view('con_bills::dues', $dues + ['formats' => BillReports::formats($request, BillReports::DUES)]);
    }

    public function deductions(Request $request): View|Response
    {
        $business = self::business();
        $period = ReportPeriod::fromRequest($request, 'this_fy');
        $kind = in_array($request->query('kind'), ConDeduction::KINDS, true) ? (string) $request->query('kind') : null;
        $missing = $request->boolean('missing');
        $rows = BillReports::deductionRows($business, $period->from->toDateString(), $period->to->toDateString(), $kind, $missing);

        return BillReports::export($request, BillReports::TAKEN, fn () => BillReports::deductions($rows), $period)
            ?? view('con_bills::deductions.index', ['entry' => ReportRegistry::find(BillReports::TAKEN), 'period' => $period, 'kind' => $kind, 'missing' => $missing, 'rows' => $rows, 'sums' => BillReports::deductionSums($rows), 'years' => BillReports::years($business), 'decided' => BillSettings::isDecided($business)]);
    }

    /** Rows that stand apart, to tick and settle. */
    public function settleForm(Request $request): View
    {
        $business = self::business();
        $kind = $request->query('kind') === 'tax' ? 'tax' : 'vat';

        return view('con_bills::deductions.settle', ['kind' => $kind, 'rows' => Deductions::seen($business)->where('kind', $kind)->where('treat', BillSettings::APART)->whereNull('settled_entry_id')->with(['project', 'entry'])->get()->sortBy(fn ($d) => $d->entry->day->toDateString())->values()->take(200),
            'key' => (string) old('form_key', Str::uuid()), 'today' => BillSettings::today(), 'owner' => $kind === 'tax' && VoucherAccess::isOwner(), 'decided' => BillSettings::isDecided($business)]);
    }

    public function settle(StepRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $to = (string) $request->validated('to');

            // What goes to the owner's own account is the owner's step.
            if ($to === 'owner' && ! VoucherAccess::isOwner()) {
                throw new BillException('owner_only', [], 'to');
            }

            $entry = Deductions::settle(self::business(), (string) $request->validated('kind'), array_values((array) $request->validated('ids')), $to, (string) $request->validated('day'), $request->validated('words'), (string) $request->validated('form_key'), (string) $request->user()->getKey());

            return redirect()->route('panel.con_bills.money.show', $entry)->with('success', __('con_bills.done.settled'));
        });
    }
}
