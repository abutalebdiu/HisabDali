{{-- M74.05 The costs of a month (/panel/coaching_costs). Needs what CoachingCostController::index() gives. Added by hand (batch 44). --}}
@php
    use App\Modules\CoachingCosts\Controllers\CoachingCostController; use App\Modules\CoachingCosts\Support\Costs; use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('coaching_costs.'.$k, $v); $me = (string) auth()->id();
    $at = fn (array $q = []) => route('panel.coaching_costs.index', array_filter($q + ['month' => $month->format('Y-m'), 'kind' => $kind, 'batch' => $batch === null ? null : (string) $batch->getKey()], filled(...)));
    $ofBatch = $batches->mapWithKeys(fn ($x) => [(string) $x->operation_id => (string) $x->getKey()])->all();
@endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ $w('intro') }}</p>
    @include('coaching_costs::partials.nav', ['at' => 'costs'])
    @error('why')<p class="error mb-3" role="alert">{{ $message }}</p>@enderror
    @if ($may)<section class="mb-4 print:hidden"><h2 class="mb-2 font-semibold">{{ $w('write') }}</h2>@include('coaching_costs::partials.buttons', ['batch' => null])
        @allowed('core.ledger.bill.view')<p class="help mt-2">{{ $w('help.bills') }} <a href="{{ route('panel.recurring_bills.index') }}" class="underline">{{ $w('nav.bills') }}</a></p>@endallowed</section>@endif

    <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><h2 class="text-lg font-semibold">{{ Fmt::month($month->format('Y-m')) }}</h2>
        <p class="flex gap-4 text-sm"><a href="{{ $at(['month' => $month->subMonth()->format('Y-m')]) }}" class="underline">← {{ $w('before') }}</a>@unless ($isNow)<a href="{{ $at(['month' => $month->addMonth()->format('Y-m')]) }}" class="underline">{{ $w('after') }} →</a>@endunless</p></div>
    <section class="card mb-4 max-w-3xl !p-0">
        <p class="flex flex-wrap items-baseline justify-between gap-2 px-4 py-3"><span class="font-semibold">{{ $w('total') }}</span><span><span class="text-xl font-semibold tabular-nums">{{ Money::signed($sums['now']) }}</span> <span class="block text-right text-sm text-gray-600">{{ $w('last', ['sum' => Money::signed($sums['before'])]) }}</span></span></p>
        @foreach (['kinds', 'batches'] as $part)
            @continue($part === 'batches' && count($sums['batches']) < 2)
            @if ($sums[$part] !== [])<table class="w-full border-t border-gray-100 text-sm"><thead><tr class="text-gray-600"><th class="px-4 py-2 text-left font-medium">{{ $w('by_'.$part) }}</th><th class="px-2 py-2 text-right font-medium">{{ $w('this_month') }}</th><th class="px-4 py-2 text-right font-medium">{{ $w('month_before') }}</th></tr></thead>
                <tbody class="divide-y divide-gray-100">@foreach ($sums[$part] as $row)@php $to = $part === 'kinds' ? $at(['kind' => $row['key']]) : (isset($ofBatch[$row['key']]) ? $at(['batch' => $ofBatch[$row['key']]]) : null); @endphp<tr><td class="px-4 py-2">@if ($to)<a href="{{ $to }}#list" class="underline decoration-gray-300 hover:decoration-gray-600">{{ $row['name'] }}</a>@else{{ $row['name'] }}@endif</td><td class="px-2 py-2 text-right font-medium tabular-nums">{{ Money::signed($row['now']) }}</td><td class="px-4 py-2 text-right tabular-nums text-gray-600">{{ Money::signed($row['before']) }}</td></tr>@endforeach</tbody></table>@endif
        @endforeach
        <p class="help border-t border-gray-100 px-4 py-3">{{ $w('pay_apart') }}</p>
    </section>

    <section id="list" class="card max-w-3xl !p-0"><div class="flex flex-wrap items-baseline justify-between gap-2 px-4 pt-4"><h2 class="font-semibold">{{ $w('list') }}</h2>
            @if ($kind !== null || $batch !== null)<p class="text-sm">{{ implode(' · ', array_filter([$kind === null ? null : $w('kinds.'.$kind), $batch?->name()])) }} <a href="{{ route('panel.coaching_costs.index', ['month' => $month->format('Y-m')]) }}" class="underline">{{ $w('all') }}</a></p>@endif</div>
        @if ($costs->isEmpty())<p class="px-4 pb-4 pt-1 text-sm text-gray-600">{{ $w('none') }}</p>
        @else<ul class="divide-y divide-gray-100">@foreach ($costs as $v)
            @php $owed = $v->isPosted() ? $v->duePaisa() : 0; $label = CoachingCostController::label($v); @endphp
            <li class="px-4 py-3 text-sm"><div @class(['flex justify-between gap-3', 'text-gray-500' => $v->isReversed()])>
                <span class="min-w-0"><span class="block font-medium">@if ($canOpen)<a href="{{ route('panel.expenses.show', $v) }}" class="hover:underline">{{ $label }}</a>@else{{ $label }}@endif</span>
                    @if ($v->notes)<span class="block text-gray-700">{{ $v->notes }}</span>@endif
                    <span class="block text-xs text-gray-600">{{ implode(' · ', array_filter([Display::date($v->voucher_date), Display::digits((string) $v->number), $byOp[(string) $v->operation_id] ?? null, $v->party?->name, $v->isReversed() ? $w('taken_back') : null])) }}</span></span>
                <span class="shrink-0 text-right"><span @class(['font-semibold tabular-nums', 'line-through' => $v->isReversed()])>{{ Money::show((int) $v->total_paisa) }}</span>@if ($owed > 0)<span class="block text-xs text-amber-800">{{ $w('owed', ['sum' => Money::show($owed)]) }}</span>@endif</span></div>
                @if ($may && Costs::mayUndo($v, $me))<details class="mt-1 print:hidden"><summary class="cursor-pointer text-xs text-red-700">{{ $w('undo') }}</summary><form method="POST" action="{{ route('panel.coaching_costs.undo', $v) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf<x-form.text name="why" :id="'why_'.$loop->index" :label="$w('fields.why')" maxlength="200" required /><button type="submit" class="btn-danger">{{ $w('undo') }}</button></form></details>@endif</li>
        @endforeach</ul>@endif</section>
    <div class="mt-3 max-w-3xl">{{ $costs->links() }}</div>
    @allowed('core.report.report.export')@if ($costs->isNotEmpty())<p class="mt-3 flex flex-wrap gap-2 print:hidden">@foreach (['pdf', 'xlsx'] as $format)<a href="{{ $at(['export' => $format]) }}" class="btn-secondary">{{ __('reports.export.formats.'.$format) }}</a>@endforeach</p>@endif @endallowed
</x-layouts.panel>
