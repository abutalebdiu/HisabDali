{{-- M40.04 The charge book of a period. Needs $logs, $sums, $period, $vehicles, $vehicle, $state, $query, $formats. Added by hand (batch 26). --}}
@php use App\Modules\ChargingGarage\Models\ChargingLog; use App\Modules\ChargingGarage\Support\Words; use App\Modules\Ledger\Support\Money; use App\Support\Display; $today = now('Asia/Dhaka')->toDateString(); @endphp
<x-layouts.panel :title="__('charging.nav.logs')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('charging.nav.logs') }}</h1>
    @include('charging_garage::partials.nav', ['at' => 'logs'])
    <form method="GET" action="{{ route('panel.charging.logs') }}" class="card mb-3 grid grid-cols-2 gap-3 !p-3 sm:grid-cols-5 print:hidden">
        <input type="hidden" name="period" value="custom">
        <x-form.date name="from" :label="__('reports.from')" :value="$period->from->toDateString()" :max="$today" /><x-form.date name="to" :label="__('reports.to')" :value="$period->to->toDateString()" :max="$today" />
        <div><label for="f_vehicle" class="label">{{ __('charging.fields.vehicle_id') }}</label><select id="f_vehicle" name="vehicle" class="input"><option value="">{{ __('charging.every') }}</option>@foreach ($vehicles as $id => $name)<option value="{{ $id }}" @selected($vehicle === (string) $id)>{{ $name }}</option>@endforeach</select></div>
        <div><label for="f_state" class="label">{{ __('charging.fields.state') }}</label><select id="f_state" name="state" class="input"><option value="">{{ __('charging.every') }}</option>@foreach (ChargingLog::STATES as $s)<option value="{{ $s }}" @selected($state === $s)>{{ __('charging.states.'.$s) }}</option>@endforeach</select></div>
        <div class="col-span-2 flex items-end sm:col-span-1"><button type="submit" class="btn-secondary w-full">{{ __('charging.show') }}</button></div>
    </form>
    <p class="mb-2 text-sm text-gray-600">{{ $period->label() }}</p>
    <dl class="mb-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">@foreach (['charged' => Display::number($sums['charged']), 'units' => Words::milli($sums['units']), 'amount' => Money::show($sums['amount']), 'due' => Money::show($sums['due'])] as $key => $value)<div class="card !p-3"><dt class="text-gray-600">{{ __('charging.columns.'.$key) }}</dt><dd class="font-semibold">{{ $value }}</dd></div>@endforeach</dl>
    <section class="card" aria-label="{{ __('charging.nav.logs') }}">
        @if ($logs->isEmpty())<p class="text-sm text-gray-600">{{ __('charging.none') }}</p>
        @else<ul class="divide-y divide-gray-100">@foreach ($logs as $log)@include('charging_garage::partials.row', ['day' => true])@endforeach</ul><div class="mt-3">{{ $logs->links() }}</div>@endif
    </section>
    @include('charging_garage::partials.formats', ['url' => fn (string $f) => route('panel.charging.logs', ['export' => $f] + $query)])
</x-layouts.panel>
