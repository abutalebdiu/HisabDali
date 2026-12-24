{{-- M48.07 Land and buildings, or things, of the mosque (/panel/mosque_assets?group=things). Needs what AssetsController::index gives. Added by hand (batch 30). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\MosqueAssets\Support\AssetsBook; use App\Support\Display; $none = $assets->isEmpty() && $search === '' && ! $gone; $keep = array_filter(['group' => $group === 'things' ? 'things' : null]); @endphp
<x-layouts.panel :title="__('mosque_assets.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('mosque_assets.title') }}</h1><p class="mt-1 max-w-2xl text-sm text-gray-600">{{ __('mosque_assets.intro') }}</p></div>
        <div class="flex flex-wrap gap-2">@if ($manage)<a href="{{ route('panel.mosque_assets.create') }}" class="btn-primary py-3">+ {{ __('mosque_assets.buttons.add') }}</a>@endif<a href="{{ route('panel.mosque_assets.print') }}" class="btn-secondary">{{ __('mosque_assets.buttons.paper') }}</a></div>
    </div>
    @include('mosque_assets::partials.nav', ['at' => $group])
    <p class="mb-3 text-sm text-gray-600">{{ __('mosque_assets.counts', ['places' => Display::number((string) $counts['places']), 'things' => Display::number((string) $counts['things'])]) }}</p>
    @unless ($none)
        <form method="GET" action="{{ route('panel.mosque_assets.index') }}" class="mb-3 flex max-w-3xl flex-wrap gap-2" role="search">
            @if ($group === 'things')<input type="hidden" name="group" value="things">@endif
            <input type="search" name="q" value="{{ $search }}" class="input min-w-0 flex-1" placeholder="{{ __('mosque_assets.search.'.$group) }}" aria-label="{{ __('ui.search') }}">
            <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        </form>
    @endunless
    @if ($notLooked > 0 && ! $gone)<p class="mb-3 max-w-3xl rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">{{ __('mosque_assets.look.waiting', ['n' => Display::number((string) $notLooked)]) }} @if ($manage)<a href="{{ route('panel.mosque_assets.look') }}" class="underline">{{ __('mosque_assets.nav.look') }}</a>@endif</p>@endif
    @if ($assets->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('mosque_assets.'.($none ? 'none.'.$group : 'not_found')) }}</p>@else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">
            @foreach ($assets as $a) @php $id = (string) $a->getKey(); $row = $rows[$id] ?? null; @endphp
                <li><a href="{{ route('panel.mosque_assets.show', $a) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                    <span class="min-w-0"><span class="block font-medium">{{ $a->name }}@if ($row?->came === 'waqf')<span class="ml-1 rounded-full bg-emerald-100 px-2 py-0.5 text-xs text-emerald-800">{{ __('mosque_assets.came.waqf') }}</span>@endif</span>
                        <span class="block text-sm text-gray-600">{{ $a->typeLabel() }}@if (($line = AssetsBook::line($a, $row, $business)) !== '') · {{ $line }}@endif</span>
                        @if ($row?->dispute)<span class="block text-xs text-amber-800">{{ __('mosque_assets.has_dispute') }}</span>@endif
                        @if ($missing[$id] ?? 0)<span class="block text-xs text-amber-800">{{ __('mosque_assets.papers.missing_n', ['n' => Display::number((string) $missing[$id])]) }}</span>@endif</span>
                    @if (isset($income[$id]))<span class="shrink-0 text-right text-sm"><span class="block text-xs text-gray-600">{{ __('mosque_assets.income.this_year') }}</span><span class="font-semibold tabular-nums">{{ Money::show($income[$id]) }}</span></span>@endif
                </a></li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $assets->links() }}</div>
    @endif
    <p class="mt-3 text-sm"><a href="{{ route('panel.mosque_assets.index', $keep + ($gone ? [] : ['gone' => 1])) }}" class="btn-link !px-0">{{ __('mosque_assets.'.($gone ? 'show_here' : 'show_gone')) }}</a></p>
</x-layouts.panel>
