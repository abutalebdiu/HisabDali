<?php

namespace App\Modules\SalonPackages\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\SalonPackages\Controllers\Concerns\SaysNo;
use App\Modules\SalonPackages\Models\SalonPackage;
use App\Modules\SalonPackages\Models\SalonPlan;
use App\Modules\SalonPackages\Models\SalonPlanEvent;
use App\Modules\SalonPackages\Requests\SalonGiveBackRequest;
use App\Modules\SalonPackages\Requests\SalonReasonRequest;
use App\Modules\SalonPackages\Support\Packages;
use App\Modules\SalonPackages\Support\PlanMoney;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M42.03 Packages sold: what is left in them, longer, given back, taken as income, and undoing that. Added by hand (batch 26). */
class SalonPackageController extends Controller
{
    use SaysNo;

    /** over: past its last day with something left in it; closed: given back, taken as income or undone. */
    private const FILTERS = ['running', 'over', 'finished', 'closed'];

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $show = in_array($request->query('show'), self::FILTERS, true) ? (string) $request->query('show') : 'running';
        $words = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
        $today = PlanMoney::today();
        $like = '%'.addcslashes(mb_strtolower($words), '\\%_').'%';

        $rows = SalonPackage::query()->with(['party:id,name', 'lines.service'])
            ->when($show === 'running', fn ($q) => $q->running()->where(fn ($w) => $w->whereNull('ends_on')->orWhere('ends_on', '>=', $today)))
            ->when($show === 'over', fn ($q) => $q->running()->where('ends_on', '<', $today))
            ->when($show === 'finished', fn ($q) => $q->where('state', SalonPackage::FINISHED))
            ->when($show === 'closed', fn ($q) => $q->whereIn('state', [SalonPackage::RETURNED, SalonPackage::ENDED, SalonPackage::REVERSED]))
            ->when($words !== '', fn ($q) => $q->where(fn ($w) => $w->whereRaw('lower(salon_packages.name) like ?', [$like])->orWhereHas('party', fn ($p) => $p->whereRaw('lower(name) like ?', [$like]))))
            ->when($show === 'running' || $show === 'over', fn ($q) => $q->orderByRaw('ends_on nulls last'))->orderByDesc('sold_on')->orderByDesc('created_at')->paginate(30)->withQueryString();

        return view('salon_packages::index', [
            'rows' => $rows, 'show' => $show, 'filters' => self::FILTERS, 'words' => $words, 'owed' => Packages::owed($business), 'books' => Packages::ledgerOwed($business),
            'over' => SalonPackage::query()->running()->where('ends_on', '<', $today)->count(), 'offers' => SalonPlan::query()->active()->exists(),
        ]);
    }

    public function show(SalonPackage $salonPackage): View
    {
        $business = CurrentBusiness::get();
        $salonPackage->load(['party', 'lines.service', 'voucher', 'creator:id,name']);

        return view('salon_packages::show', [
            'package' => $salonPackage, 'uses' => $salonPackage->uses()->with(['line.service', 'billLine.staff', 'billLine.bill.voucher'])->orderByDesc('day')->orderByDesc('created_at')->get(),
            'events' => $salonPackage->events()->with('creator:id,name')->orderByDesc('created_at')->get(), 'proposal' => Packages::proposal($salonPackage),
            'due' => PlanMoney::due($business, (string) $salonPackage->party_id), 'accounts' => SalesBook::paymentAccounts($business), 'cash' => SalesBook::cashAccountId($business),
        ]);
    }

    /** What the customer takes home: what is in it, till when. */
    public function print(SalonPackage $salonPackage): View
    {
        $layout = PrintLayout::for(CurrentBusiness::get(), 'receipt');

        return view('salon_packages::print', ['layout' => $layout, 'package' => $salonPackage->load(['party', 'lines.service', 'voucher']), 'title' => __('salon_packages.print_title', [], $layout['language']),
            'docNumber' => (string) $salonPackage->voucher?->number, 'docDate' => PrintLayout::num($layout, $salonPackage->sold_on->format('d-m-Y'))]);
    }

    public function longer(SalonReasonRequest $request, SalonPackage $salonPackage): RedirectResponse
    {
        return $this->trying(function () use ($request, $salonPackage) {
            $event = Packages::longer($salonPackage, (string) $request->validated('ends_on'), $request->validated('reason'), (string) $request->user()->getKey());

            return $this->to($salonPackage, 'longer', ['date' => Display::date($event->ends_on)]);
        });
    }

    public function back(SalonGiveBackRequest $request, SalonPackage $salonPackage): RedirectResponse
    {
        return $this->trying(function () use ($request, $salonPackage) {
            Packages::back($salonPackage, $request->validated(), (string) $request->user()->getKey());

            return $this->to($salonPackage, 'back');
        });
    }

    public function income(SalonReasonRequest $request, SalonPackage $salonPackage): RedirectResponse
    {
        return $this->trying(function () use ($request, $salonPackage) {
            Packages::asIncome($salonPackage, $request->validated('reason'), (string) $request->user()->getKey());

            return $this->to($salonPackage, 'income');
        });
    }

    /** The last giving back or taking as income was a mistake. */
    public function undo(SalonReasonRequest $request, SalonPackage $salonPackage): RedirectResponse
    {
        return $this->trying(function () use ($request, $salonPackage) {
            $event = $salonPackage->events()->whereNull('undone_at')->whereIn('kind', [SalonPlanEvent::BACK, SalonPlanEvent::INCOME])->latest()->firstOrFail();
            $event->voucher === null || VoucherAccess::assertMayTakeBack();
            $event->voucher === null ? Packages::reopen($event) : Vouchers::reverse($event->voucher, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return $this->to($salonPackage, 'undone');
        });
    }

    private function to(SalonPackage $package, string $done, array $values = []): RedirectResponse
    {
        return redirect()->route('panel.salon_packages.show', $package)->with('success', __('salon_packages.done.'.$done, $values));
    }
}
