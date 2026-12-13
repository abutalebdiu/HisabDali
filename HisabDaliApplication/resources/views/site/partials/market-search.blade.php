{{-- One search box for shop, ads and services (M16.02). Results open on /search in three tabs; $in picks the tab to open first. --}}
<form method="GET" action="{{ route('search') }}" role="search" class="{{ $class }}">
    <label for="{{ $id }}" class="sr-only">{{ __('market.search.placeholder') }}</label>
    <input type="hidden" name="tab" value="{{ $in }}">
    <div class="relative">
        <span class="pointer-events-none absolute left-4 top-3 text-gray-400">@include('site.partials.icon', ['name' => 'search', 'class' => 'h-5 w-5'])</span>
        <input id="{{ $id }}" type="search" name="q" value="{{ $query }}" maxlength="100" placeholder="{{ __('market.search.placeholder') }}" class="h-11 w-full rounded-full border border-gray-300 bg-white pl-11 pr-24 text-base outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200">
        <button type="submit" class="absolute right-1 top-1 h-9 w-20 whitespace-nowrap rounded-full bg-emerald-600 text-center text-sm font-medium text-white hover:bg-emerald-700">{{ __('ui.search') }}</button>
    </div>
</form>
