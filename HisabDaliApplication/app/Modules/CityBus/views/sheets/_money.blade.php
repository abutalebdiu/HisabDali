{{--
    M40.03 The sums of the day: crew, tickets in one sum, costs, cash and closing. Inside a form with the hidden "form" = money.
    Needs $sheet, $last (the sheet before, or null), $crew, $drivers, $accounts, $fills, $elsewhere, $closes. Added by hand (batch 26).
--}}
@php
    use App\Modules\CityBus\Support\BusSettings; use App\Modules\CityBus\Support\SheetMath; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $new = ! $sheet->exists; $from = $new ? $last : $sheet; $mine = old('form') === 'money'; $sum = $new ? null : SheetMath::daySum($sheet); $w = fn (string $k) => __('city_bus.fields.'.$k);
    $taka = fn (?int $p) => $p === null ? '' : Money::toTaka($p); $detailed = ! $new && ($sheet->rounds->isNotEmpty() || $sheet->tickets->contains(fn ($t) => $t->kind !== 'sum'));
    $ticked = fn (string $k) => $mine && (bool) old($k); $driver = $new ? 'auto' : ((string) $sheet->driver_id ?: 'none');
@endphp
<section class="card mb-4" aria-labelledby="who-title">
    <h2 id="who-title" class="mb-2 font-semibold">{{ __('city_bus.parts.who') }}</h2>
    @if ($new && $last)<p class="help mb-2">{{ __('city_bus.help.last', ['day' => Display::date($last->day)]) }}</p>@endif
    <div class="grid gap-3 sm:grid-cols-3">
        @include('city_bus::partials.box', ['form' => 'money', 'type' => 'select', 'name' => 'conductor_id', 'label' => $w('conductor_id'), 'options' => $crew, 'empty' => __('city_bus.none'), 'value' => $from?->conductor_id, 'help' => null])
        @include('city_bus::partials.box', ['form' => 'money', 'type' => 'select', 'name' => 'driver_id', 'label' => $w('driver_id'), 'options' => ['auto' => __('city_bus.driver_auto'), 'none' => __('city_bus.driver_none')] + $drivers, 'empty' => false, 'value' => $driver, 'help' => null])
        @include('city_bus::partials.box', ['form' => 'money', 'type' => 'select', 'name' => 'helper_id', 'label' => $w('helper_id'), 'options' => $crew, 'empty' => __('city_bus.none'), 'value' => $from?->helper_id, 'help' => null])
    </div>
    <details class="mt-3" @if ($mine && (old('conductor_name') || old('helper_name') || $errors->hasAny(['conductor_name', 'conductor_mobile', 'helper_name', 'helper_mobile']))) open @endif>
        <summary class="cursor-pointer text-sm text-emerald-800">+ {{ $w('conductor_name') }}</summary>
        <div class="mt-2 grid gap-3 sm:grid-cols-2">
            @foreach (['conductor', 'helper'] as $who)
                @include('city_bus::partials.box', ['form' => 'money', 'name' => $who.'_name', 'label' => $w($who.'_id').': '.$w('name'), 'value' => null, 'max' => 100, 'type' => 'text', 'help' => null])
                @include('city_bus::partials.box', ['form' => 'money', 'name' => $who.'_mobile', 'label' => $w($who.'_id').': '.$w($who.'_mobile'), 'value' => null, 'max' => 20, 'type' => 'text', 'help' => null])
            @endforeach
        </div>
    </details>
</section>

<section class="card mb-4" aria-labelledby="sales-title">
    <h2 id="sales-title" class="mb-2 font-semibold">{{ __('city_bus.parts.sales') }}</h2>
    @if ($detailed)<p class="help mb-2">{{ __('city_bus.help.sum') }}</p>@endif
    <div class="grid gap-3 sm:grid-cols-3">
        @include('city_bus::partials.box', ['form' => 'money', 'type' => 'number', 'name' => 'sum', 'label' => $w('sum'), 'value' => $taka($sum?->amount_paisa), 'help' => null])
        @include('city_bus::partials.box', ['form' => 'money', 'type' => 'number', 'name' => 'count', 'label' => $w('count'), 'value' => $sum?->count, 'help' => null])
        @if ($new || $sheet->rounds->isEmpty())@include('city_bus::partials.box', ['form' => 'money', 'type' => 'number', 'name' => 'rounds', 'label' => $w('rounds'), 'value' => $sheet->rounds_typed, 'help' => null])@endif
    </div>
</section>

<section class="card mb-4" aria-labelledby="costs-title">
    <h2 id="costs-title" class="mb-1 font-semibold">{{ __('city_bus.parts.costs') }}</h2>
    <p class="help mb-2">{{ __('city_bus.help.percent') }}</p>
    @if ($mine && $errors->has('costs'))<p class="error" role="alert">{{ $errors->first('costs') }}</p>@endif
    <ul class="divide-y divide-gray-100 rounded-lg border border-gray-200">
        @foreach (array_keys(BusSettings::COSTS) as $kind)
            @php
                $cost = $from?->costs->firstWhere('kind', $kind); $wage = in_array($kind, BusSettings::WAGES, true);
                // Of the sheet before only the pay is taken over.
                $cost = $new && ! $wage ? null : $cost;
                $amount = $mine ? old('costs.'.$kind.'.amount') : ($cost && ! $cost->percent_bp ? $taka($cost->amount_paisa) : ''); $percent = $mine ? old('costs.'.$kind.'.percent') : ($cost?->percent_bp ? $taka($cost->percent_bp) : '');
                $wrong = $mine ? ($errors->first('costs.'.$kind.'.amount') ?: $errors->first('costs.'.$kind.'.percent') ?: $errors->first('costs.'.$kind.'.note')) : '';
            @endphp
            <li class="grid grid-cols-[1fr_7rem] items-center gap-2 px-3 py-2 sm:grid-cols-[12rem_7rem_5rem_1fr]">
                <label for="cost-{{ $kind }}" class="text-sm">{{ __('city_bus.costs.'.$kind) }}</label>
                <input type="text" id="cost-{{ $kind }}" name="costs[{{ $kind }}][amount]" value="{{ Display::number($amount) }}" inputmode="decimal" autocomplete="off" placeholder="৳" @class(['input text-right', 'input-error' => $wrong !== ''])>
                @if ($wage)<input type="text" name="costs[{{ $kind }}][percent]" value="{{ Display::number($percent) }}" inputmode="decimal" autocomplete="off" placeholder="{{ __('city_bus.percent') }}" aria-label="{{ __('city_bus.costs.'.$kind) }}, {{ __('city_bus.percent') }}" class="input col-start-2 text-right sm:col-start-auto">@else<span class="hidden sm:block"></span>@endif
                <input type="text" name="costs[{{ $kind }}][note]" value="{{ $mine ? old('costs.'.$kind.'.note') : ($new ? '' : $cost?->note) }}" maxlength="120" aria-label="{{ __('city_bus.costs.'.$kind) }}: {{ $w('note') }}" placeholder="{{ $w('note') }}" class="input col-span-2 sm:col-span-1">
                @if ($wrong !== '')<p class="error col-span-2 sm:col-span-4">{{ $wrong }}</p>@endif
            </li>
        @endforeach
    </ul>
    <p class="help mt-2">{{ __('city_bus.help.fuel') }}</p>
    @if ($elsewhere !== [])<p class="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('city_bus.help.fuel_there', ['what' => implode('; ', $elsewhere)]) }}</p>@endif
    @if ($fills !== [])<div class="mt-2 max-w-md">@include('city_bus::partials.box', ['form' => 'money', 'type' => 'select', 'name' => 'fuel_fill_id', 'label' => $w('fuel_fill_id'), 'options' => $fills, 'empty' => __('city_bus.none'), 'value' => $new ? null : $sheet->costs->firstWhere('kind', 'fuel')?->fuel_fill_id, 'help' => __('city_bus.help.fills')])</div>
    @elseif ($mine && $errors->has('fuel_fill_id'))<p class="error" role="alert">{{ $errors->first('fuel_fill_id') }}</p>@endif
    @if ($mine && ($errors->has('fuel_ok') || old('fuel_ok')))
        @error('fuel_ok')<p class="error" role="alert">{{ $message }}</p>@enderror
        <label class="mt-2 flex items-start gap-2 text-sm"><input type="checkbox" name="fuel_ok" value="1" class="mt-0.5 h-5 w-5 rounded border-gray-300 text-emerald-600" @checked($ticked('fuel_ok'))><span>{{ __('city_bus.fuel_ok') }}</span></label>
    @endif
</section>

<section class="card mb-4" aria-labelledby="cash-title">
    <h2 id="cash-title" class="mb-2 font-semibold">{{ __('city_bus.parts.cash') }}</h2>
    <div class="grid gap-3 sm:grid-cols-2">
        @include('city_bus::partials.box', ['form' => 'money', 'type' => 'number', 'name' => 'handed', 'label' => $w('handed'), 'value' => $taka($sheet->handed_paisa), 'help' => __('city_bus.help.handed')])
        @include('city_bus::partials.box', ['form' => 'money', 'type' => 'select', 'name' => 'account_id', 'label' => $w('account_id'), 'options' => $accounts, 'empty' => $accounts === [] ? '' : false, 'value' => $from?->account_id ?? array_key_first($accounts), 'help' => null])
        @include('city_bus::partials.box', ['form' => 'money', 'type' => 'select', 'name' => 'short_to', 'label' => $w('short_to'), 'options' => __('city_bus.short_to'), 'empty' => false, 'value' => $sheet->short_to, 'help' => null])
        @include('city_bus::partials.box', ['form' => 'money', 'type' => 'select', 'name' => 'over_to', 'label' => $w('over_to'), 'options' => __('city_bus.over_to'), 'empty' => false, 'value' => $sheet->over_to, 'help' => null])
        @include('city_bus::partials.box', ['form' => 'money', 'name' => 'diff_reason', 'label' => $w('diff_reason'), 'value' => $sheet->diff_reason, 'type' => 'text', 'max' => 200, 'help' => null])
        @include('city_bus::partials.box', ['form' => 'money', 'name' => 'note', 'label' => $w('note'), 'value' => $sheet->note, 'type' => 'text', 'max' => 300, 'help' => null])
    </div>
    @if ($mine && ($errors->has('diff_ok') || old('diff_ok')))
        <div class="mt-3 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2">
            @error('diff_ok')<p class="text-sm font-medium text-amber-900" role="alert">{{ $message }}</p>@enderror
            <label class="mt-2 flex items-start gap-2 text-sm"><input type="checkbox" name="diff_ok" value="1" class="mt-0.5 h-5 w-5 rounded border-gray-300 text-emerald-600" @checked($ticked('diff_ok'))><span>{{ __('city_bus.diff_ok') }}</span></label>
        </div>
    @endif
    @if ($mine && $errors->hasAny(['sheet', 'day']))<p class="error mt-3" role="alert">{{ $errors->first('sheet') ?: $errors->first('day') }}</p>@endif
    <div class="mt-4 flex flex-wrap gap-2">
        @if ($closes)<button type="submit" name="action" value="close" class="btn-primary w-full sm:w-auto">{{ __('city_bus.actions.close') }}</button>@endif
        <button type="submit" name="action" value="draft" @class([$closes ? 'btn-secondary' : 'btn-primary', 'w-full sm:w-auto'])>{{ __('city_bus.actions.draft') }}</button>
    </div>
</section>
