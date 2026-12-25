{{-- M54.03 The costs of a mess in a month. Needs $total, $heads, $who, $only, $rows, $bills, $closed and the month. Added by hand (batch 33). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\MessMoney\Support\Months; use App\Support\Access\Access;
    $w = fn (string $k, array $v = []) => __('mess_money.costs.'.$k, $v); $big = 'btn-primary justify-center !py-4 text-base'; $most = max(1, ...array_values($heads) ?: [1]);
@endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    @if (Access::allows('home.mess.cost.record'))<div class="mb-4 grid max-w-2xl grid-cols-2 gap-3"><a href="{{ route('panel.mess_costs.create') }}" class="{{ $big }}">{{ $w('bazar') }}</a><a href="{{ route('panel.mess_costs.create', ['kind' => 'other']) }}" class="btn-secondary justify-center !py-4 text-base">{{ $w('other') }}</a></div>@endif
    @include('mess_money::partials.nav', ['at' => 'costs'])
    @include('mess_money::partials.months', ['route' => 'panel.mess_costs.index'])
    @if ($closed)<p class="mb-3 max-w-2xl rounded-lg bg-gray-50 px-3 py-2 text-sm">{{ __('mess_money.errors.closed', ['month' => $label]) }}</p>@endif

    @if ($bills->isNotEmpty())
        <section class="mb-4 max-w-2xl rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900"><h2 class="font-semibold">{{ $w('bills') }}</h2>
            <ul class="mt-1 space-y-1">@foreach ($bills as $bill)<li class="flex flex-wrap items-center justify-between gap-2"><span>{{ $bill->name }} · {{ \App\Support\Display::date($bill->bill_date) }}@if ($bill->amount_paisa !== null) · {{ Money::show((int) $bill->amount_paisa) }}@endif</span>@allowed('core.ledger.bill.pay')<a href="{{ route('panel.recurring_bills.runs.pay', $bill) }}" class="font-medium underline">{{ $w('pay') }}</a>@endallowed</li>@endforeach</ul></section>
    @endif

    <section class="card mb-4 max-w-2xl"><p class="text-sm text-gray-600">{{ $w('total') }}</p><p class="text-2xl font-semibold">{{ Money::signed($total) }}</p>
        @if ($heads !== [])<h2 class="mt-3 font-semibold">{{ $w('heads') }}</h2>
            <ul class="mt-1 space-y-2">@foreach ($heads as $name => $paisa)<li><a href="{{ route('panel.mess_costs.index', ['month' => $month, 'head' => $name]) }}" @class(['flex justify-between gap-3 text-sm', 'font-semibold' => ($only['head'] ?? null) === $name])><span>{{ $name }}</span><span>{{ Money::signed($paisa) }}</span></a><span class="mt-1 block h-2 rounded bg-emerald-600" style="width: {{ max(1, min(100, (int) round(max(0, $paisa) * 100 / $most))) }}%"></span></li>@endforeach</ul>@endif
        @if ($who !== [])<h2 class="mt-4 font-semibold">{{ $w('who') }}</h2>
            <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($who as $id => $one)<li class="flex justify-between gap-3 py-1.5">@if ($id === '')<span class="text-gray-600">{{ $w('nobody') }}</span>@else<a href="{{ route('panel.mess_costs.index', ['month' => $month, 'who' => $id]) }}" @class(['underline', 'font-semibold' => ($only['who'] ?? null) === $id])>{{ $one['name'] }}</a>@endif<span>{{ Money::signed($one['paisa']) }}</span></li>@endforeach</ul>@endif
        @if ($only !== [])<p class="mt-2"><a class="btn-link !px-0" href="{{ route('panel.mess_costs.index', ['month' => $month]) }}">{{ $w('all') }}</a></p>@endif</section>

    <section class="card mb-4 max-w-2xl"><div class="flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">{{ $w('list') }}</h2>@if ($rows !== [])<span class="flex gap-2"><a class="btn-link" href="{{ route('panel.mess_costs.print', ['month' => $month]) }}">{{ $w('print') }}</a><a class="btn-link" href="{{ route('panel.mess_costs.export', ['month' => $month]) }}">{{ $w('excel') }}</a></span>@endif</div>
        @if ($rows === [])<p class="mt-2 text-gray-600">{{ $w('none') }}</p>@endif
        <ul class="mt-1 divide-y divide-gray-100">@foreach ($rows as $r)
            <li class="py-2"><span class="flex justify-between gap-3"><span class="font-medium">{{ $r['heads'] }}</span><span class="font-semibold">{{ Money::signed($r['paisa']) }}</span></span>
                <span class="block text-sm text-gray-600">{{ Months::day($r['day']) }}@if ($r['who'] !== null) · {{ $r['pocket'] ? $w('pocket', ['name' => $r['who']]) : $w($r['code'] === '5130' ? 'by' : 'by_other', ['name' => $r['who']]) }}@endif @if ($r['words'] !== null && $r['words'] !== '') · {{ $r['words'] }}@endif</span>
                <span class="flex gap-4 text-sm">@if ($r['may'])<a class="btn-link !px-0" href="{{ route('panel.mess_costs.edit', $r['id']) }}">{{ $w('fix') }}</a>@endif @if ($r['photo'])<a class="btn-link !px-0" href="{{ route('panel.mess_costs.photo', $r['id']) }}" target="_blank" rel="noopener">{{ $w('receipt') }}</a>@endif @if (! in_array($r['type'], ['expense', 'mess_own_cost'], true))<span class="text-gray-600">{{ $w('elsewhere') }}</span>@endif</span></li>
        @endforeach</ul></section>
    @allowed('core.ledger.bill.view')<p class="help max-w-2xl">{{ $w('bills_help') }} <a class="underline" href="{{ route('panel.recurring_bills.index') }}">{{ $w('bills_all') }}</a></p>@endallowed
</x-layouts.panel>
