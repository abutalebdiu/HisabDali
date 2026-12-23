{{-- M39.04 Costs of the road, and the money the driver took along. Part of trips.show and with its variables. Added by hand (batch 24). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Carbon; use Illuminate\Support\Str; $en = app()->getLocale() === 'en'; $given = (int) $advances->sum('total_paisa'); @endphp
<section class="card mb-4 scroll-mt-4" id="costs" aria-labelledby="costs-title">
    <h2 id="costs-title" class="mb-2 font-semibold">{{ __('trips.parts.costs') }}</h2>
    @if ($costs->isEmpty())<p class="text-sm text-gray-600">{{ __('trips.no_costs') }}</p>
    @else
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach ($costs as $c)
                <li @class(['flex justify-between gap-3 py-1.5', 'text-gray-400 line-through' => $c->status !== 'posted'])>
                    <a href="#v-{{ $c->voucher_id }}" class="min-w-0 hover:underline">{{ Display::date(Carbon::parse($c->day)) }} · {{ $c->description ?: ($en ? $c->heading_en : $c->heading_bn) }}@if ($c->type === 'staff_settlement') <span class="text-xs text-gray-500">({{ __('trips.from_road') }})</span>@elseif ($c->party) <span class="text-xs text-gray-500">({{ $c->party }})</span>@endif</a>
                    <span class="whitespace-nowrap">{{ Money::show($c->amount) }}</span>
                </li>
            @endforeach
        </ul>
        <p class="mt-1 flex justify-between border-t border-gray-200 pt-2 text-sm font-semibold"><span>{{ __('trips.cols.cost') }}</span><span>{{ Money::signed($money['cost']) }}</span></p>
    @endif
    @includeIf('fuel_logs::partials.trip', ['trip' => $trip])
    @if ($take && $costOpen)
        <details class="mt-3" @if (old('form') === 'cost') open @endif>
            <summary class="cursor-pointer text-sm font-medium text-emerald-800">+ {{ __('trips.cost_add') }}</summary>
            <p class="help mb-2">{{ __($road > 0 ? 'trips.help.costs_road' : 'trips.help.costs') }}</p>
            <form method="POST" action="{{ route('panel.trips.costs', $trip) }}" class="space-y-3" novalidate>
                @csrf<input type="hidden" name="form" value="cost"><input type="hidden" name="key" value="{{ old('form') === 'cost' ? old('key') : Str::uuid() }}">
                @include('trips::partials.costs', ['form' => 'cost'])
                @if (old('form') === 'cost' && $errors->has('costs'))<p class="error" role="alert">{{ $errors->first('costs') }}</p>@endif
                <div class="grid gap-3 sm:grid-cols-2">
                    @include('trips::partials.box', ['form' => 'cost', 'type' => 'select', 'name' => 'cost_account_id', 'label' => $w('from_account'), 'options' => $accounts + ['due' => __('trips.on_credit')], 'value' => $first, 'needed' => true, 'help' => null])
                    @include('trips::partials.box', ['form' => 'cost', 'type' => 'date', 'name' => 'day', 'label' => $w('day'), 'value' => $trip->to_on && $trip->to_on->toDateString() < $today ? $trip->to_on->toDateString() : $today, 'needed' => true, 'help' => null])
                </div>
                <details @if (old('form') === 'cost' && (old('cost_account_id') === 'due' || $errors->hasAny(['cost_party_id', 'cost_name', 'cost_mobile']))) open @endif>
                    <summary class="cursor-pointer text-sm">{{ __('trips.credit_who') }}</summary>
                    <div class="mt-2 grid gap-3 sm:grid-cols-3">
                        @include('trips::partials.box', ['form' => 'cost', 'type' => 'select', 'name' => 'cost_party_id', 'label' => $w('cost_party_id'), 'options' => $suppliers, 'value' => null, 'needed' => false, 'help' => null])
                        @include('trips::partials.box', ['form' => 'cost', 'type' => 'text', 'name' => 'cost_name', 'label' => $w('cost_name'), 'value' => null, 'needed' => false, 'help' => null, 'max' => 100])
                        @include('trips::partials.box', ['form' => 'cost', 'type' => 'text', 'name' => 'cost_mobile', 'label' => $w('cost_mobile'), 'value' => null, 'needed' => false, 'help' => null, 'max' => 20])
                    </div>
                </details>
                <button type="submit" class="btn-primary">{{ __('trips.cost_save') }}</button>
            </form>
        </details>
    @elseif ($live && ! $costOpen)<p class="help mt-2">{{ __('trips.errors.too_late', ['days' => Display::number((int) \App\Modules\Trips\Support\TripSettings::get('cost_days'))]) }}</p>
    @endif
</section>

@if ($advances->isNotEmpty() || ($take && $open))
    <section class="card mb-4 scroll-mt-4" id="road" aria-labelledby="road-title">
        <h2 id="road-title" class="mb-2 font-semibold">{{ __('trips.parts.road') }}</h2>
        @if ($advances->isEmpty())<p class="text-sm text-gray-600">{{ __('trips.help.road') }}</p>
        @else
            <ul class="text-sm">@foreach ($advances as $a)<li class="flex justify-between gap-3 py-1"><a href="#v-{{ $a->id }}" class="hover:underline">{{ Display::date($a->voucher_date) }} · {{ $a->party?->name }}</a><span class="whitespace-nowrap">{{ Money::show($a->total_paisa) }}</span></li>@endforeach</ul>
            <p class="mt-1 border-t border-gray-100 pt-2 text-sm font-medium">@if ($road > 0)<span class="text-rose-700">{{ __('trips.road.left', ['amount' => Money::show($road)]) }}</span>@else<span class="text-emerald-700">{{ __('trips.road.done') }}</span>@endif</p>
        @endif
        @if ($take && $road > 0)
            <details class="mt-2" @if (old('form') === 'settle' || $trip->state === 'completed') open @endif>
                <summary class="cursor-pointer text-sm font-medium text-emerald-800">{{ __('trips.settle') }}</summary>
                <p class="help mb-2">{{ __('trips.help.settle', ['amount' => Money::show($road)]) }}</p>
                <form method="POST" action="{{ route('panel.trips.settle', $trip) }}" class="space-y-3" novalidate>
                    @csrf<input type="hidden" name="form" value="settle"><input type="hidden" name="key" value="{{ old('form') === 'settle' ? old('key') : Str::uuid() }}">
                    @include('trips::partials.costs', ['form' => 'settle'])
                    <div class="grid gap-3 sm:grid-cols-3">
                        @include('trips::partials.box', ['form' => 'settle', 'type' => 'number', 'name' => 'returned', 'label' => $w('returned'), 'value' => null, 'needed' => false, 'help' => null])
                        @include('trips::partials.box', ['form' => 'settle', 'type' => 'select', 'name' => 'settle_account_id', 'label' => $w('settle_account_id'), 'options' => $accounts, 'value' => $first, 'needed' => false, 'help' => __('trips.help.settle_account')])
                        @include('trips::partials.box', ['form' => 'settle', 'type' => 'date', 'name' => 'day', 'label' => $w('day'), 'value' => $today, 'needed' => true, 'help' => null])
                    </div>
                    @if (old('form') === 'settle' && $errors->hasAny(['settle', 'costs']))<p class="error" role="alert">{{ $errors->first('settle') ?: $errors->first('costs') }}</p>@endif
                    <button type="submit" class="btn-primary">{{ __('trips.settle') }}</button>
                </form>
            </details>
        @endif
        @if ($take && $open)
            <details class="mt-2" @if (old('form') === 'road') open @endif>
                <summary class="cursor-pointer text-sm font-medium text-emerald-800">{{ __('trips.road.give') }}</summary>
                @if ($trip->driver === null)<p class="help">{{ __('trips.errors.no_driver') }}</p>
                @else
                    <form method="POST" action="{{ route('panel.trips.road', $trip) }}" class="mt-2 grid gap-3 sm:grid-cols-4" novalidate>
                        @csrf<input type="hidden" name="form" value="road"><input type="hidden" name="key" value="{{ old('form') === 'road' ? old('key') : Str::uuid() }}">
                        @include('trips::partials.box', ['form' => 'road', 'type' => 'number', 'name' => 'amount', 'label' => $w('amount'), 'value' => null, 'needed' => true, 'help' => null])
                        @include('trips::partials.box', ['form' => 'road', 'type' => 'select', 'name' => 'account_id', 'label' => $w('from_account'), 'options' => $accounts, 'value' => $first, 'needed' => true, 'help' => null])
                        @include('trips::partials.box', ['form' => 'road', 'type' => 'date', 'name' => 'day', 'label' => $w('day'), 'value' => $today, 'needed' => true, 'help' => null])
                        <div class="flex items-end"><button type="submit" class="btn-primary">{{ __('trips.road.give') }}</button></div>
                        @if (old('form') === 'road' && $errors->has('road_amount'))<p class="error sm:col-span-4" role="alert">{{ $errors->first('road_amount') }}</p>@endif
                    </form>
                @endif
            </details>
        @endif
    </section>
@endif
