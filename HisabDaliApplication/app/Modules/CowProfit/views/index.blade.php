{{--
    M58.06 Profit by cow for some days (/panel/cow_profit). Needs $period, $book
    (CowResults::of), $common (with an equal part of the common costs), $behind
    (CowResults::behind), $formats. Added by hand (batch 36).
--}}
@php
    use App\Modules\CowProfit\Support\CowMoney; use App\Modules\CowProfit\Support\CowProfitSettings; use App\Modules\CowProfit\Support\CowResults; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $q = $period->query(); $url = route('panel.cow_profit.index'); $link = fn (array $more) => $url.'?'.http_build_query($q + $more); $sum = $book['sum']; $whole = $sum['left'] + $book['more_sum'] - $book['loose_sum'];
    $rows = $book['rows']; $taka = fn (int $p) => $p === 0 ? '' : Money::signed($p); $litre = fn (float $l) => $l > 0 ? Display::quantity(round($l, 1)) : ''; $one = fn (?int $p) => $p === null ? '' : Money::show($p);
    $mark = fn (object $r) => implode(', ', array_filter([! $r->there ? __('dairy_costs.left') : null, $r->dry ? __('cow_profit.dry') : null, $r->days_in_milk ? __('cow_profit.in_milk', ['n' => Display::number($r->days_in_milk)]) : null, $r->there && ! $r->dry && ! $r->milks && $r->group !== 'milking' ? __('dairy_cows.groups.'.$r->group) : null]));
    $color = fn (object $r, int $p) => ! $r->milks ? '' : ($p < 0 ? 'text-red-700' : 'text-emerald-700'); $names = $rows->keyBy(fn ($r) => (string) $r->unit->getKey());
@endphp
<x-layouts.panel :title="__('cow_profit.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('cow_profit.title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('cow_profit.intro') }}</p>
    @includeIf('dairy_cows::partials.nav', ['at' => 'profit'])
    @if (session('report_error'))<p class="card my-3 !py-2 text-red-700" role="alert">{{ session('report_error') }}</p>@endif
    @include('dairy_costs::partials.period', ['url' => $url, 'keep' => $common ? ['common' => 1] : []])
    @if ($rows->isEmpty() && $book['loose']->isEmpty() && $book['more']->isEmpty())<p class="card mb-4 max-w-3xl text-gray-600">{{ __('cow_profit.none') }}</p>
    @else
        <dl class="mb-3 grid max-w-3xl grid-cols-3 gap-2 text-sm">@foreach (['income' => $sum['income'] + $book['more_sum'], 'cost' => $sum['cost'] + $book['loose_sum'], 'left' => $whole] as $k => $p)<div class="card !p-3"><dt class="text-gray-600">{{ __('cow_profit.farm.'.$k) }}</dt><dd @class(['text-base font-semibold sm:text-xl', 'text-red-700' => $k === 'left' && $p < 0])>{{ Money::signed($p) }}</dd></div>@endforeach</dl>
        @if ($book['open']['litres'] > 0)<p class="mb-3 max-w-3xl rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">{{ __('cow_profit.open', ['n' => $litre($book['open']['litres']), 'sum' => Money::show($book['open']['paisa'])]) }} @if (Route::has('panel.milk_bills.index'))@allowed('agri.livestock.milk.view')<a href="{{ route('panel.milk_bills.index') }}" class="btn-link !px-0">{{ __('cow_profit.to_bills') }}</a>@endallowed @endif</p>@endif
        @if ($behind !== [])<section class="card mb-3 max-w-3xl text-sm" aria-labelledby="behind"><h2 id="behind" class="font-semibold">{{ __('cow_profit.behind', ['n' => Display::number((int) CowProfitSettings::get('hint_months'))]) }}</h2>
            <ul class="mt-1 space-y-1">@foreach ($behind as $id => $paisa)@if (isset($names[$id]))<li><a href="{{ route('panel.cow_profit.show', $id) }}" class="font-medium hover:underline">{{ $names[$id]->unit->label() }}</a>: {{ __('cow_profit.behind_by', ['sum' => Money::show($paisa)]) }}</li>@endif @endforeach</ul><p class="help">{{ __('cow_profit.behind_note') }}</p></section>@endif
        @if ($book['sharers'] > 0)<p class="mb-2 text-sm print:hidden"><a href="{{ $link($common ? [] : ['common' => 1]) }}" class="btn-link !px-0">{{ __($common ? 'cow_profit.common_off' : 'cow_profit.common_on') }}</a></p>@endif
        @if ($common)<p class="mb-2 max-w-3xl text-sm text-gray-600">{{ __('cow_profit.common_note', ['sum' => Money::show($book['loose_sum']), 'n' => Display::number($book['sharers'])]) }}</p>@endif
        <ul class="mb-4 space-y-2 md:hidden print:hidden">@foreach ($rows as $r)@php $end = $r->money['left'] - ($common ? (int) $r->share : 0); @endphp<li><a href="{{ route('panel.cow_profit.show', $r->unit->getKey()) }}" class="card block !p-3 text-sm"><span class="flex justify-between gap-3"><span class="font-medium">{{ $r->unit->label() }} <span class="text-xs font-normal text-gray-500">{{ $mark($r) }}</span></span><span @class(['shrink-0 font-semibold', $color($r, $end)])>{{ Money::signed($end) }}</span></span>
            <span class="text-xs text-gray-600">@if ($r->milks){{ __('cow_profit.litres', ['n' => $litre($r->money['litres'])]) }} · @endif{{ __('cow_profit.farm.income') }} {{ Money::signed($r->money['income']) }} · {{ __('cow_profit.farm.cost') }} {{ Money::signed($r->money['cost'] + ($common ? (int) $r->share : 0)) }}</span></a></li>@endforeach</ul>
        <div class="card mb-4 hidden overflow-x-auto p-0 text-sm md:block print:block"><table class="w-full">
            <thead><tr class="border-b border-gray-200 text-left align-bottom text-xs text-gray-500"><th class="px-3 py-2 font-medium">{{ __('cow_profit.columns.name') }}</th>@foreach (['litres', 'milk', 'more', ...CowMoney::COSTS, 'cost', 'left', ...($common ? ['share', 'after'] : []), 'litre_cost', 'litre_in'] as $c)<th class="px-2 py-2 text-right font-medium">{{ __('cow_profit.columns.'.$c) }}</th>@endforeach</tr></thead>
            <tbody class="divide-y divide-gray-100">@foreach ($rows as $r)<tr class="align-top"><td class="px-3 py-2"><a href="{{ route('panel.cow_profit.show', $r->unit->getKey()) }}" class="font-medium hover:underline">{{ $r->unit->label() }}</a><span class="block text-xs text-gray-500">{{ $mark($r) }}</span></td><td class="px-2 py-2 text-right">{{ $litre($r->money['litres']) }}</td>
                @foreach (['milk', 'more', ...CowMoney::COSTS, 'cost'] as $c)<td @class(['whitespace-nowrap px-2 py-2 text-right', 'font-semibold' => $c === 'cost'])>{{ $taka($r->money[$c]) }}</td>@endforeach
                <td @class(['whitespace-nowrap px-2 py-2 text-right font-semibold', $color($r, $r->money['left'])])>{{ Money::signed($r->money['left']) }}</td>@if ($common)<td class="whitespace-nowrap px-2 py-2 text-right">{{ $one($r->share) }}</td><td @class(['whitespace-nowrap px-2 py-2 text-right font-semibold', $color($r, $r->money['left'] - (int) $r->share)])>{{ Money::signed($r->money['left'] - (int) $r->share) }}</td>@endif
                <td class="whitespace-nowrap px-2 py-2 text-right">{{ $one(CowResults::perLitre($r->money['cost'] + ($common ? (int) $r->share : 0), $r->money['litres'])) }}</td><td class="whitespace-nowrap px-2 py-2 text-right">{{ $one(CowResults::perLitre($r->money['milk'], $r->money['litres'])) }}</td></tr>@endforeach</tbody>
            <tfoot><tr class="border-t border-gray-200 font-semibold"><td class="px-3 py-2">{{ __('cow_profit.all') }}</td><td class="px-2 py-2 text-right">{{ $litre($sum['litres']) }}</td>@foreach (['milk', 'more', ...CowMoney::COSTS, 'cost'] as $c)<td class="whitespace-nowrap px-2 py-2 text-right">{{ $taka($sum[$c]) }}</td>@endforeach<td class="whitespace-nowrap px-2 py-2 text-right">{{ Money::signed($sum['left']) }}</td>@if ($common)<td class="whitespace-nowrap px-2 py-2 text-right">{{ $taka($book['loose_sum']) }}</td><td class="whitespace-nowrap px-2 py-2 text-right">{{ Money::signed($sum['left'] - $book['loose_sum']) }}</td>@endif<td class="whitespace-nowrap px-2 py-2 text-right">{{ $one(CowResults::perLitre($sum['cost'] + ($common ? $book['loose_sum'] : 0), $sum['litres'])) }}</td><td class="whitespace-nowrap px-2 py-2 text-right">{{ $one(CowResults::perLitre($sum['milk'], $sum['litres'])) }}</td></tr></tfoot></table></div>
        <div class="mb-4 grid max-w-4xl gap-4 md:grid-cols-2">
            <section class="card text-sm" aria-labelledby="loose"><h2 id="loose" class="font-semibold">{{ __('cow_profit.loose') }}</h2><p class="help">{{ __('cow_profit.loose_help') }}</p>
                @if ($book['loose']->isEmpty() && $book['more']->isEmpty())<p class="mt-1 text-gray-600">{{ __('cow_profit.no_loose') }}</p>@endif
                <ul class="divide-y divide-gray-100">@foreach (['income' => 'more', 'cost' => 'loose'] as $word => $list)@foreach ($book[$list] as $l)<li class="flex justify-between gap-3 py-1.5"><span>{{ $l->name }} <span class="text-xs text-gray-500">({{ __('cow_profit.farm.'.$word) }})</span></span><span>{{ Money::signed($l->paisa) }}</span></li>@endforeach @endforeach</ul></section>
            <section class="card space-y-2 text-sm" aria-labelledby="apart"><h2 id="apart" class="font-semibold">{{ __('cow_profit.apart') }}</h2>
                @if ($book['bought'] !== 0)<p>{{ __('cow_profit.bought', ['sum' => Money::signed($book['bought'])]) }}</p>@endif
                @if ($book['sold'] !== 0)<p>{{ __('cow_profit.sold', ['sum' => Money::signed($book['sold'])]) }}</p>@endif
                @if ($book['went'] !== [])<p>{{ __('cow_profit.went', ['list' => collect($book['went'])->map(fn ($l, $k) => __('cow_profit.wents.'.$k, ['n' => $litre($l)]))->implode(', ')]) }}</p>@endif
                <p class="text-gray-600">{{ __('cow_profit.notes') }}</p></section>
        </div>
    @endif
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => $link(($common ? ['common' => 1] : []) + ['export' => $f])])
</x-layouts.panel>
