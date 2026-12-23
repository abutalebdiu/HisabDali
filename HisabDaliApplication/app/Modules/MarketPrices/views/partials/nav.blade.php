{{-- M29.01 The admin's pages of market prices in one row of tabs. @include('market_prices::partials.nav', ['active' => 'today']) Added by hand (batch 25). --}}
<nav class="mb-4 -mx-1 flex gap-1 overflow-x-auto px-1" aria-label="{{ __('market_prices.nav.label') }}">
    @foreach (['today' => 'admin.market_prices.index', 'sheet' => 'admin.market_prices.sheet', 'file' => 'admin.market_prices.file', 'list' => 'admin.market_prices.list', 'markets' => 'admin.price_markets.index', 'subjects' => 'admin.price_subjects.index', 'settings' => 'admin.market_prices.settings'] as $key => $name)
        <a href="{{ route($name) }}" @if ($active === $key) aria-current="page" @endif
           @class(['whitespace-nowrap rounded-lg px-3 py-1.5 text-sm', 'bg-indigo-50 font-medium text-indigo-700' => $active === $key, 'text-gray-600 hover:bg-gray-100' => $active !== $key])>{{ __('market_prices.nav.'.$key) }}</a>
    @endforeach
    <a href="{{ route('admin.price_board.settings') }}" @if ($active === 'board') aria-current="page" @endif @class(['whitespace-nowrap rounded-lg px-3 py-1.5 text-sm', 'bg-indigo-50 font-medium text-indigo-700' => $active === 'board', 'text-gray-600 hover:bg-gray-100' => $active !== 'board'])>{{ __('price_board.admin.title') }}</a>
</nav>
