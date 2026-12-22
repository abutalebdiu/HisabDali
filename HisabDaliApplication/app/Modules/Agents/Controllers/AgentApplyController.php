<?php

namespace App\Modules\Agents\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agents\Models\AgentPaper;
use App\Modules\Agents\Models\DeliveryAgent;
use App\Modules\Agents\Requests\AgentApplyRequest;
use App\Modules\Agents\Requests\AgentDetailsRequest;
use App\Modules\Agents\Support\AgentAccess;
use App\Modules\Agents\Support\AgentException;
use App\Modules\Agents\Support\AgentPapers;
use App\Modules\Agents\Support\Agents;
use App\Modules\Agents\Support\AgentSettings;
use App\Modules\Policies\Support\Markdown;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** M19.05 A person asks to be a delivery agent, and an agent keeps their days and hours. Added by hand (batch 17). */
class AgentApplyController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        abort_unless(AgentSettings::on(), 404);
        $agent = Agents::of($request->user());

        if ($agent !== null && ! in_array($agent->state, [DeliveryAgent::WAITING, DeliveryAgent::REFUSED], true)) {
            return redirect()->route('agent.home');
        }

        return view('agents::site.apply', ['agent' => $agent, 'have' => $agent?->papers()->pluck('kind')->all() ?? [], 'rules' => Markdown::toHtml(AgentSettings::rules())]);
    }

    public function store(AgentApplyRequest $request): RedirectResponse
    {
        abort_unless(AgentSettings::on(), 404);

        try {
            Agents::apply($request->user(), $request->details(), $request->zones(), $request->pictures());
        } catch (AgentException $e) {
            return redirect()->route('agent.apply')->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('agent.apply')->with('status', __('agents.done.applied'));
    }

    /** One's own picture. */
    public function paper(Request $request, string $kind): Response
    {
        $agent = Agents::of($request->user());

        return AgentPapers::show($agent === null ? null : AgentPaper::query()->where('delivery_agent_id', $agent->getKey())->where('kind', $kind)->value('file_path'));
    }

    public function edit(Request $request): View
    {
        return view('agents::site.me', ['agent' => AgentAccess::mine($request->user()), 'rules' => Markdown::toHtml(AgentSettings::rules())]);
    }

    public function update(AgentDetailsRequest $request): RedirectResponse
    {
        Agents::change(AgentAccess::mine($request->user()), $request->details(), (string) $request->user()->getKey());

        return redirect()->route('agent.me')->with('status', __('agents.done.changed'));
    }

    public function rest(Request $request): RedirectResponse
    {
        $resting = $request->boolean('resting');
        Agents::rest(AgentAccess::mine($request->user()), $resting);

        return redirect()->route('agent.home')->with('status', __('agents.done.'.($resting ? 'resting' : 'working')));
    }
}
