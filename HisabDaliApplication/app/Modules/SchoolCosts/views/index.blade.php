{{-- M73.05 The costs of a month (/panel/school_costs). Needs what SchoolCostController::index() gives. Added by hand (batch 43). --}}
@php
    use App\Models\VoucherLine; use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; use App\Modules\SchoolCosts\Support\Costs; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('school_costs.'.$k, $v); $at = fn ($m) => route('panel.school_costs.index', ['month' => $m->format('Y-m')]); $me = (string) auth()->id();
@endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ $w('intro') }}</p>
    @include('school_costs::partials.nav', ['at' => 'index'])
    @error('why')<p class="error mb-3" role="alert">{{ $message }}</p>@enderror
    @if ($may)<section class="mb-4"><h2 class="mb-2 font-semibold">{{ $w('write') }}</h2>
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">@foreach (array_keys(Costs::KINDS) as $kind)<a href="{{ route('panel.school_costs.create', ['kind' => $kind]) }}" class="card flex min-h-16 items-center justify-center !p-3 text-center text-base font-medium text-emerald-800 hover:bg-gray-50">{{ $w('kinds.'.$kind) }}</a>@endforeach</div></section>@endif

    <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><h2 class="text-lg font-semibold">{{ Fmt::month($month->format('Y-m')) }}</h2>
        <p class="flex gap-4 text-sm"><a href="{{ $at($month->subMonth()) }}" class="underline">← {{ $w('before') }}</a>@unless ($isNow)<a href="{{ $at($month->addMonth()) }}" class="underline">{{ $w('after') }} →</a>@endunless</p></div>
    <section class="card mb-4 !p-0">
        <p class="flex flex-wrap items-baseline justify-between gap-2 px-4 py-3"><span class="font-semibold">{{ $w('total') }}</span><span><span class="text-xl font-semibold tabular-nums">{{ Money::signed($sums['now']) }}</span> <span class="block text-right text-sm text-gray-600">{{ $w('last', ['sum' => Money::signed($sums['before'])]) }}</span></span></p>
        @foreach (['heads', 'funds'] as $part)
            @continue($part === 'funds' && ! $funded)
            @if ($sums[$part] !== [])<table class="w-full border-t border-gray-100 text-sm"><thead><tr class="text-gray-600"><th class="px-4 py-2 text-left font-medium">{{ $w('by_'.$part) }}</th><th class="px-2 py-2 text-right font-medium">{{ $w('this_month') }}</th><th class="px-4 py-2 text-right font-medium">{{ $w('month_before') }}</th></tr></thead>
                <tbody class="divide-y divide-gray-100">@foreach ($sums[$part] as $row)<tr><td class="px-4 py-2">{{ $row['name'] }}</td><td class="px-2 py-2 text-right font-medium tabular-nums">{{ Money::signed($row['now']) }}</td><td class="px-4 py-2 text-right tabular-nums text-gray-600">{{ Money::signed($row['before']) }}</td></tr>@endforeach</tbody></table>@endif
        @endforeach
        <p class="help border-t border-gray-100 px-4 py-3">{{ $w('pay_apart') }}</p>
    </section>

    <section class="card !p-0"><h2 class="px-4 pt-4 font-semibold">{{ $w('list') }}</h2>
        @if ($costs->isEmpty())<p class="px-4 pb-4 pt-1 text-sm text-gray-600">{{ $w('none') }}</p>
        @else<ul class="divide-y divide-gray-100">@foreach ($costs as $v)
            @php $line = $v->lines->firstWhere('line_kind', VoucherLine::ACCOUNT); $label = trim((string) $line?->description) ?: (string) $line?->account?->label(); $owed = $v->isPosted() ? $v->duePaisa() : 0; @endphp
            <li class="px-4 py-3 text-sm"><div @class(['flex justify-between gap-3', 'text-gray-500' => $v->isReversed()])>
                <span class="min-w-0"><span class="block font-medium">@if ($canOpen)<a href="{{ route('panel.expenses.show', $v) }}" class="hover:underline">{{ $label }}</a>@else{{ $label }}@endif</span>
                    @if ($v->notes)<span class="block text-gray-700">{{ $v->notes }}</span>@endif
                    <span class="block text-xs text-gray-600">{{ implode(' · ', array_filter([Display::date($v->voucher_date), Display::digits((string) $v->number), $v->party?->name, $v->fund_id ? ($names[$v->fund_id] ?? null) : null, $v->isReversed() ? $w('taken_back') : null])) }}</span></span>
                <span class="shrink-0 text-right"><span @class(['font-semibold tabular-nums', 'line-through' => $v->isReversed()])>{{ Money::show((int) $v->total_paisa) }}</span>@if ($owed > 0)<span class="block text-xs text-amber-800">{{ $w('owed', ['sum' => Money::show($owed)]) }}</span>@endif</span></div>
                @if ($may && Costs::isOwn($v) && Costs::mayUndo($v, $me))<details class="mt-1 print:hidden"><summary class="cursor-pointer text-xs text-red-700">{{ $w('undo') }}</summary><form method="POST" action="{{ route('panel.school_costs.undo', $v) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf<x-form.text name="why" :id="'why_'.$loop->index" :label="$w('fields.why')" maxlength="200" required /><button type="submit" class="btn-danger">{{ $w('undo') }}</button></form></details>@endif</li>
        @endforeach</ul>@endif</section>
    <div class="mt-3">{{ $costs->links() }}</div>
</x-layouts.panel>
