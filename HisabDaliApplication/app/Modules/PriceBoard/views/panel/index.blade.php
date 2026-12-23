{{-- M29.02 Prices around the business (/panel/market_prices). Needs $own, $others (Support\BoardRow), $silent, $empty, $held, $formats, $place, $weight, $keep, $mayWatch, $mayTell. Added by hand (batch 25). --}}
@php use App\Support\Access\Access; @endphp
<x-layouts.panel :title="__('price_board.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-xl font-semibold sm:text-2xl">{{ __('price_board.title') }}: {{ $place->label() }}</h1>
            <p class="max-w-2xl text-sm text-gray-600">{{ __('price_board.intro') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($mayTell)<a href="{{ route('panel.price_reports.create') }}" class="btn-primary">{{ __('price_board.tell') }}</a>@endif
            @if ($held)<a href="{{ route('panel.market_prices.held') }}" class="btn-secondary">{{ __('price_board.held_link') }}</a>@endif
            @if ($mayWatch)<a href="{{ route('panel.market_prices.watches') }}" class="btn-secondary">{{ __('price_board.watches_link') }}</a>@endif
        </div>
    </div>
    @if (session('report_error'))<p class="card my-3 !py-2 text-red-700" role="alert">{{ session('report_error') }}</p>@endif

    @include('price_board::partials.filters', ['here' => route('panel.market_prices.index'), 'extra' => [], 'units' => ! $empty, 'reach' => true])

    @if ($empty)
        <section class="card mb-4">
            <h2 class="font-semibold">{{ __('price_board.empty_title') }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ __($mayTell ? 'price_board.empty' : 'price_board.empty_no_right') }}</p>
        </section>
    @endif

    @if ($own !== [])
        <section class="mb-5" aria-labelledby="own-title">
            <h2 id="own-title" class="mb-2 font-semibold">{{ __('price_board.own_title') }}</h2>
            <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">@foreach ($own as $r)@include('price_board::partials.card')@endforeach</ul>
        </section>
    @elseif (! $empty)
        <p class="mb-4 text-sm text-gray-600">{{ __('price_board.own_none') }}</p>
    @endif

    @if ($others !== [])
        <section class="mb-5" aria-labelledby="others-title">
            <h2 id="others-title" class="mb-2 font-semibold">{{ __('price_board.others_title') }}</h2>
            <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">@foreach ($others as $r)@include('price_board::partials.card')@endforeach</ul>
        </section>
    @endif

    @if ($silent !== [] && ! $empty)
        <details class="mb-4 text-sm">
            <summary class="cursor-pointer py-1 text-gray-700">{{ __('price_board.silent_title') }} ({{ \App\Support\Display::number(count($silent)) }})</summary>
            <p class="mt-1 text-gray-600">@foreach ($silent as $r)<a href="{{ route('panel.market_prices.show', ['subject' => $r->subject] + $keep) }}" class="hover:underline">{{ $r->subject->label() }}</a>@unless ($loop->last), @endunless @endforeach</p>
        </details>
    @endif

    <p class="mb-4 text-xs text-gray-500">{{ __('price_board.told_only') }}</p>
    @include('price_board::partials.formats', ['url' => fn (string $f) => route('panel.market_prices.index', $keep + ['export' => $f])])
</x-layouts.panel>
