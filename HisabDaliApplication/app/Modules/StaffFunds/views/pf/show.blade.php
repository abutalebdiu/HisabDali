{{-- M79.10 One member of the provident fund (/panel/staff_funds/pf/{employee}). Needs $employee, $book, $held, $fund, $members, $leave, $percent, $today, $keys. Added by hand (batch 26). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $p = fn (string $k, array $v = []) => __('staff_funds.pf.'.$k, $v); $f = fn (string $k) => __('staff_funds.fields.'.$k); $h = fn (string $k) => __('staff_funds.help.'.$k); $now = $members->first(fn ($m) => $m->until_on === null);
@endphp
<x-layouts.panel :title="$employee->displayName().' · '.$p('title')">
    <a href="{{ route('panel.staff_funds.pf.index') }}" class="btn-link !px-0">← {{ $p('title') }}</a>
    <div class="mb-4 mt-1 flex flex-wrap items-center justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ $employee->displayName() }} <span class="text-sm font-normal text-gray-600">{{ Display::digits($employee->number) }} · {{ $now ? $p('since', ['day' => Display::date($now->from_on)]) : $p('not_member') }}</span></h1><a href="{{ route('panel.staff_funds.pf.show', [$employee, 'print' => 1]) }}" class="btn-secondary">{{ $p('print') }}</a></div>
    @foreach (['run', 'fund'] as $field) @error($field)<p class="card error mb-3 !mt-0" role="alert">{{ $message }}</p>@enderror @endforeach
    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        <div class="card !mt-0"><p class="text-sm text-gray-500">{{ $p('held') }}</p><p class="text-xl font-bold">{{ Money::show(array_sum($held)) }}</p></div>
        <div class="card !mt-0"><p class="text-sm text-gray-500">{{ $p('fund') }}</p><p class="text-xl font-bold">{{ Money::show(array_sum($fund)) }}</p></div>
        <div class="card !mt-0"><p class="text-sm text-gray-500">{{ $p('leave_now') }}</p><p class="text-xl font-bold">{{ Money::show($held['own'] + $fund['own'] + $leave['business'] + intdiv($fund['business'] * $percent, 100)) }}</p><p class="text-xs text-gray-500">{{ $p('vested', ['percent' => Display::number($percent)]) }}</p></div>
    </div>
    <h2 class="mb-2 font-semibold">{{ $p('statement') }}</h2>
    <div class="card overflow-x-auto p-0">@include('staff_funds::pf._statement')</div>
    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        @if (Access::allows('hr.fund.manage') && ! $employee->isLeft())
            <section class="card !mt-0"><h2 class="mb-2 font-semibold">{{ $p($now ? 'stop' : 'join') }}</h2>
                @if ($now)<p class="help mb-2">{{ $h('stop') }}</p><form method="POST" action="{{ route('panel.staff_funds.pf.stop', $employee) }}" class="space-y-3" novalidate>@csrf<x-form.date name="until_on" :label="$f('until_on')" :value="$today" :max="$today" required /><button type="submit" class="btn-danger">{{ $p('stop') }}</button></form>
                @else<form method="POST" action="{{ route('panel.staff_funds.pf.join', $employee) }}" class="space-y-3" novalidate>@csrf<x-form.date name="from_on" :label="$f('from_on')" :value="$today" :max="$today" required /><button type="submit" class="btn-primary">{{ $p('join') }}</button></form>@endif</section>
        @endif
        @if (Access::allows('hr.fund.pay'))
            <details class="card !mt-0" @if ($errors->has('place')) open @endif><summary class="cursor-pointer font-semibold">{{ $p('opening') }}</summary><p class="help my-2">{{ $h('opening') }}</p>
                <form method="POST" action="{{ route('panel.staff_funds.pf.opening', $employee) }}" class="space-y-3" novalidate>@csrf<input type="hidden" name="key" value="{{ $keys[0] }}"><div class="grid gap-3 sm:grid-cols-2"><x-form.number name="own" id="open_own" :label="$f('own')" /><x-form.number name="business" id="open_business" :label="$f('business')" /></div><x-form.select name="place" :label="$f('place')" :options="$h('place')" value="books" required /><x-form.date name="day" id="open_day" :label="$f('day')" :value="$today" :max="$today" required /><button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form></details>
            @if (array_sum($fund) > 0)
                <details class="card !mt-0" @if ($errors->has('own') || $errors->has('business')) open @endif><summary class="cursor-pointer font-semibold">{{ $p('paid') }}</summary><p class="help my-2">{{ $h('paid') }}</p>
                    <form method="POST" action="{{ route('panel.staff_funds.pf.paid', $employee) }}" class="space-y-3" novalidate>@csrf<input type="hidden" name="key" value="{{ $keys[1] }}"><div class="grid gap-3 sm:grid-cols-2"><x-form.number name="own" id="paid_own" :label="$f('own')" :value="Money::toTaka($fund['own'])" /><x-form.number name="business" id="paid_business" :label="$f('business')" :value="Money::toTaka(intdiv($fund['business'] * $percent, 100))" /></div><x-form.date name="day" id="paid_day" :label="$f('day')" :value="$today" :max="$today" required /><x-form.text name="note" :label="$f('note')" maxlength="200" /><button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form></details>
            @endif
        @endif
    </div>
</x-layouts.panel>
