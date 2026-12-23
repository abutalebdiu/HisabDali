{{--
    M40.04 One night of one vehicle with everything about it: another sum,
    part of it paid, units, hours, standing there only; also for a vehicle
    that came once, and to change what is written. Needs $night, $vehicle,
    $log (null for a new one), $vehicles, $prices, $last, $accounts, $first,
    $today, $formKey. Added by hand (batch 26).
--}}
@php
    use App\Modules\ChargingGarage\Models\ChargingLog; use App\Modules\ChargingGarage\Models\ChargingRate; use App\Modules\ChargingGarage\Models\ChargingVehicle; use App\Modules\ChargingGarage\Support\Words; use App\Modules\Ledger\Support\Money; use App\Modules\Vouchers\Support\VoucherSettings; use App\Support\Display; use Illuminate\Support\Carbon;
    $way = $log?->bill_by ?? $vehicle?->way(); $money = ! in_array($way, [ChargingLog::MONTH, ChargingLog::OWN], true);
    $title = $log ? __('charging.change') : ($vehicle ? $vehicle->name : __('charging.other_vehicle'));
    $paid = $log === null ? 'now' : ($log->duePaisa() === 0 ? 'now' : ($log->paidPaisa() === 0 ? 'credit' : 'part'));
    $state = old('state', $log?->state ?? ChargingLog::CHARGED); $paidBy = old('paid_by', $paid);
    $hasReadings = $way === ChargingRate::UNIT || $log?->units !== null;
@endphp
<x-layouts.panel :title="$title">
    <a href="{{ $log ? route('panel.charging.logs.show', $log) : route('panel.charging.index', ['night' => $night]) }}" class="btn-link !px-0">← {{ $log ? $log->label() : __('charging.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <p class="mb-4 text-sm text-gray-600">@if ($log){{ $log->label() }} · {{ Display::date($log->night_on) }}@elseif ($vehicle){{ $vehicle->optionLabel() }}@endif</p>
    <form method="POST" action="{{ $log ? route('panel.charging.logs.update', $log) : route('panel.charging.logs.store') }}" class="max-w-2xl space-y-4" novalidate>
        @csrf @if ($log)@method('PUT')@endif
        <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        @foreach (['form', 'form_key', 'night'] as $f)@error($f)<p class="card error !mt-0" role="alert">{{ $message }}</p>@enderror @endforeach
        @unless ($log)
            <section class="card space-y-4" aria-label="{{ __('charging.fields.vehicle_id') }}">
                <x-form.date name="night" :label="__('charging.fields.night')" :value="$night" :min="$first" :max="$today" required />
                @if ($vehicle)<input type="hidden" name="vehicle_id" value="{{ $vehicle->id }}">
                @else
                    @if ($vehicles !== [])<x-form.select name="vehicle_id" :label="__('charging.fields.vehicle_id')" :options="$vehicles" :help="__('charging.help.vehicle')" />@endif
                    <div class="grid gap-3 sm:grid-cols-2"><x-form.text name="name" :label="__('charging.fields.once_name')" maxlength="80" :help="__('charging.help.once')" /><x-form.select name="kind" :label="__('charging_vehicles.fields.kind')" :options="collect(ChargingVehicle::KINDS)->mapWithKeys(fn ($k) => [$k => __('charging_vehicles.options.kind.'.$k)])" /></div>
                @endif
                @if ($errors->has('state') || old('again'))<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="again" value="1" class="h-5 w-5" @checked(old('again'))> {{ __('charging.fields.again') }}</label>@endif
            </section>
        @endunless
        <section class="card space-y-4" aria-label="{{ __('charging.fields.state') }}">
            <fieldset><legend class="label">{{ __('charging.fields.state') }}</legend>
                <div class="flex flex-wrap gap-2 text-sm">@foreach (ChargingLog::STATES as $s)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="state" value="{{ $s }}" class="h-5 w-5" @checked($state === $s)> {{ __('charging.states.'.$s) }}</label>@endforeach</div>
                @error('state')<p class="error" role="alert">{{ $message }}</p>@enderror
            </fieldset>
            <div class="grid grid-cols-2 gap-3">
                <x-form.number name="before" :label="__('charging.fields.before')" :decimals="3" :value="$log ? $log->meter_before : ($way === ChargingRate::UNIT ? $last : null)" /><x-form.number name="after" :label="__('charging.fields.after')" :decimals="3" :value="$log?->meter_after" />
            </div>
            <x-form.number name="units" :label="__('charging.fields.units')" :decimals="3" :value="$log && $log->meter_after === null ? $log->units : null" :help="__($hasReadings ? 'charging.help.units' : 'charging.help.units_other')" />
        </section>
        @if ($money)
            <section class="card space-y-4" aria-label="{{ __('charging.fields.amount') }}">
                @if ($prices !== [])<p class="rounded-lg bg-gray-50 px-3 py-2 text-sm">{{ __('charging.prices_now') }}: {{ collect($prices)->except(ChargingRate::MONTH)->map(fn ($p, $w) => __('charging.per.'.$w, ['amount' => Money::show($p)]))->implode(' · ') ?: '—' }}</p>@endif
                <x-form.number name="amount" :label="__('charging.fields.amount')" :value="$log && $log->amount_paisa !== $log->listPaisa() ? Words::short($log->amount_paisa) : null" :help="__('charging.help.amount')" />
                <x-form.text name="reason" :label="__('charging.fields.reason')" :value="$log?->reason" maxlength="200" />
                <fieldset><legend class="label">{{ __('charging.fields.paid_by') }}</legend>
                    <div class="flex flex-wrap gap-2 text-sm">@foreach (['now', 'credit', 'part'] as $p)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="paid_by" value="{{ $p }}" class="h-5 w-5" @checked($paidBy === $p)> {{ __('charging.paid_choice.'.$p) }}</label>@endforeach</div>
                    @error('paid_by')<p class="error" role="alert">{{ $message }}</p>@enderror
                </fieldset>
                <div class="grid gap-3 sm:grid-cols-2"><x-form.number name="paid" :label="__('charging.fields.paid')" :value="$paid === 'part' ? Words::short($log->paidPaisa()) : null" /><x-form.select name="account_id" :label="__('charging.fields.account_id')" :options="$accounts" :value="array_key_first($accounts)" /></div>
            </section>
        @else<p class="card text-sm text-gray-700">{{ __('charging.no_money.'.$way) }}</p>@endif
        <details class="card" @if ($errors->hasAny(['time_in', 'time_out', 'note']) || $log?->time_in || $log?->time_out || $log?->note) open @endif><summary class="cursor-pointer font-semibold">{{ __('charging.more') }}</summary>
            <div class="mt-3 grid grid-cols-2 gap-3">@foreach (['time_in', 'time_out'] as $t)<x-form.text type="time" :name="$t" :label="__('charging.fields.'.$t)" :value="$log?->{$t}" />@endforeach</div>
            <div class="mt-3"><x-form.text name="note" :label="__('charging.fields.note')" :value="$log?->note" maxlength="200" /></div>
        </details>
        @if ($log)<section class="card"><x-form.textarea name="why" :label="__('charging.fields.why')" required minlength="{{ VoucherSettings::range('reason')[0] }}" maxlength="200" :help="__('charging.help.change')" /></section>@endif
        <button type="submit" class="btn-primary w-full py-3 text-base sm:w-auto sm:px-8">{{ __('charging.save') }}</button>
    </form>
</x-layouts.panel>
