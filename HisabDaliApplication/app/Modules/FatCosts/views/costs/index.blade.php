{{--
    M59.02 Costs of fattening (/panel/fat_costs): the three buttons, what was
    given today, and for who may see money what the days cost by lot and by
    animal. Needs $period, $book (FatBook::of or null), $rows (of $lot or all),
    $lots (id => name), $lot, $fed (feedings of today), $mayLabour, $formats.
    Added by hand (batch 36).
--}}
@php
    use App\Modules\FatCosts\Support\FatBook; use App\Modules\FatProfit\Support\AnimalResult; use App\Modules\Ledger\Support\Money; use App\Modules\Livestock\Support\StockPick; use App\Support\Display;
    $q = $period->query(); $url = route('panel.fat_costs.index'); $sum = $book === null ? null : FatBook::sum($rows); $lotName = fn ($r) => $lots[$r->lot] ?? null;
@endphp
<x-layouts.panel :title="__('fat_costs.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('fat_costs.title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('fat_costs.intro') }}</p>
    @includeIf('fat_cattle::partials.nav', ['at' => 'costs'])
    @if (session('report_error'))<p class="card my-3 !py-2 text-red-700" role="alert">{{ session('report_error') }}</p>@endif
    <div class="mb-3 grid max-w-3xl gap-2 sm:grid-cols-3 print:hidden">
        <a href="{{ route('panel.fat_costs.feed.index') }}" class="btn-primary !py-3 text-base">{{ __('fat_costs.buttons.feed') }}</a>
        <a href="{{ route('panel.fat_costs.health.index') }}" class="btn-secondary !py-3 text-base">{{ __('fat_costs.buttons.health') }}</a>
        @if ($mayLabour)<a href="{{ route('panel.fat_costs.labour') }}" class="btn-secondary !py-3 text-base">{{ __('fat_costs.buttons.labour') }}</a>@endif
    </div>
    <p class="mb-4 max-w-3xl text-sm text-gray-600 print:hidden">{{ __('fat_costs.once') }}</p>
    <section class="card mb-4 max-w-3xl text-sm print:hidden" aria-labelledby="today-fed"><h2 id="today-fed" class="font-semibold">{{ __('fat_costs.today') }}</h2>
        @if ($fed->isEmpty())<p class="mt-1 text-gray-600">{{ __('dairy_costs.feed.none') }}</p>@endif
        <ul class="divide-y divide-gray-100">@foreach ($fed as $f)<li class="py-1.5"><a href="{{ route('panel.fat_costs.feed.show', $f) }}">{{ trim($f->name.' '.($f->qty === null ? '' : StockPick::amount($f->qty, $f->unit))) }} · {{ __('fat_costs.feed.animals', ['n' => Display::number($f->records_count)]) }}</a></li>@endforeach</ul></section>

    @if ($book !== null)
        <h2 class="mb-2 text-lg font-semibold">{{ __('fat_costs.spent') }}</h2>
        @include('dairy_costs::partials.period', ['period' => $period, 'url' => $url, 'keep' => array_filter(['lot' => $lot])])
        @if ($book['running'] === 0 && $book['trade'] === 0)<p class="card mb-4 text-gray-600">{{ __('fat_costs.none') }}</p>
        @else
            <section class="card mb-4 max-w-3xl text-sm"><p class="text-gray-600">{{ __('fat_costs.whole_farm') }}</p><p class="text-2xl font-semibold">{{ Money::signed($book['running']) }}</p>
                @if ($book['trade'] !== 0)<p class="help">{{ __('fat_costs.trade_apart', ['sum' => Money::signed($book['trade'])]) }}</p>@endif
                @if (count($book['lots']) > 1)
                    <h3 class="mt-3 font-semibold">{{ __('fat_costs.by_lot') }}</h3>
                    <ul class="divide-y divide-gray-100">@foreach ($book['lots'] as $l)<li class="flex justify-between gap-3 py-2"><span class="min-w-0">@if ($l['id'])<a href="{{ $url.'?'.http_build_query($q + ['lot' => $l['id']]) }}" class="font-medium hover:underline">{{ $l['name'] }}</a>@else<span class="font-medium">{{ $l['name'] }}</span>@endif <span class="text-xs text-gray-500">({{ __('fat_costs.feed.animals', ['n' => Display::number($l['n'])]) }})</span><span class="block text-xs text-gray-600">{{ collect(AnimalResult::KEEP)->filter(fn ($c) => $l['money'][$c] !== 0)->map(fn ($c) => __('fat_costs.columns.'.$c).' '.Money::signed($l['money'][$c]))->implode(' · ') }}</span></span><span class="shrink-0 font-semibold">{{ Money::signed($l['money']['keep']) }}</span></li>@endforeach</ul>
                @endif</section>
            <section class="mb-4" aria-labelledby="by-animal"><h3 id="by-animal" class="mb-1 font-semibold">{{ $lot === null ? __('fat_costs.by_animal') : __('fat_costs.of_lot', ['name' => $lots[$lot]]) }}</h3>
                @if ($lot !== null)<p class="mb-2 text-sm print:hidden"><a href="{{ $url.'?'.http_build_query($q) }}" class="btn-link !px-0">{{ __('fat_costs.all_lots') }}</a></p>@endif
                <ul class="space-y-2 md:hidden print:hidden">@foreach ($rows as $r)<li><a href="{{ route('panel.fat_profit.show', $r->unit->getKey()) }}" class="card block !p-3 text-sm"><span class="flex justify-between gap-3"><span class="font-medium">{{ $r->unit->label() }}@if (! $r->there) <span class="text-xs font-normal text-gray-500">({{ __('dairy_costs.left') }})</span>@endif</span><span class="font-semibold">{{ Money::signed($r->money['keep']) }}</span></span><span class="text-xs text-gray-600">{{ collect(AnimalResult::KEEP)->filter(fn ($c) => $r->money[$c] !== 0)->map(fn ($c) => __('fat_costs.columns.'.$c).' '.Money::signed($r->money[$c]))->implode(' · ') }}</span></a></li>@endforeach
                    <li class="card flex justify-between !p-3 text-sm font-semibold"><span>{{ __('fat_costs.animals_sum') }}</span><span>{{ Money::signed($sum['keep']) }}</span></li></ul>
                <div class="card hidden overflow-x-auto p-0 text-sm md:block print:block"><table class="w-full">
                    <thead><tr class="border-b border-gray-200 text-left text-xs text-gray-500"><th class="px-3 py-2 font-medium">{{ __('fat_costs.columns.name') }}</th><th class="px-3 py-2 font-medium">{{ __('fat_costs.columns.lot') }}</th>@foreach (FatBook::PARTS as $c)<th class="px-3 py-2 text-right font-medium">{{ __('fat_costs.columns.'.$c) }}</th>@endforeach</tr></thead>
                    <tbody class="divide-y divide-gray-100">@foreach ($rows as $r)<tr><td class="px-3 py-2"><a href="{{ route('panel.fat_profit.show', $r->unit->getKey()) }}" class="font-medium hover:underline">{{ $r->unit->label() }}</a>@if (! $r->there) <span class="text-xs text-gray-500">({{ __('dairy_costs.left') }})</span>@endif</td><td class="px-3 py-2 text-gray-600">{{ $lotName($r) }}</td>@foreach (FatBook::PARTS as $c)<td @class(['whitespace-nowrap px-3 py-2 text-right', 'font-semibold' => $c === 'keep'])>{{ $r->money[$c] === 0 ? '' : Money::signed($r->money[$c]) }}</td>@endforeach</tr>@endforeach</tbody>
                    <tfoot><tr class="border-t border-gray-200 font-semibold"><td class="px-3 py-2" colspan="2">{{ __('fat_costs.animals_sum') }}</td>@foreach (FatBook::PARTS as $c)<td class="whitespace-nowrap px-3 py-2 text-right">{{ Money::signed($sum[$c]) }}</td>@endforeach</tr></tfoot></table></div></section>
            <section class="card mb-4 max-w-3xl text-sm" aria-labelledby="loose"><h3 id="loose" class="font-semibold">{{ __('fat_costs.loose') }}</h3><p class="help">{{ __('fat_costs.loose_help') }}</p>
                @if ($book['loose']->isEmpty())<p class="mt-1 text-gray-600">{{ __('dairy_costs.no_loose') }}</p>
                @else<ul class="divide-y divide-gray-100">@foreach ($book['loose'] as $l)<li class="flex justify-between gap-3 py-2"><span>{{ $l->name }}</span><span>{{ Money::signed($l->paisa) }}</span></li>@endforeach<li class="flex justify-between gap-3 py-2 font-semibold"><span>{{ __('fat_costs.columns.keep') }}</span><span>{{ Money::signed($book['loose_sum']) }}</span></li></ul>@endif</section>
        @endif
        @include('livestock_books::partials.formats', ['url' => fn (string $f) => $url.'?'.http_build_query($q + array_filter(['lot' => $lot]) + ['export' => $f])])
    @endif
</x-layouts.panel>
