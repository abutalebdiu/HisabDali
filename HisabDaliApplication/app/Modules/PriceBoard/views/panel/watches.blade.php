{{-- M29.02 The prices a person follows (/panel/market_prices/watches). Needs $watches, $place, $newsOn, $hour. Added by hand (batch 25). --}}
@php use App\Modules\MarketPrices\Support\PriceUnits; use App\Modules\PriceBoard\Support\Words; use App\Support\Display; @endphp
<x-layouts.panel :title="__('price_board.watch.title')">
    <p class="mb-1 text-sm"><a href="{{ route('panel.market_prices.index') }}" class="btn-link !px-0">← {{ __('price_board.title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('price_board.watch.title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ $newsOn ? __('price_board.watch.intro', ['hour' => Display::number($hour > 12 && app()->getLocale() === 'bn' ? $hour - 12 : $hour)]) : __('price_board.watch.intro_off') }}</p>
    @if ($watches->isEmpty())
        <p class="card text-sm text-gray-600">{{ __('price_board.watch.none') }}</p>
    @else
        <ul class="grid gap-3 sm:grid-cols-2">
            @foreach ($watches as $w)
                <li class="card !p-3">
                    <a href="{{ route('panel.market_prices.show', array_filter(['subject' => $w->price_subject_id, 'market' => $w->price_market_id])) }}" class="font-semibold hover:underline">{{ $w->subject->label() }}</a>
                    <p class="text-sm text-gray-600">{{ $w->market ? $w->market->label().', '.$w->market->placeLabel() : __('price_board.watch.around', ['place' => $place->label()]) }}</p>
                    <p class="mt-1 text-sm">
                        @if (! $w->news_on){{ __('price_board.watch.news_off') }}
                        @else{{ __('price_board.watch.news_line', ['percent' => Display::number($w->percent)]) }}@if ($w->above_milli), {{ __('price_board.watch.above_line', ['price' => PriceUnits::range($w->above_milli, $w->above_milli, $w->unit)]) }}@endif @if ($w->below_milli), {{ __('price_board.watch.below_line', ['price' => PriceUnits::range($w->below_milli, $w->below_milli, $w->unit)]) }}@endif
                        @endif
                    </p>
                    @if ($w->seen_milli)<p class="text-xs text-gray-500">{{ __('price_board.watch.known', ['day' => Words::day($w->seen_day->toDateString()), 'price' => PriceUnits::range($w->seen_milli, $w->seen_milli, $w->unit)]) }}</p>@endif
                    <div class="mt-2 flex flex-wrap gap-2">
                        <a href="{{ route('panel.market_prices.show', array_filter(['subject' => $w->price_subject_id, 'market' => $w->price_market_id])) }}#follow" class="btn-secondary !px-3 !py-1.5">{{ __('price_board.watch.change') }}</a>
                        <form method="POST" action="{{ route('panel.market_prices.unwatch', $w) }}">@csrf @method('DELETE')<button type="submit" class="btn-secondary !px-3 !py-1.5">{{ __('price_board.watch.remove') }}</button></form>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
