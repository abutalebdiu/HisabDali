{{-- M85.05 Rounds by day. Needs $runs, $made, $period, $mayRecord. Added by hand (batch 47). --}}
@php $keep = $period->query(); @endphp
<x-layouts.panel :title="__('hatchery.rounds')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('hatchery.rounds') }}</h1>
    @include('hatchery::partials.nav', ['at' => 'rounds'])
    @if ($mayRecord)<p class="mb-4"><a href="{{ route('panel.hatchery.rounds.create') }}" class="btn-primary">{{ __('hatchery.new_round') }}</a></p>@endif
    @include('mill_runs::partials.period', ['url' => route('panel.hatchery.rounds.index'), 'keep' => []])
    @if ($runs->isEmpty())<p class="card max-w-xl text-gray-600">{{ __('hatchery.none_rounds') }}</p>
    @else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($runs as $run)@include('hatchery::rounds._row', ['run' => $run, 'm' => $made[(string) $run->getKey()] ?? null])@endforeach</ul>
        <div class="mt-4">{{ $runs->links() }}</div>
        @include('hatchery::partials.papers', ['what' => 'rounds', 'keep' => $keep])
    @endif
</x-layouts.panel>
