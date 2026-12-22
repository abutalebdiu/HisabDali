<?php

namespace App\Modules\Agents\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agents\Models\AgentJob;
use App\Modules\Agents\Models\AgentSettlement;
use App\Modules\Agents\Models\DeliveryAgent;
use App\Modules\Agents\Requests\AgentHandOverRequest;
use App\Modules\Agents\Requests\AgentReasonRequest;
use App\Modules\Agents\Support\AgentException;
use App\Modules\Agents\Support\AgentMoney;
use App\Modules\Agents\Support\AgentSettings;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CodRemits\Support\CodRemitException;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Sales\Support\SalesException;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/** M19.07 The seller's money with delivery agents: what they hold, what they say they gave, and the fees the seller owes. Added by hand (batch 17). */
class SellerAgentMoneyController extends Controller
{
    public function index(): View
    {
        $business = CurrentBusiness::get();
        $held = AgentMoney::held(null, $business)->groupBy('agent_id');
        $fees = AgentJob::query()->where('fee_state', AgentJob::FEE_DUE)->toBase()->selectRaw('delivery_agent_id, sum(earned_paisa) as paisa, count(*) as n')->groupBy('delivery_agent_id')->get()->keyBy('delivery_agent_id');
        $agents = DeliveryAgent::query()->whereKey($held->keys()->merge($fees->keys())->unique()->values()->all())->with('user')->get();

        return view('agents::panel.index', [
            'agents' => $agents->map(fn (DeliveryAgent $a) => (object) ['agent' => $a, 'rows' => $held->get((string) $a->getKey(), collect()), 'fees' => (int) ($fees[(string) $a->getKey()]->paisa ?? 0)])->sortByDesc(fn ($r) => $r->rows->sum('left'))->values(),
            'settlements' => AgentSettlement::query()->with('agent')->orderByRaw("state = 'waiting' desc")->orderByDesc('created_at')->paginate((int) AgentSettings::get('per_page')), 'setOff' => AgentMoney::setOff($business),
        ]);
    }

    public function show(string $settlement): View
    {
        $row = $this->find($settlement)->load(['agent.user', 'lines.job.order', 'remit', 'voucher']);

        return view('agents::panel.show', ['row' => $row] + ($row->isWaiting() && $row->kind === AgentSettlement::CASH ? $this->pickers() : []));
    }

    public function setOff(Request $request): RedirectResponse
    {
        AgentMoney::saveSetOff(CurrentBusiness::get(), $request->boolean('set_off'));

        return redirect()->route('panel.agent_money.index')->with('success', __('agent_money.done.set_off'));
    }

    public function confirm(AgentHandOverRequest $request, string $settlement): RedirectResponse
    {
        $row = $this->find($settlement);

        return $this->act(route('panel.agent_money.show', $row), 'confirmed', fn () => AgentMoney::confirm(CurrentBusiness::get(), $row, (string) $request->validated('account_id'), $request->came(), $request->validated('fee_category_id') ?: null, $request->validated('reason'), (string) $request->user()->getKey()));
    }

    public function refuse(AgentReasonRequest $request, string $settlement): RedirectResponse
    {
        $row = $this->find($settlement);

        return $this->act(route('panel.agent_money.show', $row), 'refused', fn () => AgentMoney::refuse(CurrentBusiness::get(), $row, (string) $request->validated('reason'), (string) $request->user()->getKey()));
    }

    public function withdraw(Request $request, string $settlement): RedirectResponse
    {
        $row = $this->find($settlement);

        return $this->act(route('panel.agent_money.show', $row), 'withdrawn', fn () => AgentMoney::withdraw($row, 'seller', (string) $request->user()->getKey()));
    }

    public function receiveForm(string $agent): View|RedirectResponse
    {
        $row = DeliveryAgent::query()->findOrFail($agent);
        $held = AgentMoney::held($row, CurrentBusiness::get())->where('waiting', false)->values();

        return $held->isEmpty() ? redirect()->route('panel.agent_money.index')->with('error', __('agents.errors.no_cash'))
            : view('agents::panel.receive', ['agent' => $row, 'rows' => $held, 'fees' => AgentMoney::dueFees($row, CurrentBusiness::get())] + $this->pickers());
    }

    public function receive(AgentHandOverRequest $request, string $agent): RedirectResponse
    {
        $row = DeliveryAgent::query()->findOrFail($agent);

        return $this->act(route('panel.agent_money.receive', $row), 'confirmed', fn () => AgentMoney::receive(CurrentBusiness::get(), $row, $request->picked('jobs'), $request->picked('fees'), $request->how(),
            (string) $request->validated('account_id'), $request->came(), $request->validated('fee_category_id') ?: null, $request->validated('reason'), (string) $request->user()->getKey()));
    }

    public function feesForm(string $agent): View|RedirectResponse
    {
        $row = DeliveryAgent::query()->findOrFail($agent);
        $fees = AgentMoney::dueFees($row, CurrentBusiness::get());

        return $fees->isEmpty() ? redirect()->route('panel.agent_money.index')->with('error', __('agents.errors.no_fees')) : view('agents::panel.fees', ['agent' => $row, 'fees' => $fees] + $this->pickers());
    }

    public function fees(AgentHandOverRequest $request, string $agent): RedirectResponse
    {
        $row = DeliveryAgent::query()->findOrFail($agent);

        return $this->act(route('panel.agent_money.fees', $row), 'fees_paid', fn () => AgentMoney::payFees(CurrentBusiness::get(), $row, $request->picked('fees'), $request->how(),
            (string) $request->validated('account_id'), (string) $request->validated('fee_category_id'), (string) $request->user()->getKey()));
    }

    /** @return array{accounts: array<string, string>, categories: array<string, string>} */
    private function pickers(): array
    {
        return ['accounts' => MoneyAccounts::options(), 'categories' => CategoryVouchers::categoryOptions('expense')];
    }

    private function find(string $id): AgentSettlement
    {
        return AgentSettlement::query()->findOrFail($id);
    }

    /** One step: to the settlement it made or changed, or back to the form with why not. */
    private function act(string $form, string $done, Closure $step): RedirectResponse
    {
        try {
            $row = $step();
        } catch (AgentException $e) {
            return redirect()->to($form)->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (CodRemitException|SellerOrderException|SalesException $e) {
            return redirect()->to($form)->withInput()->with('error', $e->userMessage());
        } catch (Throwable $e) {
            // A closed month, no money in the account …: the books' own words.
            return redirect()->to($form)->withInput()->with('error', Vouchers::message($e) ?? throw $e);
        }

        return redirect()->route('panel.agent_money.show', $row)->with('success', __('agent_money.done.'.$done, ['number' => $row->number]));
    }
}
