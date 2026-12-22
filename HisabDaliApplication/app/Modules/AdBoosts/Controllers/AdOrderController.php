<?php

namespace App\Modules\AdBoosts\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AdBoosts\Models\AdOrder;
use App\Modules\AdBoosts\Models\AdOrderPayment;
use App\Modules\AdBoosts\Requests\AdOrderDecisionRequest;
use App\Modules\AdBoosts\Support\AdBoostException;
use App\Modules\AdBoosts\Support\AdBoosts;
use App\Modules\AdBoosts\Support\AdOrders;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Ledger\Support\Money;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M80.11 Paid orders of ads for the finance admin (/admin/ad_orders): transaction IDs to compare, what is paid, and money to give back by hand. Added by hand (batch 20). */
class AdOrderController extends Controller
{
    public const TABS = ['check', 'back', 'paid', 'open', 'cancelled', 'all'];

    public function index(Request $request): View
    {
        $search = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 60) : '';
        $tab = in_array($request->query('show'), self::TABS, true) ? (string) $request->query('show') : ($search === '' ? 'check' : 'all');

        return view('ad_boosts::admin.index', [
            'orders' => $this->of($tab)->search($search)->with(['user', 'payments'])->orderBy('created_at', in_array($tab, ['check', 'back'], true) ? 'asc' : 'desc')->orderBy('id')->paginate((int) AdSettings::get('per_page'))->withQueryString(),
            'tab' => $tab, 'search' => $search, 'counts' => collect(self::TABS)->mapWithKeys(fn (string $t) => [$t => $this->of($t)->count()])->all(),
        ]);
    }

    public function show(string $order): View
    {
        $row = AdOrder::query()->with(['user', 'ad.category.parent', 'priceCategory.parent', 'payments.decider', 'payments.onlinePayment.refunds', 'backBy'])->findOrFail($order);

        return view('ad_boosts::admin.show', ['order' => $row, 'pending' => $row->waiting(), 'unused' => $row->isPaid() && $row->back_state === null ? AdBoosts::unused($row, $row->ad) : 0]);
    }

    public function approve(AdOrderDecisionRequest $request, string $order): RedirectResponse
    {
        $data = $request->validated();

        return $this->act($order, 'approved', fn (AdOrder $row) => AdOrders::approve($this->pending($row), Money::toPaisa((string) $data['amount_received']), $data['note'] ?? null, $data['txn_id_corrected'] ?? null, (string) $request->user('admin')->getKey()));
    }

    public function reject(AdOrderDecisionRequest $request, string $order): RedirectResponse
    {
        return $this->act($order, 'rejected', fn (AdOrder $row) => AdOrders::reject($this->pending($row), (string) $request->validated('reject_reason'), (string) $request->user('admin')->getKey()));
    }

    public function giveBack(AdOrderDecisionRequest $request, string $order): RedirectResponse
    {
        return $this->act($order, 'given_back', fn (AdOrder $row) => AdOrders::giveBack($row, (string) $request->validated('reference'), (string) $request->user('admin')->getKey()));
    }

    public function waive(AdOrderDecisionRequest $request, string $order): RedirectResponse
    {
        return $this->act($order, 'waived', fn (AdOrder $row) => AdOrders::waive($row, (string) $request->validated('waive_reason'), (string) $request->user('admin')->getKey()));
    }

    /** @throws AdBoostException decided */
    private function pending(AdOrder $row): AdOrderPayment
    {
        return $row->waiting() ?? throw new AdBoostException('decided', field: 'state');
    }

    private function act(string $id, string $done, Closure $step): RedirectResponse
    {
        $row = AdOrder::query()->with('payments')->findOrFail($id);
        $to = redirect()->route('admin.ad_orders.show', $row);

        try {
            $step($row);
        } catch (AdBoostException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $to->with('success', __('ad_boosts.done.'.$done));
    }

    /** @return Builder<AdOrder> */
    private function of(string $tab): Builder
    {
        $waits = fn ($q) => $q->where('status', AdOrderPayment::PENDING);

        return match ($tab) {
            'check' => AdOrder::query()->where('state', AdOrder::OPEN)->whereHas('payments', $waits),
            'back' => AdOrder::query()->where('back_state', AdOrder::DUE),
            'open' => AdOrder::query()->where('state', AdOrder::OPEN)->whereDoesntHave('payments', $waits),
            'paid', 'cancelled' => AdOrder::query()->where('state', $tab),
            default => AdOrder::query(),
        };
    }
}
