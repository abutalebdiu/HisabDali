{{-- M09.01 / M09.02 Stock papers: opening stock and stock changes, newest first, with a type filter. Written by hand (batch 3). --}}
@php use App\Support\Display; use App\Modules\Stock\Support\Num; @endphp
<x-layouts.panel :title="__('stock.papers.title')">
    <h1 class="text-xl sm:text-2xl font-semibold mb-1">{{ __('stock.papers.title') }}</h1>
    <p class="text-sm text-gray-600 mb-3 max-w-2xl">{{ __('stock.papers.intro') }}</p>

    @include('stock::partials.nav', ['current' => 'papers'])

    <nav class="flex gap-2 overflow-x-auto pb-2 -mx-4 px-4 sm:mx-0 sm:px-0 mb-3" aria-label="{{ __('stock.papers.type') }}">
        @foreach ([null, 'opening', ...\App\Modules\Stock\Models\StockEntry::KINDS] as $t)
            <a href="{{ route('panel.stock.papers', array_filter(['type' => $t])) }}" @class(['shrink-0 whitespace-nowrap rounded-full px-3 py-1.5 text-sm border', 'bg-gray-900 text-white border-gray-900' => $type === $t, 'bg-white border-gray-200 text-gray-700' => $type !== $t])>{{ $t === null ? __('stock.papers.all_types') : ($t === 'opening' ? __('stock.opening.title') : __('stock.kinds.'.$t)) }}</a>
        @endforeach
    </nav>

    @if ($entries->isEmpty())
        <p class="card text-gray-600">{{ __('stock.papers.none') }}</p>
    @else
        <ul class="space-y-2">
            @foreach ($entries as $entry)
                @php $first = $entry->lines->first(); @endphp
                <li>
                    <a href="{{ route('panel.stock.paper', $entry) }}" @class(['card !p-3 flex items-start justify-between gap-3 hover:border-emerald-300', 'opacity-70' => $entry->isReversed()])>
                        <span class="min-w-0">
                            <span class="font-medium block">{{ $entry->kindLabel() }}</span>
                            <span class="text-xs text-gray-500 block truncate">{{ $entry->number }} · {{ Display::date($entry->entry_date) }}@if ($first) · {{ $first->item?->name }}@if ($entry->lines_count > 1) +{{ Display::number($entry->lines_count - 1) }}@endif @endif</span>
                        </span>
                        <span class="text-right shrink-0">
                            <span class="font-semibold block">{{ Display::money(Num::taka($entry->total_paisa)) }}</span>
                            @if ($entry->isReversed())<span class="rounded-full bg-gray-200 text-gray-700 px-2 py-0.5 text-xs">{{ __('stock.voucher.reversed_mark') }}</span>@endif
                            @if ($entry->hasFlag('shortage'))<span class="rounded-full bg-rose-50 text-rose-700 px-2 py-0.5 text-xs">{{ __('stock.shortage_word') }}</span>@endif
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $entries->links() }}</div>
    @endif
</x-layouts.panel>
