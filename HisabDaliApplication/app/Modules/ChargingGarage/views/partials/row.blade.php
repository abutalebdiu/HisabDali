{{-- M40.04 One night of one vehicle in a list. Needs $log; optional $day (show the day) and $name (show the vehicle, usually yes). Added by hand (batch 26). --}}
@php
    use App\Modules\ChargingGarage\Models\ChargingLog; use App\Modules\ChargingGarage\Support\ChargingReport; use App\Modules\ChargingGarage\Support\Words; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $about = array_filter([__('charging.states.'.$log->state), $log->turn > 1 ? __('charging.turn', ['count' => Display::number($log->turn)]) : null, $log->units === null ? null : Words::units($log->units), Words::hours($log), $log->reason]);
@endphp
<li class="py-2.5"><a href="{{ route('panel.charging.logs.show', $log) }}" class="flex items-start justify-between gap-3">
    <span class="min-w-0"><span class="font-medium hover:underline">@if ($day ?? false){{ Display::date($log->night_on) }}@endif @if ($name ?? true){{ $log->vehicle_name }}@endif</span>
        @if ($name ?? true)<span class="block text-xs text-gray-600">{{ ChargingReport::who($log) }}</span>@endif
        <span @class(['block text-xs', 'text-gray-500' => $log->state === ChargingLog::ABSENT, 'text-emerald-800' => $log->state !== ChargingLog::ABSENT])>{{ implode(' · ', $about) }}</span></span>
    <span class="shrink-0 text-right text-sm">
        @if ($log->amount_paisa > 0)<span class="block font-semibold">{{ Money::show($log->amount_paisa) }}</span><span @class(['block text-xs', 'text-amber-800' => $log->duePaisa() > 0, 'text-emerald-700' => $log->duePaisa() === 0])>{{ Words::paid($log) }}</span>
        @elseif ($log->state !== ChargingLog::ABSENT)<span class="block text-xs text-gray-500">{{ __('charging.no_sum.'.($log->bill_by === ChargingLog::MONTH ? 'month' : ($log->bill_by === ChargingLog::OWN ? 'own' : 'free'))) }}</span>@endif
    </span></a></li>
