<?php

namespace App\Modules\AdPackages\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AdPackages\Models\AdPackageOrder;
use App\Modules\AdPackages\Models\AdPackagePayment;
use App\Modules\AdPackages\Models\AdShop;
use App\Modules\AdPackages\Requests\AdPackageDecisionRequest;
use App\Modules\AdPackages\Support\AdPackageException;
use App\Modules\AdPackages\Support\AdPackageOrders;
use App\Modules\AdPackages\Support\AdPackages;
use App\Modules\AdPackages\Support\AdShops;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Ledger\Support\Money;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M80.12 Orders of packages for the finance admin (/admin/ad_package_orders): transaction IDs to compare, what runs, taking a package away, and money to give back by hand. Added by hand (batch 22), like AdOrderController. */
class AdPackageOrderController extends Controller
{
    public const TABS = ['check', 'back', 'running', 'paid', 'open', 'cancelled', 'all'];

    public function index(Request $request): View
    {
        $search = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 60) : '';
        $tab = in_array($request->query('show'), self::TABS, true) ? (string) $request->query('show') : ($search === '' ? 'check' : 'all');

        return view('ad_packages::admin.index', [
            'orders' => $this->of($tab)->search($search)->with(['business', 'payments'])->orderBy($tab === 'running' ? 'ends_at' : 'created_at', in_array($tab, ['check', 'back', 'running'], true) ? 'asc' : 'desc')->orderBy('id')->paginate((int) AdSettings::get('per_page'))->withQueryString(),
            'tab' => $tab, 'search' => $search, 'counts' => collect(self::TABS)->mapWithKeys(fn (string $t) => [$t => $this->of($t)->count()])->all(),
        ]);
    }

    public function show(string $order): View
    {
        $row = AdPackageOrder::query()->with(['business.owner', 'user', 'category.parent', 'payments.decider', 'payments.onlinePayment.refunds', 'backBy'])->findOrFail($order);

        return view('ad_packages::admin.show', [
            'order' => $row, 'pending' => $row->waiting(), 'unused' => AdPackageOrders::unused($row), 'running' => AdPackages::running((string) $row->business_id),
            'others' => AdPackageOrder::query()->where('business_id', $row->business_id)->whereKeyNot($row->getKey())->with('payments')->orderByDesc('created_at')->limit(20)->get(),
            'used' => AdPackages::used((string) $row->business_id), 'shop' => AdShop::query()->where('business_id', $row->business_id)->first(),
        ]);
    }

    public function approve(AdPackageDecisionRequest $request, string $order): RedirectResponse
    {
        $data = $request->validated();

        return $this->act($order, 'approved', fn (AdPackageOrder $row) => AdPackageOrders::approve($this->pending($row), Money::toPaisa((string) $data['amount_received']), $data['note'] ?? null, $data['txn_id_corrected'] ?? null, $this->admin($request)));
    }

    public function reject(AdPackageDecisionRequest $request, string $order): RedirectResponse
    {
        return $this->act($order, 'rejected', fn (AdPackageOrder $row) => AdPackageOrders::reject($this->pending($row), (string) $request->validated('reject_reason'), $this->admin($request)));
    }

    public function revoke(AdPackageDecisionRequest $request, string $order): RedirectResponse
    {
        return $this->act($order, 'revoked', fn (AdPackageOrder $row) => AdPackageOrders::revoke($row, (string) $request->validated('revoke_reason'), $this->admin($request)));
    }

    public function giveBack(AdPackageDecisionRequest $request, string $order): RedirectResponse
    {
        return $this->act($order, 'given_back', fn (AdPackageOrder $row) => AdPackageOrders::giveBack($row, (string) $request->validated('reference'), $this->admin($request)));
    }

    public function waive(AdPackageDecisionRequest $request, string $order): RedirectResponse
    {
        return $this->act($order, 'waived', fn (AdPackageOrder $row) => AdPackageOrders::waive($row, (string) $request->validated('waive_reason'), $this->admin($request)));
    }

    /** The words of the shop's page break the rules. */
    public function words(AdPackageDecisionRequest $request, string $order): RedirectResponse
    {
        return $this->act($order, 'words_down', function (AdPackageOrder $row) use ($request) {
            $shop = AdShop::query()->where('business_id', $row->business_id)->whereNotNull('about')->with('business')->firstOrFail();
            AdShops::takeDown($shop, (string) $request->validated('words_reason'));
        });
    }

    /** @throws AdPackageException decided */
    private function pending(AdPackageOrder $row): AdPackagePayment
    {
        return $row->waiting() ?? throw new AdPackageException('decided', field: 'state');
    }

    private function admin(Request $request): string
    {
        return (string) $request->user('admin')->getKey();
    }

    private function act(string $id, string $done, Closure $step): RedirectResponse
    {
        $row = AdPackageOrder::query()->with('payments')->findOrFail($id);
        $to = redirect()->route('admin.ad_package_orders.show', $row);

        try {
            $step($row);
        } catch (AdPackageException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $to->with('success', __('ad_package.done.'.$done));
    }

    /** @return Builder<AdPackageOrder> */
    private function of(string $tab): Builder
    {
        $waits = fn ($q) => $q->where('status', AdPackagePayment::PENDING);

        return match ($tab) {
            'check' => AdPackageOrder::query()->where('state', AdPackageOrder::OPEN)->whereHas('payments', $waits),
            'back' => AdPackageOrder::query()->where('back_state', AdPackageOrder::DUE),
            'running' => AdPackageOrder::query()->running(),
            'open' => AdPackageOrder::query()->where('state', AdPackageOrder::OPEN)->whereDoesntHave('payments', $waits),
            'paid', 'cancelled' => AdPackageOrder::query()->where('state', $tab),
            default => AdPackageOrder::query(),
        };
    }
}
