{{-- M85.05 Brood fish: list. From "php artisan hisab:crud hatch_broods", then changed (batch 47): how many there are, put away. Needs $broods, $heads, $away, $hasAway. --}}
@php use App\Modules\Hatchery\Support\HatchWords; use App\Support\Display; @endphp
<x-layouts.panel :title="__('hatch_broods.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('hatch_broods.title') }}</h1>
    @include('hatchery::partials.nav', ['at' => 'broods'])
    <p class="mb-4 flex flex-wrap items-center gap-3">@allowed('agri.fishery.hatchery.record')<a href="{{ route('panel.hatchery.broods.create') }}" class="btn-primary">{{ __('hatchery.new_brood') }}</a>@endallowed
        @if ($away || $hasAway)<a class="btn-link" href="{{ route('panel.hatchery.broods.index', $away ? [] : ['away' => 1]) }}">{{ __($away ? 'hatchery.away.hide' : 'hatchery.away.show') }}</a>@endif</p>
    @if ($broods->isEmpty())<p class="card max-w-xl text-gray-600">{{ __('ui.empty', ['item' => __('hatch_broods.singular')]) }}</p>
    @else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($broods as $brood)
            <li><a href="{{ route('panel.hatchery.broods.show', $brood) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span class="min-w-0"><span class="font-medium">{{ $brood->species }}</span><span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([$brood->spot(), __('hatch_broods.options.origin.'.$brood->origin), Display::date($brood->since)])) }}</span></span>
                <span class="shrink-0 font-semibold">{{ HatchWords::heads($heads[(string) $brood->getKey()] ?? ['females' => 0, 'males' => 0]) }}</span></a></li>
        @endforeach</ul><div class="mt-4">{{ $broods->links() }}</div>
    @endif
</x-layouts.panel>
