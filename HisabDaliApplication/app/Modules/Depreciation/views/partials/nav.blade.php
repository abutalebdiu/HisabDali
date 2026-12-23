{{-- M33.05 Links between the pages of depreciation. Needs $at (books, runs, settings). Added by hand (batch 25). --}}
@php use App\Support\Access\Access; @endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('depreciation.title') }}">
    @foreach (array_filter(['books' => ['panel.depreciation.index', __('depreciation.nav.books')], 'runs' => ['panel.depreciation.runs.index', __('depreciation.nav.runs')], 'settings' => Access::allows('core.asset.depreciation.manage') ? ['panel.depreciation.settings', __('depreciation.nav.settings')] : null]) as $key => [$route, $label])
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ $label }}</a>
    @endforeach
</nav>
