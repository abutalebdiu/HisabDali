{{-- M19.05 An agent's own details (/agent/me). Needs $agent, $rules. Added by hand (batch 17). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $box = 'space-y-4 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm'; @endphp
<x-layouts.site :title="__('agents.me.title')">
    <section class="mx-auto max-w-3xl px-4 py-6">
        <h1 class="mb-3 text-2xl font-bold text-gray-900">{{ __('agents.me.title') }}</h1>
        @include('agents::site._nav', ['here' => 'me'])
        <div class="space-y-5">
            <div class="{{ $box }} text-sm">
                <p class="text-base font-semibold">{{ $agent->carrierName() }} <span class="font-normal text-gray-600">· {{ $agent->stateLabel() }}</span></p>
                <p><span class="text-gray-500">{{ __('agents.me.area') }}:</span> {{ $agent->areaText() }}</p>
                <p>{{ __('agents.me.limits', ['cash' => Money::show($agent->cash_limit_paisa), 'jobs' => Display::number($agent->jobs_limit)]) }}</p>
            </div>
            <form method="POST" action="{{ route('agent.me.save') }}" class="{{ $box }}" novalidate>
                @csrf
                @method('PUT')
                <p class="text-sm text-gray-600">{{ __('agents.me.intro') }}</p>
                @include('agents::partials.work', ['agent' => $agent])
                <button type="submit" class="btn-primary h-11 px-6">{{ __('ui.save') }}</button>
            </form>
            <details class="{{ $box }}">
                <summary class="cursor-pointer font-semibold">{{ __('agents.apply.rules') }}</summary>
                <div class="prose prose-sm max-w-none text-sm">{!! $rules !!}</div>
            </details>
        </div>
    </section>
</x-layouts.site>
