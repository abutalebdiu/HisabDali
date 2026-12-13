{{-- Shop product search box: a round field with the button inside. Used twice in the shop layout (wide screens in the header row, phones on a row of its own). --}}
<form method="GET" action="{{ route('shop.products') }}" role="search" class="{{ $class }}">
    <label for="{{ $id }}" class="sr-only">{{ __('site.shop.search') }}</label>
    <div class="relative">
        <span class="pointer-events-none absolute left-4 top-3 text-gray-400">@include('site.partials.icon', ['name' => 'search', 'class' => 'h-5 w-5'])</span>
        <input id="{{ $id }}" type="search" name="q" value="{{ $query }}" maxlength="100" placeholder="{{ __('site.shop.search') }}" class="h-11 w-full rounded-full border border-gray-300 bg-white pl-11 pr-24 text-base outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200">
        <button type="submit" class="absolute right-1 top-1 h-9 w-20 whitespace-nowrap rounded-full bg-emerald-600 text-center text-sm font-medium text-white hover:bg-emerald-700">{{ __('ui.search') }}</button>
    </div>
</form>
