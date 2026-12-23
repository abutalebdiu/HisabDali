{{-- M29.01 Propose a market that is not in the list. Needs $place, $on. Added by hand (batch 25). --}}
<x-layouts.panel :title="__('market_prices.proposal.new')">
    <a href="{{ route('panel.price_reports.index') }}" class="btn-link !px-0">← {{ __('market_prices.mine.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('market_prices.proposal.new') }}</h1>
    <p class="mb-4 max-w-xl text-sm text-gray-600">{{ __('market_prices.proposal.help') }}</p>
    @if (! $on)
        <p class="card text-gray-700">{{ __('market_prices.errors.reports_off') }}</p>
    @else
        <form method="POST" action="{{ route('panel.price_reports.market.store') }}" class="card max-w-2xl" novalidate>
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.text name="name_bn" :label="__('market_prices.proposal.name')" required maxlength="100" />
                <x-form.select name="type" :label="__('price_markets.fields.type')" value="haat" :options="__('price_markets.options.type')" required />
                @include('market_prices::partials.place', ['district' => $place['district_id'], 'upazila' => $place['upazila_id']])
                <x-form.checkboxes name="days" :label="__('price_markets.fields.days')" :options="__('price_markets.options.days')" :help="__('price_markets.help.days')" />
            </div>
            <button type="submit" class="btn-primary mt-5">{{ __('market_prices.proposal.send') }}</button>
        </form>
    @endif
</x-layouts.panel>
