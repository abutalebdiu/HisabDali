{{-- M66.04 What is left of what was bought in the season, by publisher. Needs $season, $tab, $manage, $groups (publisher => rows), $formats. Written by hand (batch 40). --}}
@php use App\Modules\BookSeasons\Support\SeasonReport; use App\Modules\CoreReports\Support\Fmt; @endphp
<x-layouts.panel :title="$season->name">
    @include('book_seasons::partials.head')
    <p class="mb-3 max-w-2xl text-sm text-gray-600">{{ __('book_seasons.left.help') }}</p>
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.book_seasons.show', [$season, 'tab' => 'left', 'export' => $f])])
    @if ($groups->isEmpty())<p class="card max-w-2xl text-gray-600">{{ __('book_seasons.left.none') }}</p>@endif
    @foreach ($groups as $publisher => $rows)
        <section class="card mb-3 max-w-3xl"><h2 class="font-semibold">{{ SeasonReport::word((string) $publisher) }}</h2>
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($rows as $r)<li class="flex justify-between gap-3 py-2.5"><span><span class="font-medium">{{ $r['good']->item->name }}</span><span class="block text-xs text-gray-600">{{ __('book_seasons.left.line', ['bought' => Fmt::qty($r['bought']), 'returned' => Fmt::qty($r['returned'])]) }}</span></span><span class="shrink-0 font-semibold">{{ Fmt::qty($r['kept'], $r['good']->item->unitSymbol()) }}</span></li>@endforeach</ul></section>
    @endforeach
    @allowed('core.purchase.return.create')@if ($groups->isNotEmpty())<a href="{{ route('panel.publisher_returns.create') }}" class="btn-primary print:hidden">{{ __('publisher_returns.new') }}</a>@endif @endallowed
</x-layouts.panel>
