{{-- M66.04 What to order for the season, by publisher. Needs $season, $groups of SeasonFigures::toBuy(), $mayBuy, $formats. Written by hand (batch 40). --}}
@php use App\Modules\BookSeasons\Support\SeasonReport; use App\Modules\CoreReports\Support\Fmt; use App\Support\Access\Access; @endphp
<x-layouts.panel :title="__('book_seasons.buy.title')">
    @include('book_seasons::partials.head', ['tab' => 'to_buy', 'manage' => Access::allows('commerce.book_shop.season.manage')])
    <p class="mb-3 max-w-2xl text-sm text-gray-600">{{ __('book_seasons.buy.help') }}</p>
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.book_seasons.to_buy', [$season, 'export' => $f])])
    @if ($groups === [])<p class="card max-w-2xl text-gray-600">{{ __('book_seasons.buy.nothing') }}</p>@endif
    @foreach ($groups as $publisher => $rows)
        <section class="card mb-3 max-w-3xl"><div class="flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">{{ SeasonReport::word((string) $publisher) }}</h2>@if ($mayBuy)<form method="POST" action="{{ route('panel.book_seasons.buy', $season) }}" class="print:hidden">@csrf<input type="hidden" name="publisher" value="{{ $publisher }}"><button type="submit" class="btn-secondary">{{ __('book_seasons.buy.button') }}</button></form>@endif</div>
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($rows as $r)<li class="flex justify-between gap-3 py-2.5"><span><span class="font-medium">{{ $r['good']->item->name }}</span><span class="block text-xs text-gray-600">{{ __('book_seasons.buy.line', ['planned' => Fmt::qty((int) $r['planned']), 'have' => Fmt::qty($r['have'])]) }}@if ($r['asked'] > 0) · {{ __('book_seasons.plan.asked', ['n' => Fmt::qty($r['asked'])]) }}@endif @if ($r['sold'] > 0) · {{ __('book_seasons.plan.sold', ['n' => Fmt::qty($r['sold'])]) }}@endif</span></span><span class="shrink-0 font-semibold">{{ Fmt::qty($r['buy'], $r['good']->item->unitSymbol()) }}</span></li>@endforeach</ul></section>
    @endforeach
</x-layouts.panel>
