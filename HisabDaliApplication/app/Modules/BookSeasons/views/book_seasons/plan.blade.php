{{-- M66.04 The plan of a season by good: sold a year before, on hand, asked by schools, planned (typed), to buy. Needs $season, $tab, $manage, $goods (page), $rows of SeasonFigures::plan(), $filters, $filtered, $publishers, $yearBefore. Written by hand (batch 40). --}}
@php
    use App\Modules\CoreReports\Support\Fmt; use App\Modules\Stock\Support\Num; use App\Support\Display; use Carbon\CarbonImmutable;
    $edit = $manage && $season->isOpen();
    $plain = fn (?int $milli) => $milli === null ? null : rtrim(rtrim(Num::format($milli, 3), '0'), '.');
    $days = Display::date(CarbonImmutable::parse($yearBefore[0])).' – '.Display::date(CarbonImmutable::parse($yearBefore[1]));
    $kept = array_filter($filters);
@endphp
<x-layouts.panel :title="$season->name">
    @include('book_seasons::partials.head')
    @unless ($season->isOpen())<p class="card mb-3 max-w-2xl text-gray-600">{{ __('book_seasons.closed_help') }}</p>@endunless
    <details class="mb-3 max-w-3xl text-sm text-gray-600"><summary class="cursor-pointer text-emerald-700">{{ __('book_seasons.plan.how') }}</summary><p class="mt-1">{{ __('book_seasons.plan.how_words', ['days' => $days]) }}</p></details>
    @if ($goods->isEmpty() && ! $filtered)
        <p class="card max-w-2xl text-gray-600">{{ __('book_goods.none') }}</p>
    @else
        <form method="GET" class="mb-3 grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-center" role="search">
            <input type="hidden" name="tab" value="plan">
            <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="{{ __('ui.search_placeholder') }}" class="input col-span-2 sm:max-w-56" aria-label="{{ __('ui.search') }}">
            <select name="class" class="input sm:max-w-40" aria-label="{{ __('book_goods.fields.class_key') }}"><option value="">{{ __('book_goods.all_classes') }}</option>@foreach ((array) __('book_goods.class_words') as $key => $word)<option value="{{ $key }}" @selected($filters['class'] === (string) $key)>{{ $word }}</option>@endforeach</select>
            <select name="kind" class="input sm:max-w-40" aria-label="{{ __('book_goods.fields.kind') }}"><option value="">{{ __('book_goods.all_kinds') }}</option>@foreach ((array) __('book_goods.options.kind') as $key => $word)<option value="{{ $key }}" @selected($filters['kind'] === $key)>{{ $word }}</option>@endforeach</select>
            @if ($publishers !== [])<select name="publisher" class="input sm:max-w-48" aria-label="{{ __('book_goods.fields.publisher') }}"><option value="">{{ __('book_goods.all_publishers') }}</option>@foreach ($publishers as $word)<option value="{{ $word }}" @selected($filters['publisher'] === $word)>{{ $word }}</option>@endforeach</select>@endif
            <button type="submit" class="btn-secondary">{{ __('book_goods.show') }}</button>
            @if ($filtered)<a href="{{ route('panel.book_seasons.show', [$season, 'tab' => 'plan']) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
        </form>
        @if ($edit)
            <section class="card mb-3 max-w-3xl">
                <h2 class="font-medium">{{ __($filtered ? 'book_seasons.plan.fill_shown' : 'book_seasons.plan.fill') }}</h2>
                <div class="mt-2 flex flex-wrap items-end gap-4">
                    @foreach (['same', 'more'] as $how)
                        <form method="POST" action="{{ route('panel.book_seasons.fill', $season) }}" class="flex flex-wrap items-end gap-3">@csrf
                            @foreach ($kept as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                            @if ($how === 'more')<div class="w-28"><x-form.number name="percent" :label="__('book_seasons.plan.percent')" :decimals="0" /></div><label class="flex items-center gap-2 pb-2 text-sm"><input type="checkbox" name="over" value="1" class="h-5 w-5 rounded border-gray-300 text-emerald-600"> {{ __('book_seasons.plan.over') }}</label>@endif
                            <button type="submit" class="btn-secondary">{{ __('book_seasons.plan.'.$how) }}</button>
                        </form>
                    @endforeach
                </div>
                <p class="help mt-2">{{ __('book_seasons.plan.fill_help') }}</p>
            </section>
        @endif
        @if ($rows->isEmpty())<p class="card text-gray-600">{{ __('ui.no_match') }}</p>@else
        <form method="POST" action="{{ route('panel.book_seasons.plan', $season) }}" novalidate>@csrf
            <ul class="card divide-y divide-gray-100 !py-1">
                @foreach ($rows as $r)
                    @php $g = $r['good']; $id = $g->item_id; $unit = $g->item->unitSymbol(); $noteWord = __('book_seasons.fields.note'); @endphp
                    <li class="py-3">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0 flex-1"><p class="font-medium">{{ $g->item->name }}</p>@if ($g->what() !== '')<p class="text-xs text-gray-600">{{ $g->what() }}</p>@endif
                                <p class="mt-1 text-sm text-gray-700">{{ $r['last'] === null ? __('book_seasons.plan.no_last') : __('book_seasons.plan.last', ['n' => Fmt::qty($r['last'], $unit)]) }} · {{ __('book_seasons.plan.have', ['n' => Fmt::qty($r['have'], $unit)]) }}@if ($r['asked'] > 0) · {{ __('book_seasons.plan.asked', ['n' => Fmt::qty($r['asked'], $unit)]) }}@endif @if ($r['sold'] > 0) · {{ __('book_seasons.plan.sold', ['n' => Fmt::qty($r['sold'], $unit)]) }}@endif</p></div>
                            <div class="flex shrink-0 items-end gap-3">
                                @if ($edit)
                                    <div class="w-24"><x-form.number :name="'plan['.$id.'][qty]'" :label="__('book_seasons.plan.planned')" :value="$plain($r['planned'])" :decimals="0" /></div>
                                @else<p class="text-sm">{{ __('book_seasons.plan.planned') }}<span class="block font-semibold">{{ $r['planned'] === null ? '-' : Fmt::qty($r['planned'], $unit) }}</span></p>@endif
                                <p class="w-20 text-right text-sm">{{ __('book_seasons.plan.buy') }}<span @class(['block font-semibold', 'text-amber-800' => $r['buy'] > 0])>{{ Fmt::qty($r['buy'], $unit) }}</span></p>
                            </div>
                        </div>
                        @if ($edit)<details class="mt-1 text-sm" @if ($r['note']) open @endif><summary class="cursor-pointer text-emerald-700">{{ $noteWord }}</summary><x-form.text :name="'plan['.$id.'][note]'" :value="$r['note']" maxlength="120" :aria-label="$noteWord" /></details>
                        @elseif ($r['note'])<p class="text-sm">{{ $r['note'] }}</p>@endif
                    </li>
                @endforeach
            </ul>
            @if ($edit)<div class="sticky bottom-0 mt-3 bg-white/90 py-2"><button type="submit" class="btn-primary">{{ __('book_seasons.plan.save') }}</button> @if ($goods->hasPages())<span class="help">{{ __('book_seasons.plan.page_help') }}</span>@endif</div>@endif
        </form>
        <div class="mt-4">{{ $goods->links() }}</div>
        @endif
    @endif
</x-layouts.panel>
