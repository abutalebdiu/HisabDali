{{-- M29.01 What I told, and the markets I proposed. Needs $prices, $markets, $left, $on. Added by hand (batch 25). --}}
@php use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Facades\Route; @endphp
<x-layouts.panel :title="__('market_prices.mine.title')">
    @if (Route::has('panel.market_prices.index') && Access::allows('agri.market.price.view'))<a href="{{ route('panel.market_prices.index') }}" class="btn-link !px-0">← {{ __('market_prices.mine.back') }}</a>@endif
    <div class="mb-4 mt-1 flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('market_prices.mine.title') }}</h1><p class="max-w-2xl text-sm text-gray-600">{{ __('market_prices.mine.text') }}</p></div>
        @if ($on)<div class="flex flex-wrap gap-2">@if ($left > 0)<a href="{{ route('panel.price_reports.create') }}" class="btn-primary">{{ __('market_prices.tell.title') }}</a>@endif<a href="{{ route('panel.price_reports.market') }}" class="btn-secondary">{{ __('market_prices.tell.market_missing') }}</a></div>@endif
    </div>
    @unless ($on)<p class="card mb-4 text-gray-700">{{ __('market_prices.errors.reports_off') }}</p>@endunless
    @if ($on && $left === 0)<p class="card mb-4 text-gray-700">{{ __('market_prices.tell.none_left') }}</p>@endif
    @if ($prices->isEmpty())
        <p class="card text-gray-600">{{ __('market_prices.mine.none') }}</p>
    @else
        <ul class="grid gap-3 sm:grid-cols-2">
            @foreach ($prices as $price)
                <li class="card">
                    <div class="flex items-start justify-between gap-2"><p class="font-semibold">{{ $price->subject->label() }}@if ($price->grade !== '') <span class="font-normal text-gray-600">({{ $price->grade }})</span>@endif</p>@include('market_prices::partials.state')</div>
                    <p class="mt-1">@include('market_prices::partials.told')</p>
                    <p class="mt-1 text-sm text-gray-600">{{ $price->market->label() }}, {{ $price->market->placeLabel() }}</p>
                    <p class="text-sm text-gray-600">{{ Display::date($price->day) }} · {{ __('market_prices.kinds.'.$price->kind) }}</p>
                    @if ($price->state === 'refused' && $price->reason)<p class="mt-1 text-sm text-red-800">{{ __('market_prices.mine.why', ['reason' => $price->reason]) }}</p>@endif
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $prices->links() }}</div>
    @endif
    @if ($markets->isNotEmpty())
        <h2 class="mb-2 mt-6 font-semibold">{{ __('market_prices.mine.markets') }}</h2>
        <ul class="card space-y-2 text-sm">@foreach ($markets as $market)<li>{{ $market->label() }}, {{ $market->placeLabel() }}: {{ __('market_prices.market_states.'.$market->state) }}@if ($market->state === 'refused' && $market->reason) ({{ $market->reason }})@endif</li>@endforeach</ul>
    @endif
</x-layouts.panel>
