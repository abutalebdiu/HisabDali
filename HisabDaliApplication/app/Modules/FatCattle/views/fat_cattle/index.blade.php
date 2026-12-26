{{-- M59.01 The animals as cards by lot: days here, weight and growth, price (only for who sees money), booked, days after a medicine. Needs what FatList gives. Added by hand (batch 36). --}}
@php
    use App\Modules\FatCattle\Support\FatCattle; use App\Modules\FatCattle\Support\FatList; use App\Modules\Ledger\Support\Money; use App\Modules\Livestock\Support\UnitFigures; use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable;
    $n = fn ($v) => Display::quantity($v); $day = fn (string $d) => Display::date(CarbonImmutable::parse($d)); $kg = fn ($v) => __('fat_weights.kg', ['n' => $n($v)]);
@endphp
<x-layouts.panel :title="__('fat_cattle.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('fat_cattle.title') }}</h1><p class="mt-1 max-w-2xl text-sm text-gray-600">{{ __('fat_cattle.intro') }}</p></div>
        @allowed('agri.livestock.unit.manage')<div class="flex flex-wrap gap-2">@if (Access::allows('agri.livestock.money.create'))<a href="{{ route('panel.fat_buys.create', array_filter(['lot' => $lot === FatList::NO_LOT ? null : $lot])) }}" class="btn-primary">+ {{ __('fat_buys.new') }}</a>@endif<a href="{{ route('panel.fat_cattle.create') }}" class="btn-secondary">+ {{ __('fat_cattle.new') }}</a></div>@endallowed
    </div>
    @include('fat_cattle::partials.nav', ['at' => 'cattle'])

    @if ($all === 0 && ! $gone)<p class="card max-w-xl text-gray-600">{{ __('fat_cattle.none') }}</p>
    @else
        <form method="GET" action="{{ route('panel.fat_cattle.index') }}" class="mb-3 flex max-w-md gap-2" role="search">
            @if ($gone)<input type="hidden" name="show" value="gone">@endif @if ($lot)<input type="hidden" name="lot" value="{{ $lot }}">@endif
            <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('fat_cattle.search') }}" class="input" aria-label="{{ __('fat_cattle.search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        </form>
        @if ($lots->isNotEmpty())
            <nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('fat_lots.title') }}">
                @foreach ([[null, __('fat_cattle.all'), $all], ...$lots->filter(fn ($l) => isset($counts[$l->id]) || $l->id === $lot)->map(fn ($l) => [$l->id, $l->name, $counts[$l->id] ?? 0])->values(), ...(isset($counts['']) ? [[FatList::NO_LOT, __('fat_cattle.no_lot'), $counts['']]] : [])] as [$id, $word, $count])
                    <a href="{{ route('panel.fat_cattle.index', array_filter(['lot' => $id, 'show' => $gone ? 'gone' : null])) }}" @if ($id === $lot) aria-current="true" @endif @class(['rounded-lg border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $id === $lot, 'border-gray-200 bg-white text-gray-600' => $id !== $lot])>{{ $word }} {{ Display::number($count) }}</a>
                @endforeach
            </nav>
        @endif
        @if ($animals->isEmpty())<p class="card max-w-xl text-gray-600">{{ $gone && $search === '' ? __('fat_cattle.none_gone') : __('fat_cattle.no_match') }}</p>@endif
        @foreach ($animals->getCollection()->groupBy(fn ($u) => (string) $u->fat?->fat_lot_id) as $lotId => $group)
            @php $l = $lots[$lotId] ?? null; $togo = $gone ? null : FatList::left($l); @endphp
            <section class="mb-5" aria-labelledby="lot-{{ $lotId ?: 'none' }}">
                <div class="mb-2 flex flex-wrap items-baseline gap-x-3"><h2 id="lot-{{ $lotId ?: 'none' }}" class="font-semibold">@if ($l)<a class="hover:underline" href="{{ route('panel.fat_lots.show', $l) }}">{{ $l->name }}</a>@else{{ __('fat_cattle.no_lot') }}@endif</h2>
                    @if ($togo !== null)<p @class(['text-sm', 'text-amber-800 font-medium' => $togo <= 14, 'text-gray-600' => $togo > 14])>{{ $togo > 0 ? __('fat_cattle.card.to_sell', ['n' => Display::number($togo), 'day' => Display::date($l->sell_on)]) : ($togo === 0 ? __('fat_cattle.card.sell_today') : __('fat_cattle.card.sell_past', ['day' => Display::date($l->sell_on)])) }}</p>@endif</div>
                <ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($group as $u)
                        @php $id = (string) $u->getKey(); $w = $weights[$id]; $step = $steps[$id] ?? null; $wait = $waiting['u-'.$id]['meat'] ?? null; $trade = $trades[$id] ?? null; @endphp
                        <li class="card !p-4">
                            <a href="{{ route('panel.fat_cattle.show', $u) }}" class="flex items-start gap-3">
                                @if ($u->photo_path)<img src="{{ route('panel.livestock.photo', $u) }}" alt="{{ __('dairy_cows.photos.alt', ['name' => $u->asset->name]) }}" loading="lazy" class="h-16 w-16 shrink-0 rounded-lg object-cover">@endif
                                <span class="min-w-0 flex-1"><span class="block text-lg font-semibold text-emerald-800">{{ $u->asset->name }}</span>
                                    <span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([$u->tag && $u->tag !== $u->asset->name ? $u->tag : null, $u->kindName(), FatCattle::sortName($u), $u->colour, UnitFigures::ageOf($u)])) }}</span></span>
                                @if (! empty($booked[$id]))<span class="shrink-0 rounded-full bg-amber-100 px-2.5 py-1 text-xs font-medium text-amber-900">{{ __('fat_cattle.card.booked') }}</span>@endif
                            </a>
                            <p class="mt-2 text-sm">{{ __('fat_cattle.card.days', ['n' => Display::number(FatList::days($u))]) }}@if ($money && $trade) · {{ __('fat_cattle.card.price') }}: <strong>{{ Money::show($trade->total_paisa) }}</strong>@elseif ($money && $u->fat?->price_words) · {{ __('fat_cattle.card.price') }}: {{ $u->fat->price_words }}@endif</p>
                            <p class="mt-1 text-sm">@if ($w['last'] !== null){{ __('fat_weights.last') }}: <strong>{{ $kg($w['last']) }}</strong>@if ($estimates[$id]['last']) {{ __('fat_weights.estimate') }}@endif ({{ $day($w['last_on']) }})@if ($step) · {{ __($step['gain'] < 0 ? 'fat_weights.less_by' : 'fat_weights.a_day', ['n' => $n($step['gain'] < 0 ? abs($step['gain']) : $step['per_day'])]) }}@endif @else{{ __('fat_weights.not_yet') }}@endif</p>
                            @if ($wait)<p class="mt-1 text-sm font-medium text-red-700">{{ __('fat_cattle.card.wait', ['day' => $day($wait['until'])]) }}</p>@endif
                            @if ($gone)<p class="mt-1 text-sm text-gray-600">{{ $left[$id] ?? $u->asset->status_reason }}@if ($u->asset->status_on) · {{ Display::date($u->asset->status_on) }}@endif</p>@endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
        <div class="mt-4">{{ $animals->links() }}</div>
    @endif
    <p class="mt-5 flex flex-wrap gap-x-5 gap-y-1 text-sm">
        <a class="btn-link !px-0" href="{{ route('panel.fat_lots.index') }}">{{ __('fat_lots.title') }}</a>
        @if ($gone)<a class="btn-link !px-0" href="{{ route('panel.fat_cattle.index') }}">← {{ __('fat_cattle.nav.here') }}</a>
        @else
            @if ($all > 0)<a class="btn-link !px-0" href="{{ route('panel.fat_cattle.print', array_filter(['lot' => $lot])) }}">{{ __('dairy_cows.paper.print') }}</a>@if (Access::allows('core.report.report.export'))<a class="btn-link !px-0" href="{{ route('panel.fat_cattle.export', array_filter(['lot' => $lot])) }}">{{ __('dairy_cows.paper.excel') }}</a>@endif @endif
            <a class="btn-link !px-0" href="{{ route('panel.fat_cattle.index', ['show' => 'gone']) }}">{{ __('fat_cattle.nav.gone') }}</a>
            @allowed('agri.livestock.unit.manage')<a class="btn-link !px-0" href="{{ route('panel.fat_cattle.settings') }}">{{ __('fat_cattle.settings.title') }}</a>@endallowed
        @endif
    </p>
</x-layouts.panel>
