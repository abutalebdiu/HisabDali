<?php

namespace App\Modules\SalonCommission\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Budgets\Support\Months as MonthDays;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\SalonCommission\Models\CommissionChange;
use App\Modules\SalonCommission\Models\CommissionMonth;
use App\Modules\SalonCommission\Models\CommissionRule;
use App\Modules\SalonCommission\Requests\CommissionChangeRequest;
use App\Modules\SalonCommission\Requests\CommissionReasonRequest;
use App\Modules\SalonCommission\Support\CommissionReport;
use App\Modules\SalonCommission\Support\Months;
use App\Modules\SalonCommission\Support\Payments;
use App\Modules\SalonCommission\Support\Sheets;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Modules\SalonServices\Support\Staff;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M42.04 The commission of a month: everybody, one person, more or less by hand, closing and opening again; and the own page of a staff member. Added by hand (batch 26). */
class CommissionController extends Controller
{
    use RefusesCommission;

    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $month = $this->month($request);
        $closed = Sheets::closed($business, $month);
        $rows = Sheets::month($business, $month, $closed);

        if (filled($format = $request->query('export')) && is_string($format)) {
            return CommissionReport::month($business, $request->user(), $month, $rows, $closed !== null, $format);
        }

        $last = Months::lastClosed($business);

        return view('salon_commission::months.index', [
            'month' => $month, 'closed' => $closed?->load('closer:id,name'), 'rows' => $rows, 'total' => array_sum(array_column($rows, 'total')), 'hasRules' => CommissionRule::query()->standing()->exists(), 'anyStaff' => SalonStaff::query()->where('active', true)->exists(),
            'mayClose' => $closed === null && ($last === null || $month > $last) && Months::mayClose($month), 'passed' => $closed === null && $last !== null && $month <= $last, 'mayOpen' => $closed !== null && $month === $last,
            'nameless' => Sheets::nameless($business, MonthDays::first($month), MonthDays::last($month)), 'owed' => array_sum(array_filter(Payments::open($business), fn (int $n) => $n > 0)), 'formats' => $rows === [] ? [] : $this->formats($request, CommissionReport::MONTH),
        ]);
    }

    public function show(Request $request, SalonStaff $salonStaff): View|Response
    {
        $business = CurrentBusiness::get();
        $month = $this->month($request);
        $data = $this->one($business, $salonStaff, $month);

        if (filled($format = $request->query('export')) && is_string($format)) {
            return CommissionReport::staff($business, $request->user(), $salonStaff, $month, $data['lines'], $data['changes'], $data['sum'], $data['closed'] !== null, $format);
        }

        $last = Months::lastClosed($business);

        return view('salon_commission::months.show', $data + ['month' => $month, 'staff' => $salonStaff, 'mayChange' => $last === null || $month > $last, 'formKey' => (string) Str::uuid(), 'formats' => $data['sum'] === null ? [] : $this->formats($request, CommissionReport::STAFF)]);
    }

    /** The own commission of the person behind the login; nobody else's, whatever is asked. */
    public function mine(Request $request): View
    {
        $me = Staff::behind(CurrentBusiness::membership()) ?? abort(404);
        $business = CurrentBusiness::get();
        $month = $this->month($request);

        return view('salon_commission::mine.index', $this->one($business, $me, $month) + ['month' => $month, 'staff' => $me, 'open' => Payments::open($business, [(string) $me->getKey()])[(string) $me->getKey()] ?? 0]);
    }

    public function close(Request $request): RedirectResponse
    {
        $month = MonthDays::parse($request->input('month')) ?? abort(404);

        return $this->doing(function () use ($request, $month) {
            Months::close(CurrentBusiness::get(), $month, (int) $request->input('seen'), (string) $request->user()->getKey());

            return redirect()->route('panel.salon_commission.index', ['month' => $month])->with('success', __('salon_commission.done.closed', ['month' => MonthDays::label($month)]));
        });
    }

    public function open(CommissionReasonRequest $request, CommissionMonth $month): RedirectResponse
    {
        return $this->doing(function () use ($request, $month) {
            VoucherAccess::assertMayTakeBack();
            Months::open($month, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.salon_commission.index', ['month' => $month->month])->with('success', __('salon_commission.done.opened', ['month' => MonthDays::label((string) $month->month)]));
        });
    }

    public function change(CommissionChangeRequest $request, SalonStaff $salonStaff): RedirectResponse
    {
        return $this->doing(function () use ($request, $salonStaff) {
            $month = (string) $request->validated('month');
            Months::change(CurrentBusiness::get(), $salonStaff, $month, $request->paisa(), (string) $request->validated('reason'), strtolower((string) $request->validated('form_key')), (string) $request->user()->getKey());

            return redirect()->route('panel.salon_commission.show', [$salonStaff, 'month' => $month])->with('success', __('salon_commission.done.changed'));
        });
    }

    public function unchange(Request $request, CommissionChange $change): RedirectResponse
    {
        return $this->doing(function () use ($request, $change) {
            Months::unchange($change, (string) $request->user()->getKey());

            return redirect()->route('panel.salon_commission.show', [$change->staff_id, 'month' => $change->month])->with('success', __('salon_commission.done.unchanged'));
        });
    }

    /** @return array{closed: ?CommissionMonth, sum: ?array<string, mixed>, lines: list<array<string, mixed>>, changes: Collection<int, CommissionChange>} */
    private function one(Business $business, SalonStaff $staff, string $month): array
    {
        $closed = Sheets::closed($business, $month);

        return ['closed' => $closed, 'sum' => Sheets::month($business, $month, $closed, (string) $staff->getKey())[0] ?? null, 'lines' => Sheets::lines($business, $staff, $month, $closed), 'changes' => Sheets::changes($staff, $month)];
    }

    private function month(Request $request): string
    {
        $month = MonthDays::parse($request->query('month')) ?? MonthDays::now();

        return $month <= MonthDays::now() && $month >= MonthDays::add(MonthDays::now(), -60) ? $month : MonthDays::now();
    }

    /** @return list<string> */
    private function formats(Request $request, string $key): array
    {
        return ReportAccess::exportFormats(CurrentBusiness::get(), $request->user(), ReportRegistry::find($key));
    }
}
