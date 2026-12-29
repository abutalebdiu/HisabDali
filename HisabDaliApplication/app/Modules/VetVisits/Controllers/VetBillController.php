<?php

namespace App\Modules\VetVisits\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Repairs\Support\Parts;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Vat\Support\VatBook;
use App\Modules\VetAnimals\Controllers\VetPages;
use App\Modules\VetAnimals\Support\Animals;
use App\Modules\VetVisits\Models\VetVisit;
use App\Modules\VetVisits\Requests\VetBillRequest;
use App\Modules\VetVisits\Support\VetSettings;
use App\Modules\VetVisits\Support\VisitBills;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\View\View;

/** M78.02, M78.04 Bills of visits: what waits for one, what was billed, who owes, and the bill itself. Written by hand (batch 45): Support\VisitBills does the work. */
class VetBillController extends Controller
{
    use VetPages;

    public const TABS = ['waiting', 'billed', 'owed'];

    public function index(Request $request): View
    {
        $business = self::business();
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'waiting';
        $with = ['party:id,name,village', 'animals'];
        $size = (int) VetSettings::get('per_page');

        if ($tab === 'owed') {
            // Whether something is owed is worked out from the sales and what was collected for them.
            $all = VisitBills::billed($business)->whereHas('bill.voucher', fn ($q) => $q->where('due_paisa', '>', 0))->with($with)->limit(2000)->get();
            $sums = VisitBills::figures($business, $all);
            $all = $all->filter(fn (VetVisit $v) => ($sums[(string) $v->getKey()]['open'] ?? 0) > 0)->values();
            $page = Paginator::resolveCurrentPage();
            $visits = (new LengthAwarePaginator($all->forPage($page, $size)->values(), $all->count(), $size, $page, ['path' => $request->url()]))->withQueryString();
            $owed = array_sum(array_column($sums, 'open'));
        } else {
            $visits = ($tab === 'billed' ? VisitBills::billed($business) : VisitBills::waiting($business))->with($with)->paginate($size)->withQueryString();
            $sums = VisitBills::figures($business, $visits->items());
        }

        return view('vet_visits::bills', ['tab' => $tab, 'visits' => $visits, 'money' => $sums, 'owed' => $owed ?? null, 'waits' => VisitBills::waiting($business)->count()]);
    }

    public function create(VetVisit $vetVisit): View|RedirectResponse
    {
        $business = self::business();

        if (VisitBills::of($vetVisit) !== null || $vetVisit->state === VetVisit::CANCELLED || $vetVisit->day->toDateString() > Animals::today()) {
            return redirect()->route('panel.vet_visits.show', $vetVisit)->with('error', __('vet_visits.errors.'.(VisitBills::of($vetVisit) !== null ? 'billed' : ($vetVisit->state === VetVisit::CANCELLED ? 'state' : 'later')), ['state' => __('vet_visits.states.'.$vetVisit->state)]));
        }

        return view('vet_visits::bill', ['visit' => $vetVisit->load(['party', 'animals']), 'plan' => VisitBills::proposal($vetVisit), 'goods' => Parts::options($business, true), 'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business), 'owes' => max(0, SalesBook::receivable((string) $business->getKey(), (string) $vetVisit->party_id)), 'vat' => VatBook::enabled($business), 'key' => self::formKey(), 'today' => Animals::today()]);
    }

    public function store(VetBillRequest $request, VetVisit $vetVisit): RedirectResponse
    {
        return $this->doing(function () use ($request, $vetVisit) {
            $bill = VisitBills::write($vetVisit, $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.vet_visits.show', $vetVisit)->with('success', __('vet_visits.done.billed', ['no' => Display::digits((string) $bill->voucher->number)]));
        });
    }
}
