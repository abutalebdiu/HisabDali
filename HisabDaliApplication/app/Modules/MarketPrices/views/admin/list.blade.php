{{-- M29.01 Every told price, with filters. Needs $prices, $state, $source, $subject, $market, $subjects, $markets. Added by hand (batch 25). --}}
@php use App\Support\Display; @endphp
<x-layouts.admin :title="__('market_prices.nav.list')">
    @include('market_prices::partials.nav', ['active' => 'list'])
    <h1 class="mb-4 text-xl font-semibold">{{ __('market_prices.nav.list') }}</h1>
    <form method="GET" action="{{ route('admin.market_prices.list') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <select name="subject" class="input max-w-xs" aria-label="{{ __('market_prices.fields.subject') }}"><option value="">{{ __('market_prices.all.subjects') }}</option>@foreach ($subjects as $s)<option value="{{ $s->getKey() }}" @selected($subject === $s->getKey())>{{ $s->label() }}</option>@endforeach</select>
        <select name="market" class="input max-w-xs" aria-label="{{ __('market_prices.fields.market') }}"><option value="">{{ __('market_prices.all.markets') }}</option>@foreach ($markets as $m)<option value="{{ $m->getKey() }}" @selected($market === $m->getKey())>{{ $m->label() }}, {{ $m->upazila?->label() }}</option>@endforeach</select>
        <select name="state" class="input max-w-xs" aria-label="{{ __('market_prices.fields.state') }}"><option value="">{{ __('market_prices.all.states') }}</option>@foreach (__('market_prices.states') as $key => $word)<option value="{{ $key }}" @selected($state === $key)>{{ $word }}</option>@endforeach</select>
        <select name="source" class="input max-w-xs" aria-label="{{ __('market_prices.fields.source') }}"><option value="">{{ __('market_prices.all.sources') }}</option>@foreach (__('market_prices.sources') as $key => $word)<option value="{{ $key }}" @selected($source === $key)>{{ $word }}</option>@endforeach</select>
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($subject || $market || $state || $source)<a href="{{ route('admin.market_prices.list') }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>
    @if ($prices->isEmpty())
        <p class="card text-gray-600">{{ $subject || $market || $state || $source ? __('ui.no_match') : __('market_prices.all.none') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('market_prices.fields.day') }}</th><th>{{ __('market_prices.fields.subject') }}</th><th>{{ __('market_prices.fields.market') }}</th><th>{{ __('market_prices.fields.price') }}</th><th>{{ __('market_prices.fields.source') }}</th><th>{{ __('market_prices.fields.state') }}</th><th class="text-right">{{ __('ui.actions') }}</th></tr></thead>
                <tbody>
                    @foreach ($prices as $price)
                        <tr>
                            <td class="whitespace-nowrap">{{ Display::date($price->day) }}</td>
                            <td>{{ $price->subject->label() }}@if ($price->grade !== '')<span class="block text-xs text-gray-500">{{ $price->grade }}</span>@endif</td>
                            <td>{{ $price->market->label() }}<span class="block text-xs text-gray-500">{{ $price->market->placeLabel() }}</span></td>
                            <td>@include('market_prices::partials.told')<span class="block text-xs text-gray-500">{{ __('market_prices.kinds.'.$price->kind) }}</span></td>
                            <td>{{ __('market_prices.sources.'.$price->source) }}</td>
                            <td>@include('market_prices::partials.state')</td>
                            <td class="text-right"><a href="{{ route('admin.market_prices.show', $price) }}" class="btn-link">{{ __('ui.view') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $prices->links() }}</div>
    @endif
</x-layouts.admin>
