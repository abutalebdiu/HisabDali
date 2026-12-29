{{-- M66.04 Whose books go back. Needs $suppliers, $terms (by party id), $search. Written by hand (batch 40). --}}
<x-layouts.panel :title="__('publisher_returns.new')">
    <a href="{{ route('panel.publisher_returns.index') }}" class="btn-link !px-0">← {{ __('publisher_returns.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold">{{ __('publisher_returns.who') }}</h1>
    @if ($suppliers->count() > 8 || $search !== '')
        <form method="GET" class="mb-3 flex gap-2" role="search"><input type="search" name="q" value="{{ $search }}" placeholder="{{ __('ui.search_placeholder') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
    @endif
    @if ($suppliers->isEmpty())<p class="card max-w-2xl text-gray-600">{{ $search === '' ? __('publisher_returns.no_supplier') : __('ui.no_match') }}</p>@else
        <ul class="card max-w-2xl divide-y divide-gray-100 !p-0">@foreach ($suppliers as $p)<li><a href="{{ route('panel.publisher_returns.create', ['supplier' => $p->id]) }}" class="block px-4 py-3 hover:bg-gray-50"><span class="font-medium">{{ $p->name }}</span><span class="block text-sm text-gray-600">@include('book_seasons::partials.terms', ['term' => $terms->get((string) $p->id)])</span></a></li>@endforeach</ul>
    @endif
</x-layouts.panel>
