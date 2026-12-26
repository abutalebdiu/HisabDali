{{-- M63.01 IMEI and serial numbers: look one up, what is still to be written, the list. Needs $units, $goods, $filters, $filtered, $purchases, $sales, $formats. Written by hand (batch 38). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('serials.title')">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('serials.title') }}</h1>
        @allowed('core.inventory.stock.view')<a href="{{ route('panel.serials.count') }}" class="btn-secondary">{{ __('serials.count_title') }}</a>@endallowed
    </div>
    @include('phone_goods::partials.nav', ['at' => 'serials'])
    <form method="GET" action="{{ route('panel.serials.index') }}" class="card mb-4 grid gap-2 sm:flex sm:flex-wrap sm:items-end" role="search">
        <label class="block grow"><span class="label">{{ __('serials.look_up') }}</span><input type="search" name="q" value="{{ $filters['q'] }}" class="input font-mono text-lg" autocomplete="off" autofocus placeholder="{{ __('serials.look_up_hint') }}"></label>
        @if ($goods !== [])<select name="item" class="input sm:max-w-56" aria-label="{{ __('serials.good') }}"><option value="">{{ __('serials.all_goods') }}</option>@foreach ($goods as $id => $name)<option value="{{ $id }}" @selected($filters['item'] === (string) $id)>{{ $name }}</option>@endforeach</select>@endif
        <select name="state" class="input sm:max-w-44" aria-label="{{ __('serials.state') }}"><option value="">{{ __('serials.all_states') }}</option>@foreach (['in_stock', 'sold', 'with_supplier', 'gone'] as $s)<option value="{{ $s }}" @selected($filters['state'] === $s)>{{ __('serials.states.'.$s) }}</option>@endforeach</select>
        <button type="submit" class="btn-primary">{{ __('ui.search') }}</button>
        @if ($filtered)<a href="{{ route('panel.serials.index') }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>
    @include('serials::partials.todo')
    @if ($units->isEmpty())
        <p class="card max-w-2xl text-gray-600">{{ $filtered ? __('serials.not_found') : ($goods === [] ? __('serials.no_goods') : __('serials.none')) }}@if (! $filtered && $goods === []) <a href="{{ route('panel.phone_goods.index') }}" class="btn-link !px-0">{{ __('phone_goods.title') }}</a>@endif</p>
    @else
        @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.serials.index', array_filter($filters) + ['export' => $f])])
        <ul class="card divide-y !p-0 text-sm">
            @foreach ($units as $unit)
                <li><a href="{{ route('panel.serials.show', $unit) }}" class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 hover:bg-gray-50">
                    <span><span class="block font-mono font-medium">{{ $unit->label() }}</span><span class="text-gray-600">{{ $unit->item?->name }}</span></span>
                    <span class="text-right"><span @class(['rounded-full px-2 py-0.5 text-xs', 'bg-emerald-100 text-emerald-800' => $unit->state === 'in_stock', 'bg-gray-100 text-gray-700' => $unit->state !== 'in_stock'])>{{ __('serials.states.'.$unit->state) }}</span>
                        @if ($unit->sale)<span class="block text-xs text-gray-600">{{ $unit->sale->number }} · {{ Display::date($unit->sale->voucher_date) }}</span>@elseif ($unit->purchase)<span class="block text-xs text-gray-600">{{ $unit->purchase->number }} · {{ Display::date($unit->purchase->voucher_date) }}</span>@endif</span>
                </a></li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $units->links() }}</div>
    @endif
</x-layouts.panel>
