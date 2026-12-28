{{-- M64.04 Prices by company, brand or good in some days. Written by hand (batch 39). Needs $period, $lines, $f, $parties, $brands, $items, $costs, $formats. --}}
@php $keep = array_filter($f); @endphp
<x-layouts.panel :title="__('price_changes.report.title')">
    <a href="{{ route('panel.price_changes.index') }}" class="btn-link !px-0">← {{ __('price_changes.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('price_changes.report.title') }}</h1>
    <form method="GET" action="{{ route('panel.price_changes.report') }}" class="mb-3 grid max-w-3xl grid-cols-2 items-end gap-2 sm:grid-cols-4 print:hidden">
        @foreach ($period->query() as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        @foreach (['party' => $parties, 'brand' => array_combine($brands, $brands), 'item' => $items] as $key => $options)
            <div><label for="{{ $key }}" class="label">{{ __('price_changes.report.'.$key) }}</label><select id="{{ $key }}" name="{{ $key }}" class="input"><option value="">{{ __('price_changes.report.all') }}</option>@foreach ($options as $id => $name)<option value="{{ $id }}" @selected((string) $f[$key] === (string) $id)>{{ $name }}</option>@endforeach</select></div>
        @endforeach
        <button type="submit" class="btn-secondary justify-center">{{ __('build_goods.show') }}</button>
    </form>
    @include('site_credits::partials.period', ['to' => 'panel.price_changes.report'])
    @if ($lines->isEmpty())
        <p class="card max-w-2xl text-gray-600">{{ __('price_changes.report.none') }}</p>
    @else
        <div class="max-w-3xl">@include('price_changes::partials.lines', ['by' => 'both'])
            @include('livestock_books::partials.formats', ['url' => fn (string $x) => route('panel.price_changes.report', $keep + $period->query() + ['export' => $x])])</div>
        <div class="mt-4">{{ $lines->links() }}</div>
    @endif
</x-layouts.panel>
