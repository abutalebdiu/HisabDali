{{-- M66.04 Terms of return of each publisher or supplier. Needs $suppliers, $terms (by party id), $search, $manage. Written by hand (batch 40): one row beside each supplier, not a list of its own. --}}
<x-layouts.panel :title="__('publisher_returns.nav.terms')">
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('publisher_returns.nav.terms') }}</h1>
    @include('book_seasons::partials.returns_nav', ['at' => 'terms'])
    <p class="mb-3 max-w-2xl text-sm text-gray-600">{{ __('publisher_returns.terms.help') }}</p>
    @if ($suppliers->count() > 8 || $search !== '')<form method="GET" class="mb-3 flex gap-2" role="search"><input type="search" name="q" value="{{ $search }}" placeholder="{{ __('ui.search_placeholder') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>@endif
    @if ($suppliers->isEmpty())<p class="card max-w-2xl text-gray-600">{{ $search === '' ? __('publisher_returns.no_supplier') : __('ui.no_match') }}</p>@else
        <ul class="card max-w-2xl divide-y divide-gray-100 !py-1">@foreach ($suppliers as $p)<li class="flex items-center justify-between gap-3 py-3"><span><span class="font-medium">{{ $p->name }}</span><span class="block text-sm text-gray-600">@include('book_seasons::partials.terms', ['term' => $terms->get((string) $p->id)])</span></span>@if ($manage)<a href="{{ route('panel.publisher_returns.terms.edit', $p->id) }}" class="btn-link">{{ __('ui.edit') }}</a>@endif</li>@endforeach</ul>
    @endif
</x-layouts.panel>
