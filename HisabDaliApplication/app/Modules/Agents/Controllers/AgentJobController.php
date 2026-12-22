<?php

namespace App\Modules\Agents\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agents\Models\AgentJob;
use App\Modules\Agents\Models\DeliveryAgent;
use App\Modules\Agents\Requests\AgentDeliveredRequest;
use App\Modules\Agents\Requests\AgentReasonRequest;
use App\Modules\Agents\Support\AgentAccess;
use App\Modules\Agents\Support\AgentException;
use App\Modules\Agents\Support\AgentJobs;
use App\Modules\Agents\Support\AgentMoney;
use App\Modules\Agents\Support\AgentPapers;
use App\Modules\Agents\Support\AgentSettings;
use App\Modules\Delivery\Requests\DeliveryTryRequest;
use App\Modules\Delivery\Support\DeliveryTries;
use App\Modules\Delivery\Support\DoorCodes;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\Sales\Support\SalesException;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Throwable;

/** M19.06 The agent's work, made for a phone: what is offered, what to fetch, where to bring it, and what came of it. Added by hand (batch 17). */
class AgentJobController extends Controller
{
    public function home(Request $request): View|RedirectResponse
    {
        if (AgentAccess::link($request->user()) === 'applied' || AgentAccess::link($request->user()) === 'apply') {
            return redirect()->route('agent.apply');
        }

        $agent = AgentAccess::mine($request->user());
        $held = AgentMoney::held($agent);
        $jobs = AgentJob::query()->withoutGlobalScope('business')->where('delivery_agent_id', $agent->getKey())->with(['order', 'business']);

        return view('agents::site.home', [
            'agent' => $agent, 'offers' => AgentJobs::offersFor($agent), 'jobs' => (clone $jobs)->whereIn('state', AgentJob::MINE)->orderBy('fetch_by')->get(),
            'over' => $jobs->whereNotIn('state', AgentJob::MINE)->orderByDesc('over_at')->orderByDesc('id')->paginate(10), 'cash' => (int) $held->sum('left'), 'late' => $held->contains('late', true),
            'fees' => (int) AgentMoney::dueFees($agent)->sum('earned_paisa'), 'why' => $agent->isActive() ? AgentMoney::whyNotMore($agent, 0) : null,
        ]);
    }

    public function show(Request $request, string $job): Response
    {
        [, $row] = $this->mine($request, $job);
        $order = $row->order;
        $needed = $row->state === AgentJob::WITH_AGENT || $row->state === AgentJob::RETURNING ? DoorCodes::needed($order) : false;
        $tries = $row->isMine() || $row->isOpen() === false ? DeliveryTries::of($order) : collect();

        return response()->view('agents::site.job', [
            'job' => $row, 'order' => $order, 'seller' => PublicListings::seller($row->business), 'needed' => $needed, 'locked' => $needed && DoorCodes::isLocked(DoorCodes::of($order)),
            'tries' => $tries, 'left' => DeliveryTries::left($order, $tries), 'fetchLocked' => $row->wrong_tries >= (int) AgentSettings::get('code_tries'),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function photo(Request $request, string $job): Response
    {
        [$agent, $row] = $this->mine($request, $job);
        abort_unless((string) $row->delivery_agent_id === (string) $agent->getKey(), 404);

        return AgentPapers::show($row->proof_path);
    }

    public function take(Request $request, string $job): RedirectResponse
    {
        return $this->act($request, $job, 'taken', fn (DeliveryAgent $agent, AgentJob $row) => AgentJobs::take($agent, $row));
    }

    public function refuse(AgentReasonRequest $request, string $job): RedirectResponse
    {
        return $this->act($request, $job, 'refused', fn (DeliveryAgent $agent, AgentJob $row) => AgentJobs::refuse($agent, $row, $request->validated('reason')), home: true);
    }

    public function giveUp(AgentReasonRequest $request, string $job): RedirectResponse
    {
        return $this->act($request, $job, 'given_up', fn (DeliveryAgent $agent, AgentJob $row) => AgentJobs::giveUp($agent, $row, (string) $request->validated('reason')), home: true);
    }

    public function fetched(Request $request, string $job): RedirectResponse
    {
        $code = is_string($request->input('code')) ? mb_substr((string) $request->input('code'), 0, 20) : '';

        return $this->act($request, $job, 'fetched', fn (DeliveryAgent $agent, AgentJob $row) => AgentJobs::fetched($agent, $row, $code, (string) $request->user()->getKey()));
    }

    public function delivered(AgentDeliveredRequest $request, string $job): RedirectResponse
    {
        return $this->act($request, $job, 'delivered', fn (DeliveryAgent $agent, AgentJob $row) => AgentJobs::deliver($agent, $row, DoorCodes::proofFrom($request->validated()), $request->file('photo'), (string) $request->user()->getKey()));
    }

    public function notGiven(DeliveryTryRequest $request, string $job): RedirectResponse
    {
        return $this->act($request, $job, 'not_given', fn (DeliveryAgent $agent, AgentJob $row) => AgentJobs::notGiven($agent, $row, (string) $request->validated('try_reason'), $request->validated('try_note'), $request->validated('next_on'), (string) $request->user()->getKey()));
    }

    public function bringBack(AgentReasonRequest $request, string $job): RedirectResponse
    {
        return $this->act($request, $job, 'turned', fn (DeliveryAgent $agent, AgentJob $row) => AgentJobs::bringBack($agent, $row, (string) $request->validated('kind'), (string) $request->validated('reason')));
    }

    /** @return array{0: DeliveryAgent, 1: AgentJob} */
    private function mine(Request $request, string $job): array
    {
        $agent = AgentAccess::mine($request->user());
        $row = AgentJobs::find($agent, $job);
        abort_if($row === null, 404);

        return [$agent, $row];
    }

    private function act(Request $request, string $job, string $done, Closure $step, bool $home = false): RedirectResponse
    {
        [$agent, $row] = $this->mine($request, $job);
        $to = redirect()->route('agent.jobs.show', $row);

        try {
            $step($agent, $row);
        } catch (AgentException $e) {
            return ($e->reason === 'offer_over' ? redirect()->route('agent.home') : $to)->withInput($request->except('photo'))->withErrors([$e->field => $e->userMessage()]);
        } catch (SellerOrderException|SalesException $e) {
            return $to->withInput($request->except('photo'))->withErrors([$e instanceof SellerOrderException && $e->field !== 'order' ? $e->field : 'agent' => $e->userMessage()]);
        } catch (Throwable $e) {
            // The seller's books say no: a closed month, a product changed …
            return Vouchers::message($e) === null ? throw $e : $to->withErrors(['agent' => __('agents.errors.books', ['why' => Vouchers::message($e)])]);
        }

        return ($home ? redirect()->route('agent.home') : $to)->with('status', __('agent_jobs.done.'.$done, ['number' => $row->order->number]));
    }
}
