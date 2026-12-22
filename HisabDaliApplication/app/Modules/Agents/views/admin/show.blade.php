{{--
    M19.05 One delivery agent (/admin/delivery_agents/{id}). The NID number
    stays masked until somebody who decides opens it with a reason and a code.
    Needs $agent, $revealed, $needsCode, $sameNid, $decisions, $figures, $cash,
    $late, $fees, $jobs, $settlements. Added by hand (batch 17).
--}}
@php
    use App\Modules\Agents\Models\DeliveryAgent; use App\Modules\Agents\Support\AgentSettings; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('admin.agent.decide');
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
    $waits = $agent->state === DeliveryAgent::WAITING;
    $limits = $may && in_array($agent->state, [DeliveryAgent::WAITING, DeliveryAgent::ACTIVE, DeliveryAgent::PAUSED], true);
    $birth = (string) $agent->birth_date;
@endphp
<x-layouts.admin :title="$agent->carrierName()">
    <a href="{{ route('admin.delivery_agents.index', ['status' => $agent->state]) }}" class="btn-link !px-0 !text-indigo-700">← {{ __('agents.title') }}</a>
    <div class="mt-2 mb-4 flex flex-wrap items-center gap-3">
        <h1 class="text-xl font-semibold">{{ $agent->name }}</h1><span class="font-mono text-sm text-gray-500">{{ $agent->number }}</span>
        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs">{{ $agent->stateLabel() }}</span>
    </div>
    @if ($sameNid->isNotEmpty())
        <div class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900"><p class="font-medium">{{ __('agents.admin.same_nid') }}</p><ul class="list-disc pl-5">@foreach ($sameNid as $other)<li><a href="{{ route('admin.delivery_agents.show', $other) }}" class="underline">{{ $other->carrierName() }}</a> ({{ $other->stateLabel() }})</li>@endforeach</ul></div>
    @endif
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <section class="card">
                <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[12rem_1fr]">
                    <dt class="text-gray-500">{{ __('agents.fields.nid') }}</dt><dd>{{ $agent->nid_last4 ? Display::digits($revealed ? (string) $agent->nid : (string) $agent->maskedSensitive('nid')) : '—' }}</dd>
                    <dt class="text-gray-500">{{ __('agents.fields.birth_date') }}</dt><dd>{{ $birth === '' ? '—' : ($may ? Display::digits(implode('-', array_reverse(explode('-', $birth)))) : '••••') }}</dd>
                    <dt class="text-gray-500">{{ __('agents.fields.mobile') }}</dt><dd>{{ Display::digits($may ? (string) $agent->user?->localMobile() : $agent->maskedMobile()) }}</dd>
                    <dt class="text-gray-500">{{ __('agents.fields.relative_name') }}</dt><dd>{{ $agent->relative_name ?? '—' }} · {{ Display::digits((string) ($may ? preg_replace('/^\+88/', '', (string) $agent->relative_mobile) : $agent->maskedSensitive('relative_mobile'))) }}</dd>
                    <dt class="text-gray-500">{{ __('agents.fields.transport') }}</dt><dd>{{ __('agents.transports.'.$agent->transport) }}</dd>
                    <dt class="text-gray-500">{{ __('agents.fields.hours') }}</dt><dd>{{ collect($agent->days)->map(fn ($d) => __('agents.days.'.$d))->join(', ') }} · {{ Display::digits($agent->from_time.' - '.$agent->to_time) }}</dd>
                    <dt class="text-gray-500">{{ __('agents.fields.zones') }}</dt><dd>{{ $agent->areaText() ?: '—' }}</dd>
                    <dt class="text-gray-500">{{ __('agents.fields.applied_at') }}</dt><dd>{{ $time($agent->applied_at) }}</dd>
                    @if ($agent->note)<dt class="text-gray-500">{{ __('agents.fields.note') }}</dt><dd>{{ $agent->note }}</dd>@endif
                    @if ($agent->reason)<dt class="text-gray-500">{{ __('agents.fields.reason') }}</dt><dd>{{ $agent->reason }}</dd>@endif
                </dl>
                @if ($may)
                    <p class="mt-4 text-sm font-medium">{{ __('agents.admin.papers') }}</p>
                    <p class="flex flex-wrap gap-4 text-sm">@forelse ($agent->papers as $paper)<a href="{{ route('admin.delivery_agents.paper', [$agent, $paper->kind]) }}" target="_blank" rel="noopener" class="text-indigo-700 hover:underline">{{ __('agents.papers.'.$paper->kind) }}</a>@empty — @endforelse</p>
                    <p class="help">{{ __('agents.admin.check') }}</p>
                    @if (! $revealed && $agent->nid_last4)
                        <details class="mt-3" @if ($errors->has('reveal_reason') || $errors->has('code')) open @endif>
                            <summary class="cursor-pointer text-sm font-medium text-indigo-700">{{ __('agents.admin.reveal') }}</summary>
                            <form method="POST" action="{{ route('admin.delivery_agents.reveal', $agent) }}" class="mt-3 grid gap-4 sm:grid-cols-2" novalidate>
                                @csrf
                                <x-form.text name="reveal_reason" :label="__('sellers.review.reason')" maxlength="500" required />
                                @if ($needsCode)<x-form.text name="code" :label="__('sellers.reveal.code')" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required />@endif
                                <div class="sm:col-span-2"><button type="submit" class="btn-secondary">{{ __('sellers.reveal.show') }}</button></div>
                            </form>
                        </details>
                    @endif
                @endif
            </section>

            @if ($limits)
                <form method="POST" action="{{ route('admin.delivery_agents.approve', $agent) }}" class="card space-y-4" novalidate>
                    @csrf
                    <h2 class="font-semibold">{{ __($waits ? 'agents.admin.approve' : 'agents.admin.limits') }}</h2>
                    <p class="text-sm text-gray-600">{{ __('agents.admin.approve_help') }}</p>
                    @include('agents::partials.zones', ['zones' => $agent->zones])
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-form.number name="cash_limit" :label="__('agents.fields.cash_limit')" :value="$waits ? AgentSettings::get('cash_limit') : intdiv($agent->cash_limit_paisa, 100)" :decimals="0" required />
                        <x-form.number name="jobs_limit" :label="__('agents.fields.jobs_limit')" :value="$waits ? AgentSettings::get('jobs_limit') : $agent->jobs_limit" :decimals="0" required />
                    </div>
                    <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __($waits ? 'agents.admin.approve_do' : 'agents.admin.limits_do') }}</button>
                </form>
            @endif

            <section class="card overflow-x-auto">
                <h2 class="mb-2 font-semibold">{{ __('agents.admin.jobs') }}</h2>
                @if ($jobs->isEmpty())<p class="text-sm text-gray-600">{{ __('agents.admin.no_jobs') }}</p>@else
                    <table class="table"><tbody>
                        @foreach ($jobs as $job)<tr><td class="whitespace-nowrap font-mono">{{ $job->order?->number }}</td><td>{{ $job->business?->name }}</td><td>{{ $job->wayText() }}</td><td>{{ $job->stateLabel() }}@if ($may && $job->proof_path) · <a href="{{ route('admin.delivery_agents.photo', [$agent, $job]) }}" target="_blank" rel="noopener" class="text-indigo-700 hover:underline">{{ __('agent_jobs.see_photo') }}</a>@endif @if ($job->over_why)<span class="block text-xs text-gray-500">{{ $job->over_why }}</span>@endif</td><td class="whitespace-nowrap text-right">{{ Money::show($job->fee_paisa) }}</td></tr>@endforeach
                    </tbody></table>
                @endif
            </section>
            <section class="card overflow-x-auto">
                <h2 class="mb-2 font-semibold">{{ __('agents.admin.settlements') }}</h2>
                @if ($settlements->isEmpty())<p class="text-sm text-gray-600">{{ __('agents.admin.no_settlements') }}</p>@else
                    <table class="table"><tbody>
                        @foreach ($settlements as $row)<tr><td class="whitespace-nowrap font-mono">{{ $row->number }}</td><td>{{ $row->business?->name }}</td><td>{{ __('agent_money.kinds.'.$row->kind) }}</td><td class="whitespace-nowrap text-right">{{ Money::show($row->said_paisa) }}</td><td>{{ $row->stateLabel() }}@if ($row->shortPaisa() > 0) <span class="text-rose-700">({{ __('agents.admin.short', ['amount' => Money::show($row->shortPaisa())]) }})</span>@endif @if ($row->reason)<span class="block text-xs text-gray-500">{{ $row->reason }}</span>@endif</td></tr>@endforeach
                    </tbody></table>
                @endif
            </section>
        </div>
        <aside class="space-y-4">
            <section class="card space-y-1 text-sm">
                <h2 class="font-semibold">{{ __('agents.admin.money') }}</h2>
                <p class="flex justify-between"><span>{{ __('agents.admin.held') }}</span><span @class(['font-medium', 'text-rose-700' => $cash > $agent->cash_limit_paisa])>{{ Money::show($cash) }}</span></p>
                <p class="flex justify-between"><span>{{ __('agents.admin.late_cash') }}</span><span @class(['text-rose-700' => $late > 0])>{{ Money::show($late) }}</span></p>
                <p class="flex justify-between"><span>{{ __('agents.admin.limit') }}</span><span>{{ Money::show($agent->cash_limit_paisa) }}</span></p>
                <p class="flex justify-between"><span>{{ __('agents.admin.fees') }}</span><span>{{ Money::show($fees) }}</span></p>
                <p class="pt-1 text-gray-600">{{ __('agents.admin.work', ['delivered' => Display::number($figures['delivered']), 'returned' => Display::number($figures['returned']), 'open' => Display::number($figures['open'])]) }}</p>
            </section>
            @if ($may && $decisions !== [])
                <form method="POST" action="{{ route('admin.delivery_agents.decide', $agent) }}" class="card space-y-3" novalidate>
                    @csrf
                    <h2 class="font-semibold">{{ __('agents.admin.decision') }}</h2>
                    <x-form.select name="decision" :label="__('agents.admin.decision')" :options="array_intersect_key(__('agents.admin.decisions'), array_flip($decisions))" required />
                    <x-form.text name="reason" :label="__('agents.fields.reason')" :help="__('agents.admin.decide_help')" maxlength="500" />
                    <button type="submit" class="btn-secondary">{{ __('agents.admin.decide') }}</button>
                </form>
            @endif
            <section class="card text-sm">
                <h2 class="mb-2 font-semibold">{{ __('agents.admin.history') }}</h2>
                <ol class="space-y-2">@foreach ($agent->steps as $step)<li><span class="font-medium">{{ __('agents.actions.'.$step->action) }}</span><span class="block text-xs text-gray-500">{{ $time($step->created_at) }}@if ($step->user) · {{ $step->user->name }}@endif</span>@if ($step->note)<span class="block text-gray-600">{{ $step->note }}</span>@endif</li>@endforeach</ol>
            </section>
        </aside>
    </div>
</x-layouts.admin>
