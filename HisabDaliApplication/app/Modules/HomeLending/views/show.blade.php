{{-- M52.04 One loan at home: what is left, got or gave back, a new day, letting off, every entry. Needs what HomeLendingController::show() gives. Added by hand (batch 32). --}}
@php
    use App\Models\Voucher; use App\Modules\HomeLending\Support\Lending; use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable;
    $w = fn (string $k, array $v = []) => __('home_lending.'.$k, $v); $f = fn (string $k) => $w('fields.'.$k); $d = fn (string $day) => Display::date(CarbonImmutable::parse($day)); $open = ! $loan->isSettled(); $late = $next !== null && $next < $today; $name = (string) $loan->party?->name;
@endphp
<x-layouts.panel :title="$name">
    <p class="mb-2 text-sm"><a href="{{ route('panel.home_lending.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $name }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ $w('sides.'.$side) }} · {{ $w('given_on.'.$side, ['date' => Display::date($loan->started_on)]) }}@if ($loan->is_opening) ({{ $w('from_before') }})@endif</p>
    @foreach (['form', 'form_key', 'reason'] as $box)@error($box)<p class="error mb-3" role="alert">{{ $message }}</p>@enderror @endforeach
    <section class="card mb-4">
        @if (! $open)<p class="text-lg font-semibold text-emerald-800">{{ $w($mistake ? 'mistake' : 'settled') }}</p>
        @else<p class="text-sm text-gray-600">{{ $w('left') }}</p><p class="text-2xl font-semibold tabular-nums">{{ Money::show($left) }}</p>
            <p @class(['text-sm', 'font-medium text-amber-900' => $late, 'text-gray-600' => ! $late])>{{ $next === null ? $w('no_due') : $w($late ? 'late' : 'due', ['date' => $d($next)]) }}</p>@endif
        @if ($interest > 0)<p class="mt-1 text-sm">{{ $w('interest') }}: <span class="tabular-nums">{{ Money::show($interest) }}</span></p>@endif
        @if ($loan->notes)<p class="mt-2 whitespace-pre-line text-sm text-gray-700">{{ $loan->notes }}</p>@endif
        @if ($days !== [] && $open)<h2 class="mt-3 text-sm font-semibold">{{ $w('days_title') }}</h2><ul class="mt-1 grid gap-x-6 text-sm sm:grid-cols-2">@foreach ($days as $row)<li class="flex justify-between gap-3 border-b border-gray-100 py-1"><span>{{ $d($row['due_on']) }} · {{ $w('part_states.'.$row['state']) }}</span><span class="tabular-nums">{{ Money::show($row['amount']) }}</span></li>@endforeach</ul>@endif
    </section>
    @if ($may && $open)
        <section class="card mb-4 max-w-2xl"><h2 class="mb-2 font-semibold">{{ $w('steps.'.$side) }}</h2>
            <form method="POST" action="{{ route('panel.home_lending.back', $loan) }}" class="space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
                <div class="grid gap-3 sm:grid-cols-3"><x-form.number name="amount" :label="$f('amount')" :value="Money::toTaka($left)" :help="$w('amount_help')" /><x-form.select name="account_id" :label="$w('into.'.$side)" :options="$accounts" :value="$account" required /><x-form.date name="day" :label="$f('day')" :value="$today" :max="$today" required /></div>
                <x-form.text name="words" :label="$f('words')" maxlength="300" /><button type="submit" class="btn-primary w-full sm:w-auto">{{ $w('steps.'.$side) }}</button></form></section>
        <div class="mb-4 max-w-2xl space-y-3">
            <details class="card" @if ($errors->hasAny(['return_on', 'why'])) open @endif><summary class="cursor-pointer font-medium">{{ $w('new_day') }}</summary>
                <form method="POST" action="{{ route('panel.home_lending.day', $loan) }}" class="mt-3 space-y-3" novalidate>@csrf<x-form.date name="return_on" :label="$f('return_on')" :min="$today" :help="$w('new_day_help')" /><x-form.text name="why" :label="$f('why')" maxlength="200" /><button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form></details>
            @if ($side === Lending::LENT)<details class="card" @if ($sum) open @endif><summary class="cursor-pointer font-medium">{{ $w('message') }}</summary>
                <textarea readonly rows="4" id="lending_text" class="input mt-3" aria-label="{{ $w('message') }}">{{ $w('message_text', ['name' => $name, 'sum' => $sum ? $w('message_sum', ['sum' => Money::show($left)]) : '']) }}</textarea>
                <p class="help">{{ $w('message_help') }}</p><p class="mt-2 flex flex-wrap items-center gap-3"><button type="button" id="lending_copy" class="btn-secondary" data-done="{{ $w('copied') }}" hidden>{{ $w('copy') }}</button><a href="{{ route('panel.home_lending.show', $sum ? [$loan] : [$loan, 'sum' => 1]) }}" class="btn-link !px-0">{{ $w($sum ? 'message_without' : 'message_with') }}</a></p></details>@endif
            <details class="card" @if ($errors->has('sure')) open @endif><summary class="cursor-pointer font-medium">{{ $w('let_off.'.$side) }}</summary>
                <form method="POST" action="{{ route('panel.home_lending.let_off', $loan) }}" class="mt-3 space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}"><p class="text-sm">{{ $w('let_off_help.'.$side) }}</p>
                    <div class="grid gap-3 sm:grid-cols-2"><x-form.number name="amount" id="let_amount" :label="$f('amount')" :value="Money::toTaka($left)" :help="$w('amount_help')" /><x-form.date name="day" id="let_day" :label="$f('day')" :value="$today" :max="$today" required /></div>
                    <x-form.text name="words" id="let_words" :label="$f('words')" maxlength="300" /><x-form.checkbox name="sure" :label="$w('let_off_sure')" /><button type="submit" class="btn-secondary">{{ $w('let_off_do') }}</button></form></details>
        </div>
    @endif
    <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ $w('history') }}</h2><ul class="mt-1 divide-y divide-gray-100 text-sm">
        @foreach ($entries as $e)
            @php $undone = $e->status !== Voucher::POSTED; $known = \Illuminate\Support\Facades\Lang::has('home_lending.entry.'.$e->voucher_type); $first = (string) $e->id === (string) $loan->first_voucher_id; @endphp
            <li class="py-2"><div @class(['flex justify-between gap-3', 'text-gray-500 line-through' => $undone])><span>{{ Display::date($e->voucher_date) }} · {{ $known ? $w('entry.'.$e->voucher_type) : \App\Modules\Vouchers\Support\Vouchers::label($e->voucher_type) }}</span><span class="tabular-nums">{{ Money::show((int) $e->total_paisa) }}</span></div>
                @if ($e->notes && ! $first)<p class="text-gray-600">{{ $e->notes }}</p>@endif
                @if ($undone)<p class="text-gray-600">{{ $w('entry.undone') }}: {{ $e->reversal_reason }}</p>@elseif ($may && $known) @include('home_savings::partials.undo', ['to' => route('panel.home_lending.undo', [$loan, $e])]) @endif</li>
        @endforeach</ul></section>
    @if ($full)<p class="text-sm"><a href="{{ route('panel.loans.show', $loan) }}" class="btn-link !px-0">{{ $w('full_page') }}</a></p>@endif
    @if ($may && $open && $side === Lending::LENT)<script>
        (() => { const b = document.getElementById('lending_copy'), t = document.getElementById('lending_text'); if (! b || ! navigator.clipboard) return; b.hidden = false; b.addEventListener('click', () => navigator.clipboard.writeText(t.value).then(() => { b.textContent = b.dataset.done; }).catch(() => t.select())); })();
    </script>@endif
</x-layouts.panel>
