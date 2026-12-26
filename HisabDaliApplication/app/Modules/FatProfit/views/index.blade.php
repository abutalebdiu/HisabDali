{{--
    M59.05 Cost and profit of every animal, lot by lot (/panel/fat_profit).
    Needs $names (lot id => name), $lot, $lots (FatResults::lots), $sum, $apart
    (FatResults::apart, or null when one lot is chosen), $formats. Added by hand (batch 36).
--}}
@php
    use App\Modules\FatProfit\Support\AnimalResult; use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable;
    $url = route('panel.fat_profit.index'); $day = fn (string $d) => Display::date(CarbonImmutable::parse($d)); $chip = 'rounded-full border px-3 py-1.5'; $on = 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800'; $off = 'border-gray-200 bg-white text-gray-600';
    $taka = fn (int $p) => $p === 0 ? '' : Money::signed($p); $color = fn (object $r) => $r->there ? '' : ($r->money['left'] < 0 ? 'text-red-700' : 'text-emerald-700');
@endphp
<x-layouts.panel :title="__('fat_profit.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('fat_profit.title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('fat_profit.intro') }}</p>
    @includeIf('fat_cattle::partials.nav', ['at' => 'profit'])
    @if (session('report_error'))<p class="card my-3 !py-2 text-red-700" role="alert">{{ session('report_error') }}</p>@endif
    @if (count($names) > 1)<nav class="mb-3 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('fat_costs.columns.lot') }}"><a href="{{ $url }}" @class([$chip, $on => $lot === null, $off => $lot !== null])>{{ __('fat_profit.all_lots') }}</a>@foreach ($names as $id => $name)<a href="{{ $url.'?lot='.$id }}" @class([$chip, $on => $lot === (string) $id, $off => $lot !== (string) $id])>{{ $name }}</a>@endforeach</nav>@endif
    @if ($lots === [])<p class="card max-w-3xl text-gray-600">{{ __('fat_profit.none') }}</p>@endif
    @foreach ($lots as $i => $l)
        <section class="mb-5" aria-labelledby="lot-{{ $i }}">
            <h2 id="lot-{{ $i }}" class="mb-1 text-lg font-semibold">{{ $l['name'] }}</h2>
            <dl class="mb-2 grid max-w-3xl grid-cols-3 gap-2 text-sm">@foreach (['cost' => $l['sum']['cost'], 'got' => $l['sum']['sold'] + $l['sum']['produce'], 'left' => $l['sum']['left']] as $k => $paisa)<div class="card !p-3"><dt class="text-gray-600">{{ __('fat_profit.'.($k === 'left' && $l['here'] > 0 ? 'left_yet' : $k)) }}</dt><dd class="text-base font-semibold sm:text-xl">{{ Money::signed($paisa) }}</dd></div>@endforeach</dl>
            @if ($l['here'] > 0)<p class="mb-2 max-w-3xl text-sm text-amber-900">{{ __('fat_profit.here_note', ['n' => Display::number($l['here'])]) }}</p>@endif
            @if ($l['best'])<p class="mb-2 text-sm text-emerald-800">{{ __('fat_profit.best', ['name' => $l['best']->unit->label(), 'left' => Money::signed($l['best']->money['left'])]) }}</p>@endif
            <ul class="space-y-2 md:hidden print:hidden">@foreach ($l['rows'] as $r)<li><a href="{{ route('panel.fat_profit.show', $r->unit->getKey()) }}" class="card block !p-3 text-sm"><span class="flex justify-between gap-3"><span class="font-medium">{{ $r->unit->label() }} <span class="text-xs font-normal text-gray-500">{{ __('fat_profit.states.'.$r->state) }}, {{ __('fat_profit.days', ['n' => Display::number($r->days)]) }}</span></span><span @class(['shrink-0 font-semibold', $color($r)])>{{ $r->there ? __('fat_profit.spent', ['sum' => Money::signed($r->money['cost'])]) : Money::signed($r->money['left']) }}</span></span>
                <span class="text-xs text-gray-600">{{ __('fat_profit.cost') }} {{ Money::signed($r->money['cost']) }}@if (! $r->there) · {{ __('fat_profit.columns.sold') }} {{ Money::signed($r->money['sold']) }}@endif @if ($r->grown) · {{ __('fat_profit.kilo_short', ['taka' => Money::show($r->grown->paisa)]) }}@endif</span></a></li>@endforeach</ul>
            <div class="card hidden overflow-x-auto p-0 text-sm md:block print:block"><table class="w-full">
                <thead><tr class="border-b border-gray-200 text-left align-bottom text-xs text-gray-500"><th class="px-3 py-2 font-medium">{{ __('fat_profit.columns.name') }}</th><th class="px-2 py-2 text-right font-medium">{{ __('fat_profit.columns.days') }}</th>@foreach ([...AnimalResult::COSTS, 'cost', 'sold', 'left', 'per_day', 'kilo'] as $c)<th class="px-2 py-2 text-right font-medium">{{ __('fat_profit.columns.'.$c) }}</th>@endforeach</tr></thead>
                <tbody class="divide-y divide-gray-100">@foreach ($l['rows'] as $r)<tr class="align-top"><td class="px-3 py-2"><a href="{{ route('panel.fat_profit.show', $r->unit->getKey()) }}" class="font-medium hover:underline">{{ $r->unit->label() }}</a><span class="block text-xs text-gray-500">{{ __('fat_profit.states.'.$r->state) }}@if (! $r->there) · {{ $day($r->until) }}@endif</span></td><td class="px-2 py-2 text-right">{{ Display::number($r->days) }}</td>
                    @foreach ([...AnimalResult::COSTS, 'cost'] as $c)<td @class(['whitespace-nowrap px-2 py-2 text-right', 'font-semibold' => $c === 'cost'])>{{ $taka($r->money[$c]) }}</td>@endforeach
                    <td class="whitespace-nowrap px-2 py-2 text-right">{{ $taka($r->money['sold'] + $r->money['produce']) }}</td><td @class(['whitespace-nowrap px-2 py-2 text-right font-semibold', $color($r)])>{{ $r->there ? '' : Money::signed($r->money['left']) }}</td><td class="whitespace-nowrap px-2 py-2 text-right">{{ $r->per_day === null ? '' : Money::signed($r->per_day) }}</td><td class="whitespace-nowrap px-2 py-2 text-right">{{ $r->grown === null ? '' : Money::show($r->grown->paisa) }}</td></tr>@endforeach</tbody>
                <tfoot><tr class="border-t border-gray-200 font-semibold"><td class="px-3 py-2" colspan="2">{{ __('fat_costs.total') }}</td>@foreach ([...AnimalResult::COSTS, 'cost'] as $c)<td class="whitespace-nowrap px-2 py-2 text-right">{{ $taka($l['sum'][$c]) }}</td>@endforeach<td class="whitespace-nowrap px-2 py-2 text-right">{{ $taka($l['sum']['sold'] + $l['sum']['produce']) }}</td><td class="whitespace-nowrap px-2 py-2 text-right">{{ Money::signed($l['sum']['left']) }}</td><td colspan="2"></td></tr></tfoot></table></div>
        </section>
    @endforeach
    @if ($lots !== [])<p class="mb-3 max-w-3xl text-xs text-gray-600">{{ __('fat_profit.notes') }}</p>@endif
    @if ($apart !== null && ($lots !== [] || $apart['cost'] !== 0 || $apart['income'] !== 0))
        <section class="card mb-4 max-w-3xl text-sm" aria-labelledby="farm"><h2 id="farm" class="font-semibold">{{ __('fat_profit.farm') }}</h2>
            <table class="mt-2 w-full"><thead><tr class="text-right text-xs text-gray-500"><th></th>@foreach (['cost', 'got', 'left'] as $k)<th class="py-1 pl-3 font-medium">{{ __('fat_profit.'.$k) }}</th>@endforeach</tr></thead>
                <tbody class="divide-y divide-gray-100">@foreach (['animals' => [$sum['cost'], $sum['sold'] + $sum['produce'], $sum['left']], 'apart' => [$apart['cost'], $apart['income'], $apart['income'] - $apart['cost']], 'whole' => [$sum['cost'] + $apart['cost'], $sum['sold'] + $sum['produce'] + $apart['income'], $sum['left'] + $apart['income'] - $apart['cost']]] as $who => $three)<tr @class(['font-semibold' => $who === 'whole'])><td class="py-2">{{ __('fat_profit.who.'.$who) }}</td>@foreach ($three as $p)<td class="whitespace-nowrap py-2 pl-3 text-right">{{ Money::signed($p) }}</td>@endforeach</tr>@endforeach</tbody></table>
            @if ($apart['costs'] !== [] || $apart['incomes'] !== [])<h3 class="mt-3 font-medium">{{ __('fat_costs.loose') }}</h3><p class="help">{{ __('fat_costs.loose_help') }}</p>
                <ul class="mt-1 divide-y divide-gray-100">@foreach (['cost' => 'costs', 'got' => 'incomes'] as $word => $list)@foreach ($apart[$list] as $a)<li class="flex justify-between gap-3 py-1"><span>{{ $a['name'] }} <span class="text-xs text-gray-500">({{ __('fat_profit.'.$word) }})</span></span><span>{{ Money::signed($a['paisa']) }}</span></li>@endforeach @endforeach</ul>@endif</section>
    @endif
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => $url.'?'.http_build_query(array_filter(['lot' => $lot]) + ['export' => $f])])
</x-layouts.panel>
