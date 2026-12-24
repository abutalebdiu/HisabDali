{{-- M50.03 The costs of a month (/panel/flat_costs). Needs what FlatCostController::index() gives. Added by hand (batch 31). --}}
@php
    use App\Modules\CoreReports\Support\Fmt; use App\Modules\FlatCosts\Support\BuildingCosts; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Facades\Route;
    $w = fn (string $k, array $v = []) => __('flat_costs.'.$k, $v); $at = fn ($m) => route('panel.flat_costs.index', ['month' => $m->format('Y-m')]);
    $canPay = Access::allows('core.ledger.bill.pay'); $kinds = array_diff(array_keys(BuildingCosts::KINDS), $hasPay ? ['guard'] : []);
@endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ $w('intro') }}</p>
    @include('flat_costs::partials.nav', ['at' => 'index'])
    @error('why')<p class="error mb-3" role="alert">{{ $message }}</p>@enderror
    @if ($may)<section class="mb-4"><h2 class="mb-2 font-semibold">{{ $w('write') }}</h2>
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">@foreach ($kinds as $kind)<a href="{{ route('panel.flat_costs.create', ['kind' => $kind]) }}" class="card flex min-h-16 items-center justify-center !p-3 text-center text-base font-medium text-emerald-800 hover:bg-gray-50">{{ $w('kinds.'.$kind) }}</a>@endforeach</div></section>@endif
    @if ($hasPay)<section class="card mb-4 text-sm"><h2 class="font-semibold">{{ $w('pay.title') }}</h2>
        <p class="mt-1 text-gray-700">{{ $w('pay.help') }} {{ $w('pay.sum', ['sum' => Money::signed($pay)]) }}</p>
        @if (Access::allows('hr.salary.view') && Route::has('panel.payroll.index'))<p class="mt-2"><a href="{{ route('panel.payroll.index') }}" class="underline">{{ $w('pay.go') }}</a></p>@endif</section>@endif

    <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><h2 class="text-lg font-semibold">{{ Fmt::month($month->format('Y-m')) }}</h2>
        <p class="flex gap-4 text-sm"><a href="{{ $at($month->subMonth()) }}" class="underline">← {{ $w('before') }}</a>@unless ($isNow)<a href="{{ $at($month->addMonth()) }}" class="underline">{{ $w('after') }} →</a>@endunless</p></div>
    <section class="card mb-4 !p-0">
        <p class="flex flex-wrap items-baseline justify-between gap-2 px-4 py-3"><span class="font-semibold">{{ $w('total') }}</span><span><span class="text-xl font-semibold tabular-nums">{{ Money::signed($sums['now']) }}</span> <span class="block text-right text-sm text-gray-600">{{ $w('last', ['sum' => Money::signed($sums['before'])]) }}</span></span></p>
        @foreach (['heads', 'funds'] as $part)
            @continue($part === 'funds' && ! $funded)
            @if ($sums[$part] !== [])<table class="w-full border-t border-gray-100 text-sm"><thead><tr class="text-gray-600"><th class="px-4 py-2 text-left font-medium">{{ $w('by_'.$part) }}</th><th class="px-2 py-2 text-right font-medium">{{ $w('this_month') }}</th><th class="px-4 py-2 text-right font-medium">{{ $w('month_before') }}</th></tr></thead>
                <tbody class="divide-y divide-gray-100">@foreach ($sums[$part] as $row)<tr><td class="px-4 py-2">{{ $row['name'] }}</td><td class="px-2 py-2 text-right font-medium tabular-nums">{{ Money::signed($row['now']) }}</td><td class="px-4 py-2 text-right tabular-nums text-gray-600">{{ Money::signed($row['before']) }}</td></tr>@endforeach</tbody></table>@endif
        @endforeach
    </section>

    @if ($share['flats'] > 0 && $share['sum'] > 0)<section class="card mb-4 text-sm"><h2 class="font-semibold">{{ $w('share.title') }}</h2>
        <p class="mt-1">{{ $w('share.equal', ['sum' => Money::show($share['sum']), 'n' => Display::number($share['flats'])]) }} <strong class="tabular-nums">{{ Money::show($share['equal']) }}</strong></p>
        @if ($share['by_size'] !== [])<details class="mt-2"><summary class="cursor-pointer underline">{{ $w('share.size', ['n' => Display::number($share['sq_ft'])]) }}</summary><ul class="mt-2 grid gap-x-6 sm:grid-cols-2">@foreach ($share['by_size'] as $r)<li class="flex justify-between gap-3 border-b border-gray-100 py-1"><span>{{ $r['flat']->label() }} ({{ $w('share.sq_ft', ['n' => Display::number($r['flat']->sq_ft)]) }})</span><span class="tabular-nums">{{ Money::show($r['paisa']) }}</span></li>@endforeach</ul></details>
        @else<p class="mt-1 text-gray-600">{{ $w('share.no_size', ['n' => Display::number($share['no_size'])]) }}</p>@endif
        <p class="help mt-2">{{ $w('share.help') }}</p></section>@endif

    @if (Access::allows('core.ledger.bill.view'))<section class="card mb-4"><h2 class="font-semibold">{{ $w('bills.title') }}</h2>
        @if ($bills->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ $w('bills.none') }}</p>
        @else<ul class="mt-2 divide-y divide-gray-100">@foreach ($bills as $run)<li class="flex items-center justify-between gap-3 py-2 text-sm"><span><span class="block font-medium">{{ $run->name }}</span><span class="block text-gray-600">{{ $w('bills.last', ['day' => Display::date($run->last_date)]) }}@if ($run->amount_paisa) · {{ Money::show($run->amount_paisa) }}@endif</span></span>@if ($canPay)<a href="{{ route('panel.recurring_bills.runs.pay', $run) }}" class="btn-primary !px-3 !py-1.5">{{ $w('bills.pay') }}</a>@endif</li>@endforeach</ul>@endif
        <p class="mt-2 flex flex-wrap gap-x-4 text-sm">@if (Access::allows('core.ledger.bill.create'))<a href="{{ route('panel.recurring_bills.create') }}" class="underline">+ {{ $w('bills.add') }}</a>@endif<a href="{{ route('panel.recurring_bills.index') }}" class="underline">{{ $w('bills.all') }}</a></p></section>@endif
    @if (Access::allows('core.ledger.meter.view'))<section class="card mb-4 text-sm"><h2 class="font-semibold">{{ $w('meters.title') }}</h2><p class="mt-1 text-gray-600">{{ $w('meters.short') }}</p>
        <p class="mt-2 flex flex-wrap gap-x-4"><a href="{{ route('panel.meters.index') }}" class="underline">{{ $w('meters.all') }}</a>@if (Access::allows('community.building.charge.manage'))<a href="{{ route('panel.flat_costs.meters') }}" class="underline">{{ $w('nav.meters') }}</a>@endif</p></section>@endif

    <section class="card !p-0"><h2 class="px-4 pt-4 font-semibold">{{ $w('list') }}</h2>
        @if ($costs->isEmpty())<p class="px-4 pb-4 pt-1 text-sm text-gray-600">{{ $w('none') }}</p>
        @else @include('flat_costs::partials.costs') @endif</section>
    <div class="mt-3">{{ $costs->links() }}</div>
</x-layouts.panel>
