{{-- M66.04 The pages of returns to publishers. Needs $at: list, terms, report. Added by hand (batch 40). --}}
@include('book_goods::partials.nav', ['at' => 'returns'])
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden">
    @foreach (['list' => 'panel.publisher_returns.index', 'terms' => 'panel.publisher_returns.terms', 'report' => 'panel.publisher_returns.report'] as $key => $route)<a href="{{ route($route) }}" @if ($at === $key) aria-current="page" @endif @class(['rounded-lg border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $at === $key, 'border-gray-200 bg-white text-gray-600' => $at !== $key])>{{ __('publisher_returns.nav.'.$key) }}</a>@endforeach
</nav>
