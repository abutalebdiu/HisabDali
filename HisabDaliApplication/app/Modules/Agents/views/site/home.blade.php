{{-- M19.06 The agent's first page (/agent), made for a phone: new jobs, jobs in hand, earlier ones. Needs $agent, $offers, $jobs, $over, $cash, $late, $fees, $why. Added by hand (batch 17). --}}
@php
    use App\Modules\Agents\Models\AgentJob; use App\Modules\Agents\Support\AgentJobs; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
    $box = 'rounded-2xl border border-gray-200 bg-white p-4 shadow-sm';
@endphp
<x-layouts.site :title="__('agent_jobs.title')">
    <section class="mx-auto max-w-2xl px-4 py-6">
        <h1 class="mb-3 text-2xl font-bold text-gray-900">{{ __('agent_jobs.title') }}</h1>
        @include('agents::site._nav', ['here' => 'home'])

        @if ($agent->isActive())
            <form method="POST" action="{{ route('agent.rest') }}" class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl {{ $agent->resting ? 'bg-gray-100' : 'bg-emerald-50' }} px-4 py-3 text-sm">
                @csrf
                <input type="hidden" name="resting" value="{{ $agent->resting ? 0 : 1 }}">
                <span class="font-medium">{{ __($agent->resting ? 'agent_jobs.home.resting' : 'agent_jobs.home.working') }}</span>
                <button type="submit" class="btn-secondary">{{ __($agent->resting ? 'agent_jobs.home.work' : 'agent_jobs.home.rest') }}</button>
            </form>
            @if ($why !== null)<p class="mb-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">{{ __('agents.errors.more_'.$why) }}</p>@endif
        @else
            <p class="mb-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">{{ __('agent_jobs.home.paused', ['why' => $agent->reason]) }}</p>
        @endif

        <dl class="mb-5 grid grid-cols-2 gap-3">
            <a href="{{ route('agent.money') }}" class="{{ $box }}"><dt class="text-sm text-gray-600">{{ __('agent_jobs.home.cash') }}</dt><dd @class(['text-xl font-semibold', 'text-rose-700' => $late])>{{ Money::show($cash) }}</dd></a>
            <a href="{{ route('agent.income') }}" class="{{ $box }}"><dt class="text-sm text-gray-600">{{ __('agent_jobs.home.fees') }}</dt><dd class="text-xl font-semibold">{{ Money::show($fees) }}</dd></a>
        </dl>

        <h2 class="mb-2 text-lg font-bold">{{ __('agent_jobs.home.offers') }}</h2>
        @forelse ($offers as $job)
            <article class="{{ $box }} mb-3 border-emerald-300 text-sm">
                <p class="text-base font-semibold">{{ $job->wayText() }}</p>
                <p class="text-gray-600">{{ $job->business?->name }} · {{ AgentJobs::kgText($job->milli_kg) ?: __('agent_jobs.kg_unknown') }}</p>
                <p class="mt-1">{{ $job->collect_paisa > 0 ? __('agent_jobs.collect').': '.Money::show($job->collect_paisa) : __('agent_jobs.collect_none') }}</p>
                <p class="mt-1 text-base font-semibold text-emerald-800">{{ __('agent_jobs.fee') }}: {{ Money::show($job->fee_paisa) }}</p>
                <p class="mt-1 text-xs text-gray-500">{{ __('agent_jobs.home.until', ['time' => $time($job->offer_until)]) }}</p>
                <a href="{{ route('agent.jobs.show', $job) }}" class="btn-primary mt-3 h-11 w-full justify-center">{{ __('agent_jobs.home.open') }}</a>
            </article>
        @empty
            <p class="{{ $box }} mb-3 text-sm text-gray-600">{{ __('agent_jobs.home.no_offers') }}</p>
        @endforelse

        <h2 class="mt-5 mb-2 text-lg font-bold">{{ __('agent_jobs.home.jobs') }}</h2>
        @forelse ($jobs as $job)
            <a href="{{ route('agent.jobs.show', $job) }}" class="{{ $box }} mb-3 block text-sm hover:border-emerald-400">
                <p class="flex flex-wrap items-center justify-between gap-2"><span class="font-mono font-semibold">{{ $job->order->number }}</span><span class="rounded-full bg-sky-50 px-2 py-0.5 text-xs text-sky-800">{{ $job->stateLabel() }}</span></p>
                <p class="mt-1">{{ $job->wayText() }}</p>
                <p class="mt-1 text-gray-600">{{ $job->state === AgentJob::TAKEN ? __('agent_jobs.home.fetch_by', ['time' => $time($job->fetch_by)]) : __('agent_jobs.home.deliver_by', ['time' => $time($job->order->deliver_by)]) }}</p>
            </a>
        @empty
            <p class="{{ $box }} mb-3 text-sm text-gray-600">{{ __('agent_jobs.home.no_jobs') }}</p>
        @endforelse

        @if ($over->isNotEmpty())
            <h2 class="mt-5 mb-2 text-lg font-bold">{{ __('agent_jobs.home.over') }}</h2>
            <ul class="{{ $box }} divide-y divide-gray-100 !py-1 text-sm">
                @foreach ($over as $job)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-3"><a href="{{ route('agent.jobs.show', $job) }}" class="font-mono text-emerald-800 hover:underline">{{ $job->order?->number }}</a><span class="text-gray-600">{{ $job->stateLabel() }}</span>@if ($job->earned_paisa > 0)<span>{{ Money::show($job->earned_paisa) }} · {{ __('agent_jobs.fee_states.'.$job->fee_state) }}</span>@endif</li>
                @endforeach
            </ul>
            <div class="mt-3">{{ $over->links() }}</div>
        @endif
    </section>
</x-layouts.site>
