{{-- M85.01 One lease: terms, what is due and written, paying, renewing, giving back. Added by hand (batch 47). Needs $lease, $state, $dues, $years, $vouchers, $open, $next, $mayManage, $payments, $payment, $owed, $payUrl, $today, $formKey. --}}
@php
    use App\Modules\FishPonds\Controllers\FishLeaseController; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable;
    $w = fn (string $k, array $v = []) => __('fish_leases.'.$k, $v); $d = fn (string $day) => Display::date(CarbonImmutable::parse($day)); $first = $open->first(); $runs = $lease->isRunning();
@endphp
<x-layouts.panel :title="$w('title')">
    <a href="{{ route('panel.fish_leases.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $lease->pondNames() }}</h1>
    <p class="mb-1 text-sm text-gray-600">{{ $w('show.owner') }}: {{ $lease->party->name }} · {{ $lease->to_on ? $w('from_to', ['from' => Display::date($lease->from_on), 'to' => Display::date($lease->to_on)]) : $w('from_open', ['from' => Display::date($lease->from_on)]) }} · <span @class(['text-amber-800' => in_array($state, ['ending', 'ended'], true)])>{{ $w('states.'.$state) }}@if ($lease->ended_on), {{ $w('show.ended_on', ['day' => Display::date($lease->ended_on)]) }}@endif</span></p>
    <p class="mb-4 text-lg font-semibold">{{ Money::show($lease->amount_paisa) }} <span class="text-sm font-normal text-gray-600">· {{ FishLeaseController::every($lease) }} · {{ __('plots.lease.timings.'.$lease->timing) }}</span></p>
    @if ($lease->renewedFrom || $next)<p class="mb-3 text-sm">@if ($lease->renewedFrom)<a href="{{ route('panel.fish_leases.show', $lease->renewedFrom) }}" class="underline">{{ $w('show.before') }}</a>@endif @if ($next)<a href="{{ route('panel.fish_leases.show', $next) }}" class="underline">{{ $w('show.after') }}</a>@endif</p>@endif

    @error('reason')<p class="error mb-3" role="alert">{{ $message }}</p>@enderror
    <div class="max-w-3xl space-y-4">
        <section class="card"><h2 class="mb-2 font-semibold">{{ $w('show.dues') }}</h2>
            @if ($open->isEmpty())<p class="mb-2 text-sm text-emerald-800">{{ $w('show.all_paid') }}</p>@endif
            <div class="overflow-x-auto"><table class="w-full text-sm"><thead><tr class="text-left text-gray-600"><th class="py-1 pr-3">{{ $w('show.due_on') }}</th><th class="py-1 pr-3 text-right">{{ $w('show.due') }}</th><th class="py-1 pr-3 text-right">{{ $w('show.written') }}</th><th class="py-1 text-right">{{ $w('show.left') }}</th></tr></thead>
                <tbody>@foreach (array_reverse($dues) as $row)<tr class="border-t border-gray-100"><td class="py-1.5 pr-3">{{ $d($row['on']) }}@if ($row['late']) <span class="text-xs text-red-700">{{ $w('show.late') }}</span>@endif</td><td class="py-1.5 pr-3 text-right">{{ Money::show($row['due']) }}</td><td class="py-1.5 pr-3 text-right">{{ Money::show($row['written']) }}</td><td @class(['py-1.5 text-right', 'font-semibold' => $row['left'] > 0])>{{ Money::show($row['left']) }}</td></tr>@endforeach</tbody></table></div>
        </section>

        @if ($mayManage && $lease->state !== 'cancelled')
            <form method="POST" action="{{ route('panel.fish_leases.pay', $lease) }}" class="card space-y-3" novalidate>@csrf
                <h2 class="font-semibold">{{ $w('pay.title') }}</h2>
                <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label for="due" class="label">{{ $w('fields.due') }}</label><select id="due" name="due" class="input">@foreach ($open as $row)<option value="{{ $row['on'] }}" @selected(old('due', $first['on'] ?? null) === $row['on'])>{{ $d($row['on']) }} ({{ $w('show.left') }} {{ Money::show($row['left']) }})</option>@endforeach<option value="" @selected(old('due', $first['on'] ?? '') === '')>{{ $w('pay.outside') }}</option></select>@error('due')<p class="error">{{ $message }}</p>@enderror</div>
                    <x-form.number name="amount" :label="$w('pay.amount')" :value="$first ? $first['left'] / 100 : null" :help="$w('pay.part')" class="text-lg" required />
                </div>
                <div class="flex flex-wrap gap-2 text-sm">@foreach (['now', 'due'] as $pay)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="pay" value="{{ $pay }}" class="h-5 w-5" @checked(old('pay', 'now') === $pay)> {{ $w('pay.pays.'.$pay) }}</label>@endforeach</div>@error('pay')<p class="error">{{ $message }}</p>@enderror
                <div class="grid gap-3 sm:grid-cols-2"><x-form.select name="payment_account_id" :label="$w('fields.payment_account_id')" :options="$payments" :value="$payment" /><x-form.date name="day" :label="$w('fields.day')" :value="$today" :max="$today" required /></div>
                <x-form.text name="note" :label="$w('fields.note')" maxlength="200" />
                <button type="submit" class="btn-primary">{{ $w('pay.button') }}</button>
            </form>
        @endif
        @if ($owed > 0)<p class="rounded-lg bg-gray-50 px-3 py-2 text-sm">{{ $w('show.owed', ['sum' => Money::show($owed)]) }} @if ($payUrl)<a href="{{ $payUrl }}" class="underline">{{ $w('show.pay_owed') }}</a>@endif</p>@endif

        <section class="card"><h2 class="mb-1 font-semibold">{{ $w('show.papers') }}</h2>
            @if ($vouchers->isEmpty())<p class="text-sm text-gray-600">{{ $w('show.no_papers') }}</p>@else
                <ul class="divide-y divide-gray-100 text-sm">@foreach ($vouchers as $v)<li class="py-2">
                    <div class="flex items-start justify-between gap-3"><span>{{ Display::date($v->voucher_date) }} · {{ ($due = (string) $v->metaValue('fish_lease.due')) !== '' ? $w('show.for', ['day' => $d($due)]) : $w('show.outside') }}<span class="block text-xs text-gray-600">{{ $w($v->paid_paisa >= $v->total_paisa ? 'show.paid_now' : 'show.paid_due') }} · {{ $v->number }}</span></span><strong>{{ Money::show($v->total_paisa) }}</strong></div>
                    @if ($mayManage)<details class="mt-1"><summary class="cursor-pointer text-xs text-gray-600">{{ $w('do.back') }}</summary><form method="POST" action="{{ route('panel.fish_leases.take_back', [$lease, $v]) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf<div class="grow"><label class="label" for="r-{{ $v->getKey() }}">{{ $w('fields.reason') }}</label><input id="r-{{ $v->getKey() }}" type="text" name="reason" maxlength="200" class="input" required></div><button type="submit" class="btn-secondary">{{ $w('do.back') }}</button></form></details>@endif
                </li>@endforeach</ul>@endif
        </section>

        @if (count($years) > 1)<section class="card"><h2 class="mb-1 font-semibold">{{ $w('show.years') }}</h2><table class="w-full text-sm"><thead><tr class="text-left text-gray-600"><th class="py-1">{{ $w('show.year') }}</th><th class="py-1 text-right">{{ $w('show.due') }}</th><th class="py-1 text-right">{{ $w('show.written') }}</th><th class="py-1 text-right">{{ $w('show.left') }}</th></tr></thead><tbody>@foreach ($years as $year => $sum)<tr class="border-t border-gray-100"><td class="py-1.5">{{ Display::digits((string) $year) }}</td><td class="py-1.5 text-right">{{ Money::show($sum['due']) }}</td><td class="py-1.5 text-right">{{ Money::show($sum['written']) }}</td><td class="py-1.5 text-right">{{ Money::show($sum['left']) }}</td></tr>@endforeach</tbody></table></section>@endif
        @if ($lease->ponds->count() > 1)<section class="card"><h2 class="mb-1 font-semibold">{{ $w('show.shares') }}</h2><ul class="divide-y divide-gray-100 text-sm">@foreach ($lease->ponds as $p)<li class="flex justify-between gap-3 py-1.5"><a href="{{ route('panel.fish_ponds.show', $p->livestock_unit_id) }}" class="text-emerald-800 hover:underline">{{ $p->unit->asset->name }}</a><span>{{ Money::show($p->amount_paisa) }}</span></li>@endforeach</ul></section>@endif
        @if ($lease->note)<section class="card whitespace-pre-line text-sm">{{ $lease->note }}</section>@endif

        @if ($mayManage && $runs)
            <div class="flex flex-wrap gap-2"><a href="{{ route('panel.fish_leases.renewal', $lease) }}" class="btn-secondary">{{ $w('do.renew') }}</a><a href="{{ route('panel.fish_leases.edit', $lease) }}" class="btn-secondary">{{ $w('do.edit') }}</a></div>
            <details class="card" @error('on') open @enderror><summary class="cursor-pointer font-semibold">{{ $w('do.return') }}</summary><p class="help mt-2">{{ $w('do.return_help') }}</p>
                <form method="POST" action="{{ route('panel.fish_leases.return', $lease) }}" class="mt-2 space-y-3" novalidate>@csrf <x-form.date name="on" :label="$w('fields.on')" :value="$today" :max="$today" required /><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="close" value="1" class="h-5 w-5" @checked(old('on') === null || old('close'))> {{ $w('fields.close') }}</label><button type="submit" class="btn-secondary">{{ $w('do.return') }}</button></form></details>
            @if ($vouchers->isEmpty())<details class="card"><summary class="cursor-pointer font-semibold">{{ $w('do.cancel') }}</summary><p class="help mt-2">{{ $w('do.cancel_help') }}</p>
                <form method="POST" action="{{ route('panel.fish_leases.cancel', $lease) }}" class="mt-2 space-y-3" novalidate>@csrf <x-form.text name="reason" :label="$w('fields.reason')" maxlength="200" required /><button type="submit" class="btn-secondary">{{ $w('do.cancel') }}</button></form></details>@endif
        @endif
    </div>
</x-layouts.panel>
