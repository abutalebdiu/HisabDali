<?php

namespace App\Modules\Trips\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Trips\Models\TripLoad;
use App\Modules\Trips\Requests\MoneyRequest;
use App\Modules\Trips\Support\TripBook;
use App\Modules\Trips\Support\TripDues;
use App\Modules\Trips\Support\TripSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M39.04 Customers with trips that are not paid: who, for which loads, one sum for several of them, and one bill on paper. Added by hand (batch 24). */
class TripCustomerController extends Controller
{
    use Refuses;

    public function index(): View
    {
        $rows = TripDues::customers((string) CurrentBusiness::id());

        return view('trips::customers.index', ['rows' => $rows, 'owed' => array_sum(array_column($rows, 'owed')), 'ahead' => array_sum(array_column($rows, 'ahead'))]);
    }

    public function show(Request $request, Party $party): View
    {
        $id = (string) CurrentBusiness::id();
        $open = $request->query('show') !== 'all';
        $loads = TripDues::loads($id, (string) $party->getKey(), $open);

        return view('trips::customers.show', [
            'party' => $party, 'open' => $open, 'loads' => $loads, 'owed' => (int) $loads->sum(fn (TripLoad $l) => max(0, $l->money['owed'])), 'ahead' => (int) $loads->sum(fn (TripLoad $l) => max(0, -$l->money['owed'])),
            'all' => TripDues::all($id, (string) $party->getKey()), 'accounts' => MoneyAccounts::options(), 'today' => TripSettings::today(), 'key' => (string) Str::uuid(),
        ]);
    }

    /** One sum for the loads that are ticked, or for all that are open. */
    public function take(MoneyRequest $request, Party $party): RedirectResponse
    {
        return $this->doing(function () use ($request, $party) {
            $business = CurrentBusiness::get();
            $loads = array_values((array) $request->validated('loads'));
            $loads = $loads !== [] ? $loads : TripDues::loads((string) $business->getKey(), (string) $party->getKey(), true)->map(fn (TripLoad $l) => (string) $l->getKey())->all();
            $count = TripBook::spread($business, (string) $party->getKey(), $loads, (string) $request->validated('day'), $request->amount(), (string) $request->validated('account_id'), (string) $request->validated('key'), (string) $request->user()->getKey());

            return redirect()->route('panel.trips.customer', $party)->with('success', $count === 0 ? __('trips.done.before') : __('trips.done.taken', ['amount' => Money::show($request->amount()), 'name' => $party->name, 'count' => Display::number($count)]));
        }, 'amount');
    }

    /** The bill for the loads that are ticked. */
    public function pick(Request $request, Party $party): RedirectResponse
    {
        $ticked = array_slice(array_values(array_filter((array) $request->input('loads'), fn ($id) => is_string($id) && Str::isUuid($id))), 0, (int) TripSettings::get('bill_max'));

        return redirect()->route('panel.trips.bill', [$party] + ($ticked === [] ? [] : ['loads' => $ticked]));
    }

    /** One paper for the loads that are ticked, or for all that are open. */
    public function bill(Request $request, Party $party): View|RedirectResponse
    {
        $ticked = array_values(array_filter((array) $request->query('loads'), fn ($id) => is_string($id) && Str::isUuid($id)));
        $loads = TripDues::loads((string) CurrentBusiness::id(), (string) $party->getKey(), $ticked === [])->filter(fn (TripLoad $l) => $l->money['posted'] && ($ticked === [] || in_array((string) $l->getKey(), $ticked, true)))
            ->sortBy(fn (TripLoad $l) => [$l->money['on'], $l->challan_no])->take((int) TripSettings::get('bill_max'))->values();

        if ($loads->isEmpty()) {
            return redirect()->route('panel.trips.customer', $party)->with('error', __('trips.errors.nothing_owed'));
        }

        $paper = in_array($request->query('paper'), TripSettings::PAPERS, true) ? (string) $request->query('paper') : null;
        $layout = PrintLayout::for(CurrentBusiness::get(), 'invoice', null, $paper);

        return view('trips::customers.bill', [
            'layout' => $layout, 'title' => __('trips.bill.title', [], $layout['language']), 'docNumber' => '', 'docDate' => now('Asia/Dhaka')->format('d/m/Y'), 'party' => $party, 'loads' => $loads, 'paper' => $layout['paper'], 'papers' => TripSettings::PAPERS, 'ticked' => $ticked,
            'sums' => collect(['freight', 'reduced', 'paid', 'owed'])->mapWithKeys(fn (string $k) => [$k => (int) $loads->sum(fn (TripLoad $l) => $l->money[$k])])->all(),
        ]);
    }
}
