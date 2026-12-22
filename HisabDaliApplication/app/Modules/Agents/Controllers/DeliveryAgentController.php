<?php

namespace App\Modules\Agents\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agents\Models\AgentJob;
use App\Modules\Agents\Models\AgentSettlement;
use App\Modules\Agents\Models\DeliveryAgent;
use App\Modules\Agents\Requests\AgentApproveRequest;
use App\Modules\Agents\Requests\AgentDecideRequest;
use App\Modules\Agents\Requests\AgentSettingsRequest;
use App\Modules\Agents\Support\AgentException;
use App\Modules\Agents\Support\AgentFigures;
use App\Modules\Agents\Support\AgentMoney;
use App\Modules\Agents\Support\AgentPapers;
use App\Modules\Agents\Support\Agents;
use App\Modules\Agents\Support\AgentSettings;
use App\Modules\Sellers\Requests\SellerRevealRequest;
use App\Modules\Sellers\Support\SellerSettings;
use App\Modules\SystemHealth\Support\StepUp;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** M19.05 HisabDali decides who carries goods, where, and with how much cash; never the buyer's name or address on these pages. Added by hand (batch 17). */
class DeliveryAgentController extends Controller
{
    public function index(Request $request): View
    {
        $counts = DeliveryAgent::query()->toBase()->selectRaw('state, count(*) as n')->groupBy('state')->pluck('n', 'state');
        $counts = collect(DeliveryAgent::STATES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)])->all();
        $state = in_array($request->query('status'), DeliveryAgent::STATES, true) ? (string) $request->query('status') : ($counts['waiting'] > 0 ? 'waiting' : 'active');
        $search = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
        $agents = DeliveryAgent::query()->where('state', $state)->search($search)->with(['zones', 'user'])->orderBy('applied_at', $state === DeliveryAgent::WAITING ? 'asc' : 'desc')->paginate((int) AgentSettings::get('per_page'))->withQueryString();
        $held = AgentMoney::held()->groupBy('agent_id');

        return view('agents::admin.index', ['agents' => $agents, 'tab' => $state, 'counts' => $counts, 'search' => $search, 'figures' => AgentFigures::of($agents->modelKeys()), 'held' => $held]);
    }

    public function show(DeliveryAgent $agent): View
    {
        return view('agents::admin.show', $this->data($agent));
    }

    public function approve(AgentApproveRequest $request, DeliveryAgent $agent): RedirectResponse
    {
        $new = $agent->state === DeliveryAgent::WAITING;

        try {
            Agents::approve($agent, $request->zones(), (int) $request->validated('cash_limit') * 100, (int) $request->validated('jobs_limit'), (string) $request->user('admin')->getKey());
        } catch (AgentException $e) {
            return redirect()->route('admin.delivery_agents.show', $agent)->withInput()->with('error', $e->userMessage());
        }

        return redirect()->route('admin.delivery_agents.show', $agent)->with('success', __('agents.done.'.($new ? 'approved' : 'limits')));
    }

    public function decide(AgentDecideRequest $request, DeliveryAgent $agent): RedirectResponse
    {
        try {
            Agents::decide($agent, (string) $request->validated('decision'), $request->validated('reason'), (string) $request->user('admin')->getKey());
        } catch (AgentException $e) {
            return redirect()->route('admin.delivery_agents.show', $agent)->with('error', $e->userMessage());
        }

        return redirect()->route('admin.delivery_agents.show', $agent)->with('success', __('agents.done.'.$request->validated('decision')));
    }

    /** The whole NID number for this one page view. */
    public function reveal(SellerRevealRequest $request, DeliveryAgent $agent): View|RedirectResponse
    {
        if (SellerSettings::get('reveal_needs_code') && ! StepUp::verify($request->user('admin'), (string) $request->validated('code'))) {
            return redirect()->route('admin.delivery_agents.show', $agent)->withErrors(['code' => __('sellers.reveal.wrong_code')]);
        }

        Audit::record('admin.delivery_agent.revealed', $agent, summary: __('agents.audit.revealed', ['number' => $agent->number], 'bn'), meta: ['reason' => $request->validated('reveal_reason')], business: false);

        return view('agents::admin.show', ['revealed' => true] + $this->data($agent));
    }

    public function paper(DeliveryAgent $agent, string $kind): Response
    {
        $paper = $agent->papers()->where('kind', $kind)->firstOrFail();
        Audit::record('admin.delivery_agent.paper_viewed', $agent, summary: __('agents.audit.paper_viewed', ['number' => $agent->number, 'paper' => __('agents.papers.'.$kind, [], 'bn')], 'bn'), meta: ['kind' => $kind], business: false);

        return AgentPapers::show($paper->file_path);
    }

    /** The goods at the door, when an order was finished without the buyer's code. */
    public function photo(DeliveryAgent $agent, string $job): Response
    {
        $row = AgentJob::query()->withoutGlobalScope('business')->where('delivery_agent_id', $agent->getKey())->whereNotNull('proof_path')->with('order')->findOrFail($job);
        Audit::record('admin.delivery_agent.photo_viewed', $row, summary: __('agents.audit.photo_viewed', ['number' => $row->order?->number], 'bn'), business: (string) $row->business_id);

        return AgentPapers::show($row->proof_path);
    }

    public function settings(): View
    {
        return view('agents::admin.settings', ['settings' => AgentSettings::all(), 'defaults' => AgentSettings::defaults(), 'rules' => ['rules_bn' => AgentSettings::rules('bn'), 'rules_en' => AgentSettings::rules('en')]]);
    }

    public function saveSettings(AgentSettingsRequest $request): RedirectResponse
    {
        AgentSettings::save($request->values());

        return redirect()->route('admin.delivery_agents.settings')->with('success', __('agents.settings.saved'));
    }

    /** @return array<string, mixed> */
    private function data(DeliveryAgent $agent): array
    {
        $agent->load(['zones', 'user', 'papers', 'steps.user']);
        $held = AgentMoney::held($agent);

        return [
            'agent' => $agent, 'revealed' => false, 'needsCode' => (bool) SellerSettings::get('reveal_needs_code'), 'sameNid' => Agents::sameNid($agent), 'decisions' => Agents::decisions($agent),
            'figures' => AgentFigures::of([(string) $agent->getKey()])[(string) $agent->getKey()], 'cash' => (int) $held->sum('left'), 'late' => (int) $held->where('late', true)->sum('left'), 'fees' => (int) AgentMoney::dueFees($agent)->sum('earned_paisa'),
            'jobs' => AgentJob::query()->withoutGlobalScope('business')->where('delivery_agent_id', $agent->getKey())->with(['order', 'business'])->orderByDesc('offered_at')->limit(20)->get(),
            'settlements' => AgentSettlement::query()->withoutGlobalScope('business')->where('delivery_agent_id', $agent->getKey())->with('business')->orderByDesc('created_at')->limit(20)->get(),
        ];
    }
}
