{{-- M57.05 Flocks side by side, and what names no flock (/panel/poultry_profit). Needs $results (id => batch, name, result, cells), $older, $flocks (UnitMoney sum), $apart (Apart::of), $formats, $mayShare. Added by hand (batch 35). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\PoultryProfit\Support\FlockWords; use App\Support\Display; use Carbon\CarbonImmutable;
    $has = fn (string $c) => $results->contains(fn ($f) => $f->cells[$c] !== null);
    $sums = ['cost' => [$flocks['cost'], $apart['cost']], 'income' => [$flocks['income'], $apart['income']], 'left' => [$flocks['left'], $apart['income'] - $apart['cost']]];
@endphp
<x-layouts.panel :title="__('poultry_profit.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('poultry_profit.title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('poultry_profit.intro') }}</p>
    @include('poultry_flocks::partials.nav', ['at' => 'profit'])
    @if (session('report_error'))<p class="card my-3 !py-2 text-red-700" role="alert">{{ session('report_error') }}</p>@endif
    @if ($results->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('poultry_profit.none') }}</p>
    @else
        <div class="card mb-3 overflow-x-auto p-0 text-sm">
            <table class="w-full">
                <thead><tr class="border-b border-gray-200 text-left align-top"><th class="sticky left-0 bg-white px-3 py-2 text-xs font-medium text-gray-500">{{ __('poultry_profit.flock') }}</th>@foreach ($results as $id => $f)<th class="min-w-36 px-3 py-2 font-medium"><a href="{{ route('panel.poultry_profit.show', $id) }}" class="text-emerald-800 hover:underline">{{ $f->name }}</a><span class="block text-xs font-normal text-gray-500">{{ Display::date(CarbonImmutable::parse($f->result['from'])) }}</span></th>@endforeach</tr></thead>
                @foreach (FlockWords::GROUPS as $group => $cells)
                    @if (collect($cells)->contains($has))
                        <tbody class="divide-y divide-gray-100"><tr class="bg-gray-50"><th colspan="{{ $results->count() + 1 }}" class="px-3 py-1 text-left text-xs font-semibold text-gray-600">{{ __('poultry_profit.groups.'.$group) }}</th></tr>
                            @foreach ($cells as $c)@if ($has($c))<tr @class(['font-semibold' => in_array($c, FlockWords::BOLD, true)])><th class="sticky left-0 bg-white px-3 py-2 text-left font-[inherit]">{{ __('poultry_profit.cells.'.$c) }}</th>@foreach ($results as $f)<td @class(['px-3 py-2', 'text-red-700' => $c === 'profit' && $f->result['profit'] < 0 && ! $f->result['running']])>{{ $f->cells[$c] }}</td>@endforeach</tr>@endif @endforeach</tbody>
                    @endif
                @endforeach
            </table>
        </div>
        @if ($results->contains(fn ($f) => $f->result['running']))<p class="mb-2 max-w-3xl text-sm text-amber-900">{{ __('poultry_profit.running_note') }}</p>@endif
        <p class="mb-3 text-xs text-gray-500">{{ __('poultry_profit.income_note') }}</p>
        @if ($older !== [])<details class="mb-3 text-sm"><summary class="cursor-pointer text-emerald-700">{{ __('poultry_profit.older') }}</summary><ul class="mt-1 space-y-1">@foreach ($older as $id => $name)<li><a href="{{ route('panel.poultry_profit.show', $id) }}" class="hover:underline">{{ $name }}</a></li>@endforeach</ul></details>@endif
        @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.poultry_profit.index', ['export' => $f])])
    @endif

    <section class="card mb-4 max-w-3xl text-sm" aria-label="{{ __('poultry_profit.farm') }}">
        <h2 class="font-semibold">{{ __('poultry_profit.farm') }}</h2>
        <table class="mt-2 w-full"><thead><tr class="text-right text-xs text-gray-500"><th></th>@foreach (array_keys($sums) as $k)<th class="py-1 pl-3 font-medium">{{ __('poultry_profit.'.$k) }}</th>@endforeach</tr></thead>
            <tbody class="divide-y divide-gray-100">@foreach (['all_flocks', 'apart'] as $i => $who)<tr><td class="py-2">{{ __('poultry_profit.'.$who) }}</td>@foreach ($sums as $pair)<td class="whitespace-nowrap py-2 pl-3 text-right">{{ Money::signed($pair[$i]) }}</td>@endforeach</tr>@endforeach
                <tr class="font-semibold"><td class="py-2">{{ __('poultry_profit.total') }}</td>@foreach ($sums as $pair)<td class="whitespace-nowrap py-2 pl-3 text-right">{{ Money::signed(array_sum($pair)) }}</td>@endforeach</tr></tbody></table>
        @if ($apart['costs'] !== [] || $apart['incomes'] !== [])
            <h3 class="mt-3 font-medium">{{ __('poultry_profit.apart') }}</h3><p class="text-xs text-gray-600">{{ __('poultry_profit.apart_help') }}</p>
            <ul class="mt-1 divide-y divide-gray-100">@foreach (['cost' => 'costs', 'income' => 'incomes'] as $word => $list)@foreach ($apart[$list] as $a)<li class="flex justify-between gap-3 py-1"><span>{{ $a['name'] }} <span class="text-xs text-gray-500">({{ __('poultry_profit.'.$word) }})</span></span><span>{{ Money::signed($a['paisa']) }}</span></li>@endforeach @endforeach</ul>
        @endif
        @if ($mayShare && $results->isNotEmpty())<p class="mt-3 flex flex-wrap gap-x-4"><a href="{{ route('panel.poultry_profit.share') }}" class="btn-link !px-0">{{ __('poultry_profit.share.title') }}</a><a href="{{ route('panel.expenses.create') }}" class="btn-link !px-0">{{ __('poultry_profit.add_cost') }}</a></p>@endif
    </section>
</x-layouts.panel>
