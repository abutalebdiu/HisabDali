{{-- M68.05 Everything is back: what days late and broken things cost (typed), then the whole sum, what is taken from the deposit and what goes back, then the bill. Needs $hire, $money, $seen, $lines, $late, $today, $accounts, $cash, $key. Added by hand (batch 41). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display; $row = 'flex justify-between gap-3'; $plain = fn (?int $p) => $p === null ? null : rtrim(rtrim(Money::toTaka($p), '0'), '.');
    $gone = $hire->lines->filter(fn ($l) => $l->gone() > 0); $waits = $gone->contains(fn ($l) => $l->damage_paisa === null); $ask = $gone->isNotEmpty() || $late > 0 || $hire->late_paisa > 0; $taken = min($money['deposit'], $money['due']);
@endphp
<x-layouts.panel :title="__('gear_hires.bill.title')">
    <a href="{{ route('panel.gear_hires.show', $hire) }}" class="btn-link !px-0">← {{ $hire->customer() }}, {{ Display::digits($hire->code()) }}</a>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('gear_hires.bill.title') }}</h1>
    <div class="max-w-2xl space-y-4">
    @if ($ask)
        <form method="POST" action="{{ route('panel.gear_hires.charge', $hire) }}" class="card space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
            <h2 class="font-semibold">{{ __('gear_hires.bill.charges') }}</h2>
            @if ($late > 0)<p class="text-sm">{{ __('gear_hires.bill.late', ['n' => Display::number($late)]) }}</p>@endif
            @if ($late > 0 || $hire->late_paisa > 0)<x-form.number name="late" :label="__('gear_hires.fields.late')" :value="$plain($hire->late_paisa ?: null)" :help="__('gear_hires.bill.late_help')" />@endif
            @foreach ($gone as $line)<x-form.number :name="'damages['.$line->id.']'" :label="__('gear_hires.bill.damage', ['name' => $line->name, 'broken' => Display::number($line->broken), 'missing' => Display::number($line->missing)])" :value="$plain($line->damage_paisa ?? $line->worth())" :help="$line->worth_paisa === null ? __('gear_hires.bill.no_worth') : __('gear_hires.bill.worth', ['sum' => Money::show($line->worth_paisa), 'n' => Display::number($line->gone())])" />@endforeach
            <button type="submit" @class(['btn-primary' => $waits, 'btn-secondary' => ! $waits])>{{ __('gear_hires.bill.charge_save') }}</button></form>
    @endif
    @unless ($waits)
        <section class="card"><ul class="divide-y divide-gray-100">@foreach ($lines as $line)<li class="{{ $row }} py-2"><span>{{ $line['name'] }}@if ($line['qty'] > 1) · {{ Display::number($line['qty']) }} × {{ Money::show($line['rate']) }}@endif</span><span class="shrink-0">{{ Money::show($line['paisa']) }}</span></li>@endforeach
            @if ($hire->discount_paisa > 0)<li class="{{ $row }} py-2"><span>{{ __('gear_hires.show.discount') }}</span><span>- {{ Money::show($hire->discount_paisa) }}</span></li>@endif</ul>
            <dl class="space-y-1 border-t border-gray-200 pt-2"><div class="{{ $row }} font-semibold"><dt>{{ __('gear_hires.show.total') }}</dt><dd>{{ Money::show($money['total']) }}</dd></div>@if ($money['vat'] > 0)<div class="{{ $row }} text-sm text-gray-600"><dt>{{ __('gear_hires.show.vat') }}</dt><dd>{{ Money::show($money['vat']) }}</dd></div>@endif
                <div class="{{ $row }}"><dt>{{ __('gear_hires.show.paid') }}</dt><dd>{{ Money::show($money['paid']) }}</dd></div>
                <div class="{{ $row }} text-lg font-semibold"><dt>{{ __($money['over'] > 0 ? 'gear_hires.show.over' : 'gear_hires.show.due') }}</dt><dd>{{ Money::show($money['over'] > 0 ? $money['over'] : $money['due']) }}</dd></div>
                @if ($money['deposit'] > 0)<div class="{{ $row }} border-t border-gray-100 pt-2"><dt>{{ __('gear_hires.show.deposit') }}</dt><dd>{{ Money::show($money['deposit']) }}</dd></div>
                    <div class="{{ $row }}"><dt>{{ __('gear_hires.bill.taken') }}</dt><dd>{{ Money::show($taken) }}</dd></div><div class="{{ $row }} text-lg font-semibold"><dt>{{ __('gear_hires.bill.cash') }}</dt><dd>{{ Money::show($money['deposit'] - $taken) }}</dd></div>
                    @if ($money['due'] > $taken)<div class="{{ $row }} font-semibold"><dt>{{ __('gear_hires.bill.still') }}</dt><dd>{{ Money::show($money['due'] - $taken) }}</dd></div>@endif @endif</dl></section>
        <form method="POST" action="{{ route('panel.gear_hires.bill.save', $hire) }}" class="card space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}"><input type="hidden" name="seen" value="{{ $seen }}">
            @if ($money['total'] <= 0)<p>{{ __('gear_hires.bill.free') }}</p>@endif
            <div class="grid grid-cols-2 gap-3"><x-form.date name="billed_on" :label="__('gear_hires.fields.billed_on')" :value="$today" />@if ($money['due'] > 0)<x-form.number name="paid" :label="__('gear_hires.fields.paid')" />@endif</div>
            @if ($money['due'] > 0 && $money['deposit'] > 0)<p class="help">{{ __('gear_hires.bill.paid_help') }}</p>@endif
            @if ($money['due'] + $money['deposit'] > 0)<x-form.select name="account_id" :label="__('gear_hires.fields.account_id')" :options="$accounts" :value="$cash" />@endif
            @error('override_reason')<x-form.text name="override_reason" :label="__('gear_hires.fields.override_reason')" maxlength="200" />@enderror
            <button type="submit" class="btn-primary w-full !py-3 sm:w-auto">{{ __('gear_hires.bill.save') }}</button></form>
    @endunless
    </div>
</x-layouts.panel>
