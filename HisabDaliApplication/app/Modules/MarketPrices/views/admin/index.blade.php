{{-- M29.01 How the market prices stand today. Needs $today, $sitting, $missing, $told, $last, $waiting, $usual, $refusals, $reporters, $proposals, $people. Added by hand (batch 25). --}}
@php use App\Modules\MarketPrices\Support\PriceUnits; use App\Support\Display; use Illuminate\Support\Carbon; $n = fn ($v) => Display::number($v); @endphp
<x-layouts.admin :title="__('market_prices.title')">
    @include('market_prices::partials.nav', ['active' => 'today'])
    <h1 class="text-xl font-semibold">{{ __('market_prices.title') }}</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ __('market_prices.intro') }}</p>

    <dl class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach (['waiting' => $waiting->total(), 'missing' => $missing->count(), 'told_markets' => $sitting->count() - $missing->count(), 'people' => $people] as $key => $value)
            <div class="card"><dt class="text-sm text-gray-600">{{ __('market_prices.today.'.$key) }}</dt><dd class="mt-1 text-2xl font-semibold">{{ $n($value) }}</dd></div>
        @endforeach
    </dl>
    @if ($proposals > 0)<p class="mb-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('market_prices.today.proposals', ['count' => $n($proposals)]) }} <a href="{{ route('admin.price_markets.index', ['state' => 'proposed']) }}" class="btn-link">{{ __('ui.view') }}</a></p>@endif

    <section class="mb-8" id="waiting">
        <h2 class="mb-1 font-semibold">{{ __('market_prices.waiting.title') }}</h2>
        <p class="mb-3 text-sm text-gray-600">{{ __('market_prices.waiting.text') }}</p>
        @if ($waiting->isEmpty())
            <p class="card text-gray-600">{{ __('market_prices.waiting.none') }}</p>
        @else
            <ul class="space-y-3">
                @foreach ($waiting as $price)
                    <li class="card">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-semibold">{{ $price->subject->label() }}@if ($price->grade !== '') <span class="font-normal text-gray-600">({{ $price->grade }})</span>@endif · {{ __('market_prices.kinds.'.$price->kind) }}</p>
                                <p class="text-sm text-gray-600">{{ $price->market->label() }}, {{ $price->market->placeLabel() }} · {{ Display::date($price->day) }}</p>
                                <p class="mt-1">@include('market_prices::partials.told')</p>
                                <p class="mt-1 text-sm text-amber-900">{{ __('market_prices.waits_for.'.$price->waits_for) }}@isset($usual[$price->getKey()]) {{ __('market_prices.usual_is', ['price' => PriceUnits::range($usual[$price->getKey()], $usual[$price->getKey()], $price->unit)]) }}@endisset</p>
                                @if ($price->note)<p class="mt-1 text-sm text-gray-700">“{{ $price->note }}”</p>@endif
                                @allowed('admin.market_price.approve')
                                    @if ($price->teller)<p class="mt-1 text-sm text-gray-600">{{ $price->teller->name }}: {{ __('market_prices.teller_count', ['told' => $n($refusals[$price->user_id]->told ?? 0), 'refused' => $n($refusals[$price->user_id]->refused ?? 0)]) }}@if (in_array($price->user_id, $reporters, true)) · {{ __('market_prices.sources.reporter') }}@endif</p>@endif
                                @endallowed
                            </div>
                            <div class="flex flex-col items-stretch gap-2 sm:w-64">
                                @allowed('admin.market_price.approve')
                                    <form method="POST" action="{{ route('admin.market_prices.approve', $price) }}">@csrf<button type="submit" class="btn-primary w-full">{{ __('market_prices.actions.approve') }}</button></form>
                                    <form method="POST" action="{{ route('admin.market_prices.refuse', $price) }}" class="flex gap-2">
                                        @csrf
                                        <input type="text" name="reason" required minlength="3" maxlength="300" class="input" placeholder="{{ __('market_prices.fields.reason') }}" aria-label="{{ __('market_prices.fields.reason') }}">
                                        <button type="submit" class="btn-secondary whitespace-nowrap">{{ __('market_prices.actions.refuse') }}</button>
                                    </form>
                                @endallowed
                                <a href="{{ route('admin.market_prices.show', $price) }}" class="btn-link text-sm">{{ __('market_prices.actions.open') }}</a>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $waiting->links() }}</div>
        @endif
    </section>

    <section id="missing">
        <h2 class="mb-1 font-semibold">{{ __('market_prices.missing.title', ['day' => Display::date(Carbon::parse($today))]) }}</h2>
        <p class="mb-3 text-sm text-gray-600">{{ __('market_prices.missing.text') }}</p>
        @if ($sitting->isEmpty())
            <p class="card text-gray-600">{{ __('market_prices.missing.no_markets') }}</p>
        @elseif ($missing->isEmpty())
            <p class="card text-gray-600">{{ __('market_prices.missing.none') }}</p>
        @else
            <div class="card overflow-x-auto p-0">
                <table class="table">
                    <thead><tr><th>{{ __('price_markets.singular') }}</th><th>{{ __('market_prices.fields.place') }}</th><th>{{ __('market_prices.missing.last') }}</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($missing->take(100) as $market)
                            <tr>
                                <td>{{ $market->label() }}</td>
                                <td>{{ $market->placeLabel() }}</td>
                                <td>{{ isset($last[$market->getKey()]) ? Display::date(Carbon::parse($last[$market->getKey()])) : __('market_prices.missing.never') }}</td>
                                <td class="text-right"><a href="{{ route('admin.market_prices.sheet', ['market' => $market->getKey()]) }}" class="btn-link">{{ __('market_prices.nav.sheet') }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($missing->count() > 100)<p class="mt-2 text-sm text-gray-600">{{ __('market_prices.missing.more', ['count' => $n($missing->count() - 100)]) }}</p>@endif
        @endif
    </section>
</x-layouts.admin>
