{{-- M85.02 The cycles: running ones as cards, ended ones below. Added by hand (batch 47). Needs $running, $done, $cards. --}}
@php use App\Support\Display; $w = fn (string $k, array $v = []) => __('fish_cycles.'.$k, $v); $n = fn ($v) => Display::quantity($v); @endphp
<x-layouts.panel :title="$w('title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1><p class="mt-1 max-w-2xl text-sm text-gray-600">{{ $w('help') }}</p></div>
        @allowed('agri.livestock.unit.manage')<a href="{{ route('panel.fish_cycles.create') }}" class="btn-primary">+ {{ $w('new') }}</a>@endallowed
    </div>
    @include('fish_ponds::partials.nav', ['at' => 'cycles'])
    @if ($running->isEmpty())<p class="card max-w-2xl text-gray-600">{{ $w($done->isEmpty() ? 'none' : 'none_running') }}</p>
    @else
        <ul class="grid gap-3 lg:grid-cols-2">
            @foreach ($running as $b)
                @php $c = $cards[(string) $b->getKey()]; @endphp
                <li class="card !p-0">
                    <a href="{{ route('panel.fish_cycles.show', $b) }}" class="block p-4">
                        <span class="flex items-start justify-between gap-2"><strong class="text-base text-emerald-800">{{ $b->unit->asset->name }}</strong><span class="shrink-0 rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-700">{{ $w('now.day', ['n' => $n($c['day'])]) }}</span></span>
                        <span class="block text-sm text-gray-600">{{ $b->operation->title }}</span>
                        <span class="mt-1 block text-lg font-semibold">{{ $w('now.about', ['n' => $n(max(0, $c['heads']->alive))]) }}</span>
                        <span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([collect($c['kinds'])->map(fn ($k) => $k['name'].' '.$n($k['alive']))->implode(', '), $c['heads']->dead > 0 ? $w('now.dead').' '.$n($c['heads']->dead) : null, $c['water'] !== null ? $w('now.water').' '.$w('now.kg', ['n' => Display::quantity($c['water'])]) : null])) }}</span>
                    </a>
                    <p @class(['flex items-center justify-between gap-2 border-t border-gray-100 px-4 py-2 text-sm', 'text-emerald-800' => $c['written'], 'text-amber-800' => ! $c['written']])>{{ $w($c['written'] ? 'now.today_done' : 'now.today_not') }} @if (Route::has('panel.fish_daily.index'))<a href="{{ route('panel.fish_daily.index') }}" class="btn-secondary !px-3 !py-1.5">{{ $w('do.daily') }}</a>@endif</p>
                </li>
            @endforeach
        </ul>
    @endif
    @if ($done->isNotEmpty())
        <h2 class="mb-2 mt-6 font-semibold">{{ $w('finished') }}</h2>
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">
            @foreach ($done as $b)@php $c = $cards[(string) $b->getKey()]; @endphp<li><a href="{{ route('panel.fish_cycles.show', $b) }}" class="block px-4 py-3"><strong class="block text-emerald-800">{{ \App\Modules\FishCycles\Support\Cycles::name($b) }}</strong><span class="block text-sm text-gray-600">{{ __('fish_leases.from_to', ['from' => Display::date($b->operation->starts_on), 'to' => Display::date($b->operation->ends_on)]) }} · {{ $w('now.stocked') }} {{ $n($c['heads']->in) }}@if ($c['heads']->sold > 0) · {{ $w('now.caught') }} {{ $n($c['heads']->sold) }}@endif</span></a></li>@endforeach
        </ul>
    @endif
</x-layouts.panel>
