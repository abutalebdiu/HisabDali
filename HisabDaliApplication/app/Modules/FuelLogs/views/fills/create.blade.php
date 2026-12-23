{{--
    M40.02 Writing a fill on a phone: litres, taka and the meter are on top;
    everything else has a usual answer and stands under "more". Works without
    javascript. Needs $vehicle, $many, $meter, $last, $kind, $rates, $day,
    $now, $trip, $trips, $lines, $line, $litres, $items, $stores, $payments,
    $payment, $parties, $drivers, $mayPaper, $paid, $formKey. Added by hand
    (batch 25).
--}}
@php
    use App\Modules\FuelLogs\Models\FuelFill; use App\Modules\FuelLogs\Support\FuelSettings; use App\Modules\Ledger\Support\Money; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display; use Illuminate\Support\Carbon;
    $label = Vehicles::label($vehicle); $today = $now->toDateString();
    $pay = old('paid_by', $line ? FuelFill::WRITTEN : FuelFill::NOW);
    $full = (string) old('full', '1');
    $more = $errors->hasAny(['filled_on', 'filled_time', 'driver_id', 'operation_id', 'note', 'paper', 'missed_before']);
    $lineName = fn ($l) => Display::date(Carbon::parse($l->day)).' · '.($l->said !== '' ? $l->said : $l->heading).' · '.Money::show($l->left).($l->left !== $l->amount ? ' '.__('fuel_logs.line_of', ['amount' => Money::show($l->amount)]) : '').' · '.$l->number;
@endphp
<x-layouts.panel :title="__('fuel_logs.new')">
    <a href="{{ $trip ? route('panel.trips.show', $trip) : route('panel.fuel_logs.vehicle', $vehicle) }}" class="btn-link !px-0">← {{ $trip ? $trip->route_from.' → '.$trip->route_to : $label }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('fuel_logs.new') }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ $label }}@if ($many) · <a href="{{ route('panel.fuel_logs.create') }}" class="underline">{{ __('fuel_logs.change_vehicle') }}</a>@endif</p>
    <form method="POST" action="{{ route('panel.fuel_logs.store') }}" enctype="multipart/form-data" class="max-w-2xl space-y-4" novalidate>
        @csrf
        <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}"><input type="hidden" name="asset_id" value="{{ $vehicle->getKey() }}">
        @foreach (['form_key', 'asset_id'] as $hidden)@error($hidden)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        @error('confirm')
            <div class="card border-amber-300 bg-amber-50 text-sm" role="alert"><p class="font-medium text-amber-900">{{ $message }}</p>
                <label class="mt-2 flex items-center gap-2"><input type="checkbox" name="confirm" value="1" class="h-5 w-5"> {{ __('fuel_logs.confirm') }}</label></div>
        @enderror

        <section class="card space-y-4" aria-label="{{ __('fuel_logs.parts.fuel') }}">
            <fieldset><legend class="label">{{ __('fuel_logs.fields.kind') }}</legend>
                <div class="flex flex-wrap gap-2 text-sm">@foreach (array_keys(FuelSettings::KINDS) as $k)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="kind" value="{{ $k }}" class="h-5 w-5" @checked(old('kind', $kind) === $k)> {{ __('fuel_logs.kinds.'.$k) }}</label>@endforeach</div>
                @error('kind')<p class="error">{{ $message }}</p>@enderror
            </fieldset>
            <div class="grid grid-cols-2 gap-3">
                <x-form.number name="qty" :label="__('fuel_logs.fields.qty')" :decimals="3" :value="$litres" />
                <x-form.number name="amount" :label="__('fuel_logs.fields.amount')" />
            </div>
            <p class="help !mt-1">{{ __('fuel_logs.help.sum') }}@if ($rates !== []) {{ __('fuel_logs.help.last_rate', ['rates' => implode(', ', array_map(fn (string $k, int $r) => __('fuel_logs.kinds.'.$k).' '.Money::show($r), array_keys($rates), $rates))]) }}@endif</p>
            <x-form.number name="rate" :label="__('fuel_logs.fields.rate')" />
            <div>
                <x-form.number name="value" :label="__('fuel_logs.fields.value')" :decimals="1" :help="$meter ? __('fuel_logs.help.value', ['value' => Display::quantity($meter['value']), 'day' => Display::date(Carbon::parse($meter['on']))]) : __('fuel_logs.help.value_none')" />
                <label class="mt-2 flex items-center gap-2 text-sm"><input type="checkbox" name="meter_broken" value="1" class="h-5 w-5" @checked(old('meter_broken'))> {{ __('fuel_logs.fields.meter_broken') }}</label>
            </div>
            <fieldset><legend class="label">{{ __('fuel_logs.fields.full') }}</legend>
                <div class="flex flex-wrap gap-2 text-sm">@foreach (['1' => 'full', '0' => 'part'] as $v => $w)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="full" value="{{ $v }}" class="h-5 w-5" @checked($full === (string) $v)> {{ __('fuel_logs.'.$w) }}</label>@endforeach</div>
                <p class="help">{{ __('fuel_logs.help.full') }}</p>@error('full')<p class="error">{{ $message }}</p>@enderror
            </fieldset>
        </section>

        <section class="card space-y-3" aria-label="{{ __('fuel_logs.fields.paid_by') }}">
            <fieldset><legend class="label">{{ __('fuel_logs.fields.paid_by') }}</legend>
                <div class="space-y-2 text-sm">
                    @foreach ($paid as $p)
                        @continue($p === FuelFill::WRITTEN && $lines->isEmpty())
                        <label class="flex items-start gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="paid_by" value="{{ $p }}" class="mt-0.5 h-5 w-5 shrink-0" @checked($pay === $p)><span>{{ __('fuel_logs.paid.'.$p) }}<span class="block text-xs text-gray-500">{{ __('fuel_logs.paid_help.'.$p) }}</span></span></label>
                    @endforeach
                </div>
                @error('paid_by')<p class="error">{{ $message }}</p>@enderror
            </fieldset>
            <x-form.select name="payment_account_id" :label="__('fuel_logs.fields.payment_account_id')" :options="$payments" :value="$payment" />
            <div class="grid gap-3 sm:grid-cols-2">
                <x-form.text name="pump_name" :label="__('fuel_logs.fields.pump_name')" maxlength="100" :value="$last?->party_id === null ? $last?->pump_name : null" />
                <x-form.select name="party_id" :label="__('fuel_logs.fields.party_id')" :options="$parties" :value="$last?->party_id" :help="__('fuel_logs.help.party')" />
            </div>
            @if ($lines->isNotEmpty())
                <x-form.select name="voucher_line_id" :label="__('fuel_logs.fields.voucher_line_id')" :options="$lines->mapWithKeys(fn ($l) => [$l->id => $lineName($l)])" :value="$line?->id" :help="__('fuel_logs.help.line')" />
            @endif
            @if (in_array(FuelFill::STOCK, $paid, true))
                @if ($items === [])<p class="help">{{ __('fuel_logs.help.no_items') }}</p>
                @else<div class="grid gap-3 sm:grid-cols-2"><x-form.select name="item_id" :label="__('fuel_logs.fields.item_id')" :options="$items" /><x-form.select name="stock_location_id" :label="__('fuel_logs.fields.stock_location_id')" :options="$stores" :value="count($stores) === 1 ? array_key_first($stores) : null" /></div>@endif
            @endif
        </section>

        <details class="card" @if ($more || $trip) open @endif><summary class="cursor-pointer font-semibold">{{ __('fuel_logs.parts.more') }}</summary>
            <div class="mt-3 grid gap-4 sm:grid-cols-2">
                <x-form.date name="filled_on" :label="__('fuel_logs.fields.filled_on')" :value="$day" :max="$today" required />
                <x-form.text type="time" name="filled_time" :label="__('fuel_logs.fields.filled_time')" :value="$day === $today ? $now->format('H:i') : null" />
                <x-form.select name="driver_id" :label="__('fuel_logs.fields.driver_id')" :options="['auto' => __('fuel_logs.driver_auto'), 'none' => __('fuel_logs.no_driver')] + $drivers" value="auto" />
                @if ($trips !== [])<x-form.select name="operation_id" :label="__('fuel_logs.fields.operation_id')" :options="['auto' => __('fuel_logs.trip_auto'), 'none' => __('fuel_logs.no_trip')] + $trips" :value="$trip?->getKey() ?? 'auto'" />@endif
                <label class="flex items-start gap-2 text-sm sm:col-span-2"><input type="checkbox" name="missed_before" value="1" class="mt-0.5 h-5 w-5 shrink-0" @checked(old('missed_before'))><span>{{ __('fuel_logs.fields.missed_before') }}<span class="block text-xs text-gray-500">{{ __('fuel_logs.help.missed') }}</span></span></label>
                @if ($mayPaper)<div class="sm:col-span-2"><label for="paper" class="label">{{ __('fuel_logs.fields.paper') }}</label><input type="file" id="paper" name="paper" accept="image/jpeg,image/png,image/webp,application/pdf" class="input"><p class="help">{{ __('fuel_logs.help.paper') }}</p>@error('paper')<p class="error">{{ $message }}</p>@enderror</div>@endif
                <div class="sm:col-span-2"><x-form.textarea name="note" :label="__('fuel_logs.fields.note')" maxlength="500" /></div>
            </div>
        </details>
        <button type="submit" class="btn-primary w-full justify-center !py-3 text-base sm:w-auto">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
