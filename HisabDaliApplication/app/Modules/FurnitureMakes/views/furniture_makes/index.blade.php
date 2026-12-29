{{-- M71.02, M71.04 Entries of the workshop: sawing, for the showroom, for orders. Needs $rows, $kind, $figures (MakeFigures::of), $money, $mayWrite. Added by hand (batch 42). --}}
@php use App\Modules\FurnitureMakes\Models\FurnitureMake; use App\Modules\FurnitureMakes\Support\MakeFigures; use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num; use App\Support\Display; $q = fn ($v) => Display::quantity(is_int($v) ? Num::format($v, 3) : $v); @endphp
<x-layouts.panel :title="__('furniture_makes.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('furniture_makes.title') }}</h1>
    @include('furniture_goods::partials.nav', ['at' => 'makes'])
    @if ($mayWrite)<p class="mb-4 flex flex-wrap gap-2">@foreach (FurnitureMake::KINDS as $k)<a href="{{ route('panel.furniture_makes.create', ['kind' => $k]) }}" class="btn-primary">{{ __('furniture_makes.write.'.$k) }}</a>@endforeach</p>@endif
    <nav class="mb-3 flex flex-wrap gap-2 text-sm" aria-label="{{ __('furniture_makes.which') }}">@foreach ([null, ...FurnitureMake::KINDS] as $k)<a href="{{ route('panel.furniture_makes.index', array_filter(['kind' => $k])) }}" @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $kind === $k, 'border-gray-200 bg-white text-gray-600' => $kind !== $k])>{{ __('furniture_makes.kinds.'.($k ?? 'all')) }}</a>@endforeach</nav>

    @if ($rows->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('furniture_makes.none') }}</p>
    @else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($rows as $make)@php $f = $figures[(string) $make->getKey()]; @endphp
            <li><a @class(['flex justify-between gap-3 px-4 py-3 hover:bg-gray-50', 'text-gray-500 line-through' => ! $make->isDone()]) href="{{ route('panel.furniture_makes.show', $make) }}">
                <span class="min-w-0"><span class="font-medium">{{ __('furniture_makes.kinds.'.$make->kind) }}@if ($make->kind === 'use' && $make->operation) {{ Display::digits((string) $make->operation->code) }}@elseif ($make->kind === 'show' && $make->item): {{ $make->item->name }}@endif</span>
                    <span class="block text-sm text-gray-600">{{ Display::date($make->day) }} · {{ collect($f['out'])->map(fn ($l) => $l->name.' '.$q($l->qty).' '.MakeFigures::unit($l))->implode(', ') }}</span></span>
                <span class="shrink-0 text-right">@if ($make->kind === 'saw')<span class="font-semibold">{{ $q($f['wood_in']) }} {{ __('furniture_goods.measure.cft') }}</span>@if ($f['percent'] !== null)<span class="block text-sm text-gray-600">{{ $q($f['percent']) }}%</span>@endif @elseif ($make->kind === 'show')<span class="font-semibold">{{ $q($f['in'][0]->qty ?? '0') }} {{ $make->item?->unitSymbol() }}</span>@endif
                    @if ($money)<span class="block text-sm text-gray-600">{{ Money::show($f['paisa']) }}</span>@endif</span></a></li>
        @endforeach</ul>
        <div class="mt-3">{{ $rows->links() }}</div>
    @endif
</x-layouts.panel>
