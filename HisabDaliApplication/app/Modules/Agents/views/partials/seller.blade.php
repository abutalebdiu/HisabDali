{{--
    M19.06 On the seller's order page: offer a packed order to agents, the code
    for giving the goods, and where the agent is. Nothing while agents are off
    and none was ever asked. Needs $order, $canMove. Added by hand (batch 17).
--}}
@php
    use App\Modules\Agents\Models\AgentJob; use App\Modules\Agents\Support\AgentJobs; use App\Modules\Agents\Support\AgentSettings; use App\Modules\Ledger\Support\Money;
    use App\Modules\SellerOrders\Models\SellerOrder; use App\Support\Access\Access; use App\Support\Display;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
    $agentJobs = $order->isPickup() ? collect() : AgentJobs::of($order);
    $job = $agentJobs->first();
    $live = $job?->isOpen() ?? false;
    $mayOffer = ! $live && $canMove && $order->state === SellerOrder::PACKED && ! $order->isPickup() && AgentSettings::on();
    ['route' => $route, 'agents' => $agents] = $mayOffer ? AgentJobs::choices($order->business, $order) : ['route' => null, 'agents' => collect()];
@endphp
@if ($job !== null || $mayOffer)
    <section id="agent" class="card space-y-3 text-sm">
        <h2 class="font-semibold">{{ __('agent_jobs.seller.title') }}</h2>
        @if ($live)
            @if ($job->state === AgentJob::OFFERED)
                <p>{{ __('agent_jobs.seller.asked', ['count' => Display::number($job->offers->count()), 'time' => $time($job->offer_until)]) }}</p>
                <ul class="text-gray-600">@foreach ($job->offers as $offer)<li>{{ $offer->agent?->carrierName() }}</li>@endforeach</ul>
            @elseif ($job->state === AgentJob::TAKEN)
                <p>{{ __('agent_jobs.seller.taken', ['agent' => $job->agent->carrierName(), 'time' => $time($job->fetch_by)]) }} <a href="tel:{{ $job->agent->user?->mobile }}" class="btn-link">{{ __('seller_order.call') }}</a></p>
                @if ($canMove)
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-emerald-950">
                        <p class="font-medium">{{ __('agent_jobs.seller.code') }}</p>
                        @if ($job->wrong_tries >= (int) AgentSettings::get('code_tries'))<p class="mt-1 text-rose-800" role="alert">{{ __('agent_jobs.seller.locked') }}</p>
                        @else<p class="mt-1 font-mono text-3xl font-bold tracking-widest" translate="no">{{ Display::digits((string) $job->fetch_code) }}</p>@endif
                        <p class="mt-1">{{ __('agent_jobs.seller.code_help') }}</p>
                        <form method="POST" action="{{ route('panel.order_agent.code', $order) }}" class="mt-2">@csrf<button type="submit" class="btn-link !px-0">{{ __('agent_jobs.seller.new_code') }}</button></form>
                    </div>
                @endif
            @elseif ($job->state === AgentJob::WITH_AGENT)
                <p>{{ __('agent_jobs.seller.with_agent', ['agent' => $job->agent->carrierName(), 'time' => $time($job->left_at)]) }}</p>
            @else
                <p class="rounded-lg bg-amber-50 px-3 py-2 text-amber-900">{{ __('agent_jobs.seller.returning', ['agent' => $job->agent->carrierName(), 'why' => __('agent_jobs.back_kinds.'.($job->back_kind ?? 'away')).($job->over_why ? ' ('.$job->over_why.')' : '')]) }}</p>
            @endif
            <p class="text-gray-600">{{ __('agent_jobs.seller.fee', ['fee' => Money::show($job->fee_paisa)]) }}@if ($job->back_percent > 0) · {{ __('agent_jobs.seller.back', ['percent' => Display::number($job->back_percent)]) }}@endif</p>
            @if ($canMove && in_array($job->state, [AgentJob::OFFERED, AgentJob::TAKEN], true))
                <form method="POST" action="{{ route('panel.order_agent.withdraw', $order) }}">@csrf<button type="submit" class="btn-secondary">{{ __('agent_jobs.seller.withdraw') }}</button><p class="help">{{ __('agent_jobs.seller.withdraw_note') }}</p></form>
            @endif
        @elseif ($job?->state === AgentJob::DELIVERED)
            <p>{{ __('agent_jobs.seller.delivered', ['agent' => $job->agent->carrierName(), 'fee' => Money::show($job->earned_paisa), 'state' => __('agent_jobs.fee_states.'.$job->fee_state)]) }}</p>
            @if ($job->proof_path)<p><a href="{{ route('panel.order_agent.photo', [$order, $job]) }}" target="_blank" rel="noopener" class="btn-link !px-0">{{ __('agent_jobs.photo') }}</a></p>@endif
            @if (Access::allows('commerce.seller.remit.view'))<p><a href="{{ route('panel.agent_money.index') }}" class="btn-link !px-0">{{ __('agent_jobs.seller.money') }}</a></p>@endif
        @endif

        @if ($mayOffer)
            <p class="text-gray-600">{{ __('agent_jobs.seller.help') }}</p>
            @if ($agents->isEmpty())
                <p>{{ __('agent_jobs.seller.nobody') }}</p>
            @else
                @php $kg = AgentJobs::kgText($route['milli_kg']); @endphp
                <p><span class="font-medium">{{ __('agent_jobs.seller.fee', ['fee' => Money::show($route['fee_paisa'])]) }}</span> <span class="text-gray-600">({{ __('agent_jobs.tiers.'.$route['tier']) }}{{ $kg === '' ? '' : ', '.$kg }}@if ((int) AgentSettings::get('back_percent') > 0), {{ __('agent_jobs.seller.back', ['percent' => Display::number((int) AgentSettings::get('back_percent'))]) }}@endif)</span></p>
                <form method="POST" action="{{ route('panel.order_agent.offer', $order) }}" class="space-y-2">
                    @csrf
                    <label class="flex items-center gap-3 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="agent_id" value="all" class="h-4 w-4" checked> <span>{{ __('agent_jobs.seller.all') }}</span></label>
                    @foreach ($agents as $a)
                        <label class="flex items-start gap-3 rounded-lg border border-gray-200 px-3 py-2">
                            <input type="radio" name="agent_id" value="{{ $a->agent->id }}" class="mt-1 h-4 w-4">
                            <span class="min-w-0 flex-1"><span class="font-medium">{{ $a->agent->carrierName() }}</span> · {{ __('agents.transports.'.$a->agent->transport) }}
                                <span class="block text-xs text-gray-600">{{ __('agent_jobs.seller.figures', ['delivered' => Display::number($a->delivered), 'returned' => Display::number($a->returned), 'open' => Display::number($a->open)]) }}</span>
                                <span class="block text-xs text-gray-600">{{ __('agent_jobs.seller.time', ['days' => collect($a->agent->days)->map(fn ($d) => __('agents.days.'.$d))->join(', '), 'from' => Display::digits($a->agent->from_time), 'to' => Display::digits($a->agent->to_time)]) }}</span>
                                @if ($a->unions !== [])<span class="block text-xs text-amber-800">{{ __('agent_jobs.seller.unions', ['unions' => implode(', ', $a->unions)]) }}</span>@endif</span>
                        </label>
                    @endforeach
                    @error('agent_id')<p class="error">{{ $message }}</p>@enderror
                    <button type="submit" class="btn-primary">{{ __('agent_jobs.seller.offer') }}</button>
                </form>
            @endif
        @endif

        @if (($before = $agentJobs->filter(fn ($j) => ! $j->isOpen() && $j->state !== AgentJob::DELIVERED))->isNotEmpty())
            <div class="border-t border-gray-100 pt-2 text-xs text-gray-600">
                <p class="font-medium">{{ __('agent_jobs.seller.history') }}</p>
                <ul>@foreach ($before as $j)<li>{{ $time($j->offered_at) }} · {{ $j->stateLabel() }}@if ($j->agent) · {{ $j->agent->carrierName() }}@endif @if ($j->over_why): {{ $j->over_why }}@endif</li>@endforeach</ul>
            </div>
        @endif
    </section>
@endif
