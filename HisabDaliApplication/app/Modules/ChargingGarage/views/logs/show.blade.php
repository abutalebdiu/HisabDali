{{-- M40.04 One night of one vehicle. Needs $log, $open, $owes, $mayChange. Added by hand (batch 26). --}}
@php
    use App\Modules\ChargingGarage\Support\Words; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $rows = array_filter([
        'state' => __('charging.states.'.$log->state).($log->turn > 1 ? ' · '.__('charging.turn', ['count' => Display::number($log->turn)]) : ''), 'units' => $log->units === null ? null : Words::units($log->units),
        'readings' => $log->meter_after === null ? null : Display::quantity($log->meter_before).' → '.Display::quantity($log->meter_after), 'hours' => Words::hours($log) ?: null,
        'price' => $log->rate_paisa === null ? null : __('charging.per.'.$log->bill_by, ['amount' => Money::show($log->rate_paisa)]), 'parking' => $log->parking_paisa > 0 ? Money::show($log->parking_paisa) : null,
        'by_price' => $log->listPaisa() !== null && $log->listPaisa() !== $log->amount_paisa ? Money::show($log->listPaisa()) : null, 'reason' => $log->reason, 'note' => $log->note,
    ]);
    $undo = ! $log->isUndone() && $open && Access::allows('transport.charging.log.reverse');
@endphp
<x-layouts.panel :title="$log->vehicle_name">
    <a href="{{ route('panel.charging.index', ['night' => $log->night_on->toDateString()]) }}" class="btn-link !px-0">← {{ __('charging.title') }}, {{ Display::date($log->night_on) }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">@if ($log->vehicle)<a href="{{ route('panel.charging.vehicles.show', $log->vehicle) }}" class="hover:underline">{{ $log->vehicle_name }}</a>@else{{ $log->vehicle_name }}@endif</h1>
    <p class="mb-4 text-sm text-gray-600">{{ \App\Modules\ChargingGarage\Support\ChargingReport::who($log) }}@if ($log->creator) · {{ __('charging.by', ['name' => $log->creator->name]) }}@endif</p>
    @if ($log->isUndone())<p class="card mb-4 text-sm text-red-700" role="status">{{ __('charging.undone', ['day' => Display::date($log->undone_at->setTimezone('Asia/Dhaka')), 'name' => $log->undoer?->name ?? '', 'reason' => $log->undo_reason]) }}</p>@endif
    <section class="card mb-4 max-w-2xl" aria-label="{{ __('charging.fields.state') }}"><dl class="divide-y divide-gray-100 text-sm">@foreach ($rows as $key => $value)<div class="flex justify-between gap-3 py-2"><dt class="text-gray-600">{{ __('charging.about.'.$key) }}</dt><dd class="text-right font-medium">{{ $value }}</dd></div>@endforeach</dl></section>
    @if ($log->amount_paisa > 0)@include('charging_garage::partials.money', ['row' => $log, 'receipt' => route('panel.charging.logs.receipt', $log)])
    @elseif (in_array($log->bill_by, ['month', 'own'], true))<p class="card mb-4 max-w-2xl text-sm text-gray-700">{{ __('charging.no_money.'.$log->bill_by) }}</p>@endif
    @if ($mayChange)<p class="mb-4"><a href="{{ route('panel.charging.logs.edit', $log) }}" class="btn-secondary">{{ __('charging.change') }}</a></p>@endif
    @if ($undo)@include('charging_garage::partials.undo', ['action' => route('panel.charging.logs.undo', $log), 'help' => __('charging.help.undo')])@endif
</x-layouts.panel>
