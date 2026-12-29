{{-- M66.04 How the season goes: planned, bought, sold, sent back, left; what is nearly out first. Needs $season, $tab, $manage, $rows (page), $sums, $formats. Written by hand (batch 40). --}}
@php use App\Modules\CoreReports\Support\Fmt; use App\Support\Display; @endphp
<x-layouts.panel :title="$season->name">
    @include('book_seasons::partials.head')
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.book_seasons.show', [$season, 'tab' => 'now', 'export' => $f])])
    @if ($sums['planned'] > 0)<p class="mb-3 text-lg font-semibold">{{ __('book_seasons.now.share', ['pct' => Display::number(intdiv($sums['sold_of'] * 100, $sums['planned']))]) }}</p>@endif
    @if ($rows->isEmpty())<p class="card max-w-2xl text-gray-600">{{ __('book_seasons.now.none') }}</p>@else
        <ul class="card divide-y divide-gray-100 !py-1">
            @foreach ($rows as $r)
                @php $g = $r['good']; $unit = $g->item->unitSymbol(); @endphp
                <li class="py-3">
                    <div class="flex items-start justify-between gap-3"><div class="min-w-0"><span class="font-medium">{{ $g->item->name }}</span>@if ($g->what() !== '')<span class="block text-xs text-gray-600">{{ $g->what() }}</span>@endif</div>
                        <span class="shrink-0 text-right text-sm">{{ __('book_seasons.columns.left') }}<span @class(['block font-semibold', 'text-amber-800' => $r['short']])>{{ Fmt::qty($r['left'], $unit) }}</span>@if ($r['short'])<span class="text-xs text-amber-800">{{ __('book_seasons.now.'.($r['left'] > 0 ? 'low' : 'out')) }}</span>@endif</span></div>
                    <p class="text-sm text-gray-700">{{ __('book_seasons.columns.bought') }} {{ Fmt::qty($r['bought']) }} · {{ __('book_seasons.columns.sold') }} {{ Fmt::qty($r['sold']) }}@if ($r['returned'] > 0) · {{ __('book_seasons.columns.returned') }} {{ Fmt::qty($r['returned']) }}@endif @if ($r['planned']) · {{ __('book_seasons.now.of_plan', ['n' => Fmt::qty($r['planned']), 'pct' => Display::number(intdiv(max(0, $r['sold']) * 100, $r['planned']))]) }}@endif</p>
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</x-layouts.panel>
