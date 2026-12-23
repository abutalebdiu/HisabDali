{{--
    M39.04 One trip (/panel/trips/{trip}): the next step as one big button,
    what it earns and costs, its loads (or fares), the costs of the road, the
    money the driver took along, and every voucher with the way to take it
    back. Forms that look alike carry their name (hidden "form"), so what was
    typed comes back into the right one. Needs what TripController::show
    gives. Added by hand (batch 24).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Trips\Models\Trip; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Carbon; use Illuminate\Support\Str;
    $manage = Access::allows('transport.trip.trip.manage'); $take = Access::allows('transport.trip.money.take'); $undo = Access::allows('transport.trip.money.reverse');
    $live = $trip->state !== Trip::CANCELLED; $open = $trip->isOpen(); $first = array_key_first($accounts);
    $w = fn (string $f) => __('trips.fields.'.$f);
    $costOpen = $live && ($until === null || $today <= $until); $road = (int) $advances->sum('open_paisa');
@endphp
<x-layouts.panel :title="$trip->route_from.' → '.$trip->route_to">
    <a href="{{ route('panel.trips.index') }}" class="btn-link !px-0">← {{ __('trips.title') }}</a>
    <div class="mb-3 mt-1 flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-xl font-semibold sm:text-2xl">{{ $trip->route_from }} → {{ $trip->route_to }}</h1>
            <p class="mt-1 text-sm text-gray-600">@include('trips::partials.state', ['state' => $trip->state]) {{ Display::digits($trip->code()) }} · {{ Display::date($trip->from_on) }}@if ($trip->to_on) – {{ Display::date($trip->to_on) }}@endif</p>
            <p class="text-sm text-gray-600">@allowed('transport.vehicle.vehicle.view')<a href="{{ route('panel.vehicles.show', $trip->asset) }}" class="hover:underline">{{ Vehicles::label($trip->asset) }}</a>@else{{ Vehicles::label($trip->asset) }}@endallowed · {{ $trip->driver?->displayName() ?? __('trips.no_driver') }}@if ($trip->helper) · {{ __('trips.helper', ['name' => $trip->helper]) }}@endif</p>
            @if ($trip->note)<p class="mt-1 text-sm">{{ $trip->note }}</p>@endif
            @if (! $live && $trip->operation->close_reason)<p class="mt-1 text-sm text-gray-600">{{ __('trips.why', ['reason' => $trip->operation->close_reason]) }}</p>@endif
        </div>
        @if ($manage && $open)<a href="{{ route('panel.trips.edit', $trip) }}" class="btn-secondary">{{ __('ui.edit') }}</a>@endif
    </div>
    @foreach (['trip', 'load', 'kind'] as $key)@error($key)<p class="card error mb-3" role="alert">{{ $message }}</p>@enderror @endforeach
    @if ($watch !== [])<ul class="mb-4 space-y-1 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">@foreach ($watch as $word)<li>{{ $word }}</li>@endforeach</ul>@endif

    @if ($manage && $open)
        <section class="card mb-4 scroll-mt-4 border-emerald-300" id="next" aria-labelledby="next-title">
            <h2 id="next-title" class="mb-3 font-semibold">{{ __('trips.next.'.$trip->state) }}</h2>
            @if ($trip->state === Trip::PLANNED)
                <form method="POST" action="{{ route('panel.trips.start', $trip) }}" class="grid gap-3 sm:grid-cols-3" novalidate>
                    @csrf<input type="hidden" name="form" value="start">
                    @include('trips::partials.box', ['form' => 'start', 'type' => 'date', 'name' => 'day', 'label' => $w('from_on'), 'value' => min($today, $trip->from_on->toDateString()), 'needed' => true, 'help' => null])
                    @include('trips::partials.box', ['form' => 'start', 'type' => 'number', 'name' => 'odometer_out', 'label' => $w('odometer_out'), 'value' => $trip->odometer_out, 'help' => null, 'needed' => false])
                    <div class="flex items-end"><button type="submit" class="btn-primary w-full justify-center !py-3 text-base">{{ __('trips.start') }}</button></div>
                </form>
            @endif
            @php $weigh = $trip->loads->filter(fn ($l) => ! $loads[(string) $l->getKey()]['posted'] && ($l->weigh_by === 'unloaded' || $l->weight_loaded !== null)); @endphp
            <details @if ($trip->state === Trip::ACTIVE || old('form') === 'finish') open @endif @class(['mt-3 border-t border-gray-100 pt-3' => $trip->state === Trip::PLANNED])>
                <summary @class(['cursor-pointer text-sm font-medium', 'sr-only' => $trip->state === Trip::ACTIVE])>{{ __('trips.finish_at_once') }}</summary>
                <form method="POST" action="{{ route('panel.trips.finish', $trip) }}" class="mt-2 grid gap-3 sm:grid-cols-3" novalidate>
                    @csrf<input type="hidden" name="form" value="finish">
                    @include('trips::partials.box', ['form' => 'finish', 'type' => 'date', 'name' => 'day', 'label' => $w('to_on'), 'value' => $trip->to_on && $trip->to_on->toDateString() < $today ? $trip->to_on->toDateString() : $today, 'needed' => true, 'help' => null])
                    @include('trips::partials.box', ['form' => 'finish', 'type' => 'number', 'name' => 'odometer_in', 'label' => $w('odometer_in'), 'value' => null, 'help' => $trip->odometer_out === null ? null : __('trips.help.was_out', ['km' => Display::quantity($trip->odometer_out)]), 'needed' => false])
                    @include('trips::partials.box', ['form' => 'finish', 'type' => 'number', 'name' => 'fuel_litres', 'label' => $w('fuel_litres'), 'value' => $trip->fuel_litres ?? \App\Modules\FuelLogs\Support\FuelTrips::litres($trip), 'help' => null, 'needed' => false])
                    @foreach ($weigh as $l)
                        @include('trips::partials.box', ['form' => 'finish', 'type' => 'number', 'name' => 'weights['.$l->getKey().']', 'label' => __('trips.unloaded_of', ['name' => $l->party?->name, 'unit' => __('trips.weight_units.'.($l->weight_unit ?? 'ton'))]), 'value' => $l->weight_unloaded === null ? null : rtrim(rtrim((string) $l->weight_unloaded, '0'), '.'), 'needed' => $l->weigh_by === 'unloaded', 'help' => $l->weight_loaded === null ? null : __('trips.help.was_loaded', ['weight' => Display::quantity($l->weight_loaded)])])
                    @endforeach
                    <div class="sm:col-span-3"><button type="submit" class="btn-primary w-full justify-center !py-3 text-base sm:w-auto">{{ __('trips.finish') }}</button><p class="help">{{ __('trips.help.'.($trip->kind === Trip::LOAD ? 'finish' : 'finish_fare')) }}</p></div>
                </form>
            </details>
        </section>
    @endif

    <section class="card mb-4" aria-labelledby="money-title">
        <h2 id="money-title" class="mb-2 font-semibold">{{ __('trips.parts.money') }}</h2>
        <dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
            <div><dt class="text-gray-600">{{ __('trips.cols.income') }}</dt><dd class="text-lg font-semibold">{{ Money::signed($money['income']) }}</dd>@if ($money['reduced'] > 0)<dd class="text-xs text-gray-500">{{ __('trips.reduced') }} {{ Money::show($money['reduced']) }}</dd>@endif</div>
            <div><dt class="text-gray-600">{{ __('trips.cols.cost') }}</dt><dd class="text-lg font-semibold">{{ Money::signed($money['cost']) }}</dd></div>
            <div><dt class="text-gray-600">{{ __('trips.cols.profit') }}</dt><dd @class(['text-lg font-semibold', 'text-rose-700' => $money['profit'] < 0, 'text-emerald-700' => $money['profit'] > 0])>{{ Money::signed($money['profit']) }}</dd></div>
            <div><dt class="text-gray-600">{{ __('trips.cols.owed') }}</dt><dd class="text-base">@include('trips::partials.owed', ['paisa' => $money['owed'], 'posted' => $money['freight'] !== 0])@if ($money['owed'] === 0 && $money['freight'] === 0)—@endif</dd></div>
        </dl>
        @if ($live && $trip->loads->contains(fn ($l) => ! $loads[(string) $l->getKey()]['posted']))<p class="help mt-2">{{ __('trips.help.not_posted') }}</p>@endif
        @if ($road > 0)<p class="help mt-2">{{ __('trips.help.road_open', ['amount' => Money::show($road)]) }}</p>@endif
        @if ($look['km'] !== null || $look['tons'] > 0 || $look['per_litre'] !== null)
            <p class="mt-3 border-t border-gray-100 pt-2 text-sm text-gray-700">
                {{ implode(' · ', array_filter([
                    $look['km'] !== null ? __('trips.look.km', ['km' => Display::quantity($look['km'])]) : null, $look['per_km'] !== null ? __('trips.look.per_km', ['amount' => Money::signed($look['per_km'])]) : null,
                    $look['tons'] > 0 ? __('trips.look.tons', ['tons' => Display::quantity($look['tons'])]) : null, $look['per_ton'] !== null ? __('trips.look.per_ton', ['amount' => Money::signed($look['per_ton'])]) : null,
                    $look['per_litre'] !== null ? __('trips.look.per_litre', ['km' => Display::quantity($look['per_litre'])]) : null,
                ])) }}</p>
        @endif
        @foreach (['vehicle', 'route'] as $of)
            @if ($look[$of] !== null)<p class="text-sm text-gray-600">{{ __('trips.look.'.$of, ['count' => Display::number($look[$of]['trips']), 'amount' => Money::signed($look[$of]['profit'])]) }}@if ($look[$of]['per_km'] !== null) {{ __('trips.look.a_km', ['amount' => Money::signed($look[$of]['per_km'])]) }}@endif @if ($trip->state === Trip::COMPLETED && $money['profit'] !== $look[$of]['profit'])<span @class(['font-medium', 'text-emerald-700' => $money['profit'] > $look[$of]['profit'], 'text-rose-700' => $money['profit'] < $look[$of]['profit']])>{{ __($money['profit'] > $look[$of]['profit'] ? 'trips.look.more' : 'trips.look.less', ['amount' => Money::show($money['profit'] - $look[$of]['profit'])]) }}</span>@endif</p>@endif
        @endforeach
    </section>

    @if ($trip->kind === Trip::LOAD)
        @include('trips::trips._loads')
    @else
        @include('trips::trips._fares')
    @endif
    @include('trips::trips._costs')
    @include('trips::trips._vouchers')

    @if ($manage && $live)
        <details class="card mb-4 scroll-mt-4" id="more" @if (in_array(old('form'), ['cancel', 'reopen'], true)) open @endif>
            <summary class="cursor-pointer font-medium text-red-700">{{ __($open ? 'trips.cancel' : 'trips.reopen') }}</summary>
            <p class="help mt-2">{{ __($open ? 'trips.help.cancel' : 'trips.help.reopen') }}</p>
            <form method="POST" action="{{ route($open ? 'panel.trips.cancel' : 'panel.trips.reopen', $trip) }}" class="mt-2 space-y-3" novalidate>
                @csrf<input type="hidden" name="form" value="{{ $open ? 'cancel' : 'reopen' }}">
                @include('trips::partials.box', ['form' => $open ? 'cancel' : 'reopen', 'type' => 'text', 'name' => 'reason', 'label' => $w('reason'), 'value' => null, 'needed' => true, 'max' => $reason[1], 'help' => __('trips.help.reason', ['min' => Display::number($reason[0])])])
                <button type="submit" class="{{ $open ? 'btn-danger' : 'btn-secondary' }}">{{ __($open ? 'trips.cancel' : 'trips.reopen') }}</button>
            </form>
        </details>
    @endif
</x-layouts.panel>
