{{-- M85.06 Cycles beside each other, the whole farm out of the books, lease of empty days (/panel/fish_profit). Needs $cycles and $cells (by id), $more, $books, $loose, $empty, $formats. Added by hand (batch 48). --}}
@php
    use App\Modules\FishProfit\Support\ProfitPapers; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('fish_profit.'.$k, $v); $columns = array_values(array_filter(ProfitPapers::COLUMNS, fn (string $k) => collect($cells)->contains(fn (array $c) => $c[$k] !== null)));
    $sum = fn (string $side) => array_sum(array_column($books, $side)); $rows = array_filter($books, fn (array $b) => $b['cost'] !== 0 || $b['income'] !== 0);
@endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ $w('intro') }}</p>
    @include('fish_ponds::partials.nav', ['at' => 'profit'])
    @if (session('report_error'))<p class="card my-3 !py-2 text-red-700" role="alert">{{ session('report_error') }}</p>@endif

    @if ($cycles === [])
        <section class="card mb-4 max-w-xl"><p class="text-gray-600">{{ $w('none') }}</p>@allowed('agri.livestock.unit.manage')<p class="mt-3"><a href="{{ route('panel.fish_cycles.create') }}" class="btn-primary">{{ $w('start') }}</a></p>@endallowed</section>
    @else
        <div class="card mb-3 overflow-x-auto p-0 text-sm">
            <table class="w-full">
                <thead><tr class="border-b border-gray-200 text-left align-bottom text-xs text-gray-600"><th class="sticky left-0 bg-white px-3 py-2 font-medium">{{ $w('cycle') }}</th>@foreach ($columns as $k)<th class="px-3 py-2 text-right font-medium">{{ $w('cells.'.$k) }}</th>@endforeach</tr></thead>
                <tbody class="divide-y divide-gray-100">@foreach ($cycles as $id => $c)<tr class="align-top">
                    <th class="sticky left-0 min-w-36 bg-white px-3 py-3 text-left font-medium"><a href="{{ route('panel.fish_profit.show', $id) }}" class="text-emerald-800 underline">{{ $c['pond'] }}</a><span class="block text-xs font-normal text-gray-600">{{ $c['batch']->operation->title }}</span><span class="block text-xs font-normal text-gray-600">{{ ProfitPapers::day($c['from']) }}</span></th>
                    @foreach ($columns as $k)<td @class(['whitespace-nowrap px-3 py-3 text-right', 'font-semibold' => in_array($k, ['profit', 'per_kg'], true)])>{{ $cells[$id][$k] }}</td>@endforeach
                </tr>@endforeach</tbody>
            </table>
        </div>
        @if ($more > 0)<p class="mb-3 text-sm"><a href="{{ route('panel.fish_profit.index', ['all' => 1]) }}" class="btn-link !px-0">{{ $w('all', ['n' => Display::number($more)]) }}</a></p>@endif
    @endif

    @if ($empty !== [])<section class="card mb-4 max-w-3xl text-sm"><h2 class="font-semibold">{{ $w('empty.title') }}</h2><ul class="mt-1 divide-y divide-gray-100">@foreach ($empty as $e)<li class="flex justify-between gap-3 py-2"><span>{{ $w('empty.line', ['pond' => $e['pond'], 'n' => Display::number($e['days'])]) }}</span><strong>{{ Money::show($e['paisa']) }}</strong></li>@endforeach</ul><p class="help">{{ $w('empty.help') }}</p></section>@endif

    @if ($rows !== [])
        <section class="card mb-4 max-w-3xl text-sm" aria-label="{{ $w('farm.title') }}">
            <h2 class="font-semibold">{{ $w('farm.title') }}</h2><p class="help">{{ $w('farm.help') }}</p>
            <div class="overflow-x-auto"><table class="mt-2 w-full"><thead><tr class="text-right text-xs text-gray-600"><th></th>@foreach (['cost', 'income', 'left'] as $k)<th class="py-1 pl-3 font-medium">{{ $w('farm.'.$k) }}</th>@endforeach</tr></thead>
                <tbody class="divide-y divide-gray-100">@foreach ($rows as $who => $b)<tr><td class="py-2">{{ $w('farm.'.$who) }}</td>@foreach ([$b['cost'], $b['income'], $b['income'] - $b['cost']] as $paisa)<td class="whitespace-nowrap py-2 pl-3 text-right">{{ Money::signed($paisa) }}</td>@endforeach</tr>@endforeach
                    <tr class="font-semibold"><td class="py-2">{{ $w('total') }}</td>@foreach ([$sum('cost'), $sum('income'), $sum('income') - $sum('cost')] as $paisa)<td class="whitespace-nowrap py-2 pl-3 text-right">{{ Money::signed($paisa) }}</td>@endforeach</tr></tbody></table></div>
            @if ($loose !== [])<details class="mt-3"><summary class="cursor-pointer font-medium">{{ $w('farm.loose') }}</summary><ul class="mt-1 divide-y divide-gray-100">@foreach ($loose as $l)@foreach (['cost', 'income'] as $side)@if ($l[$side] !== 0)<li class="flex justify-between gap-3 py-1"><span>{{ $l['name'] }} <span class="text-xs text-gray-600">({{ $w('farm.'.$l['place']) }}, {{ $w('farm.'.$side) }})</span></span><span class="whitespace-nowrap">{{ Money::signed($l[$side]) }}</span></li>@endif @endforeach @endforeach</ul></details>@endif
            <p class="help">{{ $w('farm.note') }}</p>
        </section>
    @endif
    <p class="text-sm"><a href="{{ route('panel.fish_profit.hatchery') }}" class="btn-link !px-0">{{ $w('hatchery') }}</a></p>
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.fish_profit.index', ['export' => $f])])
</x-layouts.panel>
