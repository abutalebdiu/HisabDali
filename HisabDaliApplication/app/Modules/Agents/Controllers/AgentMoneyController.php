<?php

namespace App\Modules\Agents\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Agents\Models\AgentSettlement;
use App\Modules\Agents\Models\DeliveryAgent;
use App\Modules\Agents\Requests\AgentHandOverRequest;
use App\Modules\Agents\Support\AgentAccess;
use App\Modules\Agents\Support\AgentException;
use App\Modules\Agents\Support\AgentFigures;
use App\Modules\Agents\Support\AgentMoney;
use App\Modules\Agents\Support\AgentSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** M19.07 Cash in the agent's hand by seller, giving it, fees that came, and the income by day and month. Added by hand (batch 17). */
class AgentMoneyController extends Controller
{
    public function index(Request $request): View
    {
        $agent = AgentAccess::mine($request->user());
        $held = AgentMoney::held($agent);
        $fees = AgentMoney::dueFees($agent);
        $ids = $held->pluck('business_id')->merge($fees->pluck('business_id')->map(strval(...)))->unique()->values();

        return view('agents::site.money', [
            'agent' => $agent, 'cash' => (int) $held->sum('left'), 'fees' => (int) $fees->sum('earned_paisa'),
            'sellers' => Business::query()->whereKey($ids->all())->get()->map(fn (Business $b) => (object) [
                'id' => (string) $b->getKey(), 'name' => $b->name, 'rows' => $held->where('business_id', (string) $b->getKey()), 'fees' => (int) $fees->filter(fn ($j) => (string) $j->business_id === (string) $b->getKey())->sum('earned_paisa'),
            ])->sortByDesc(fn ($s) => $s->rows->sum('left'))->values(),
            'settlements' => AgentSettlement::query()->withoutGlobalScope('business')->where('delivery_agent_id', $agent->getKey())->with('business')->orderByRaw("state = 'waiting' desc")->orderByDesc('created_at')->paginate((int) AgentSettings::get('per_page')),
        ]);
    }

    public function create(Request $request, string $seller): View|RedirectResponse
    {
        $agent = AgentAccess::mine($request->user());
        $business = Business::query()->findOrFail($seller);
        $rows = AgentMoney::held($agent, $business)->where('waiting', false)->values();

        if ($rows->isEmpty()) {
            return redirect()->route('agent.money')->withErrors(['agent' => __('agents.errors.no_cash')]);
        }

        $setOff = AgentMoney::setOff($business);

        return view('agents::site.hand_over', ['seller' => $business, 'rows' => $rows, 'setOff' => $setOff, 'fees' => $setOff ? AgentMoney::dueFees($agent, $business) : collect()]);
    }

    public function store(AgentHandOverRequest $request, string $seller): RedirectResponse
    {
        $agent = AgentAccess::mine($request->user());
        $business = Business::query()->findOrFail($seller);

        try {
            $row = AgentMoney::handOver($agent, $business, $request->picked('jobs'), $request->picked('fees'), $request->how(), (string) $request->user()->getKey());
        } catch (AgentException $e) {
            return redirect()->route('agent.money.create', $seller)->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('agent.money')->with('status', __('agent_money.done.handed', ['amount' => Money::show($row->said_paisa)]));
    }

    public function withdraw(Request $request, string $settlement): RedirectResponse
    {
        return $this->act($request, $settlement, 'withdrawn', fn (DeliveryAgent $agent, AgentSettlement $row) => AgentMoney::withdraw($row, 'agent', (string) $request->user()->getKey()));
    }

    /** The fees came, or not. */
    public function answer(Request $request, string $settlement): RedirectResponse
    {
        $data = $request->validate(['got' => ['required', 'in:yes,no'], 'reason' => ['nullable', 'required_if:got,no', 'string', 'min:3', 'max:200']], [], ['reason' => __('agents.fields.reason')]);
        $got = $data['got'] === 'yes';

        return $this->act($request, $settlement, $got ? 'fees_got' : 'fees_not_got', fn (DeliveryAgent $agent, AgentSettlement $row) => AgentMoney::answerFees($agent, $row, $got, $data['reason'] ?? null, (string) $request->user()->getKey()));
    }

    public function income(Request $request): View
    {
        $agent = AgentAccess::mine($request->user());
        $month = self::month($request);

        return view('agents::site.income', ['agent' => $agent, 'month' => $month, 'months' => AgentFigures::income($agent), 'days' => AgentFigures::income($agent, $month), 'cash' => (int) AgentMoney::held($agent)->sum('left')]);
    }

    /** Every job that is over in one month. */
    public function csv(Request $request): StreamedResponse
    {
        $agent = AgentAccess::mine($request->user());
        $month = self::month($request);
        Audit::record('commerce.delivery_agent.exported', $agent, summary: __('agents.audit.exported', ['number' => $agent->number], 'bn'), meta: ['month' => $month], business: false);
        $rows = AgentFigures::monthJobs($agent, $month);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            \App\Support\Csv::put($out, array_values((array) __('agent_money.csv')), escape: '');

            foreach ($rows as $job) {
                $cells = [$job->over_at->copy()->timezone('Asia/Dhaka')->toDateString(), $job->order?->number, $job->business?->name, $job->wayText(), $job->stateLabel(), Money::toTaka($job->collect_paisa), Money::toTaka($job->earned_paisa), __('agent_jobs.fee_states.'.$job->fee_state)];
                // A name that begins like a formula must stay a text in a spreadsheet.
                \App\Support\Csv::put($out, array_map(fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) && ! is_numeric($v) ? "'".$v : (string) $v, $cells), escape: '');
            }

            fclose($out);
        }, 'agent-'.$month.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private static function month(Request $request): string
    {
        $month = (string) (is_string($request->query('month')) ? $request->query('month') : '');

        return preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $month) === 1 ? $month : now('Asia/Dhaka')->format('Y-m');
    }

    private function act(Request $request, string $id, string $done, Closure $step): RedirectResponse
    {
        $agent = AgentAccess::mine($request->user());
        $row = AgentSettlement::query()->withoutGlobalScope('business')->where('delivery_agent_id', $agent->getKey())->findOrFail($id);
        $to = redirect()->route('agent.money');

        try {
            $step($agent, $row);
        } catch (AgentException $e) {
            return $to->withErrors(['agent' => $e->userMessage()]);
        } catch (Throwable $e) {
            return Vouchers::message($e) === null ? throw $e : $to->withErrors(['agent' => __('agents.errors.books', ['why' => Vouchers::message($e)])]);
        }

        return $to->with('status', __('agent_money.done.'.$done, ['number' => $row->number]));
    }
}
