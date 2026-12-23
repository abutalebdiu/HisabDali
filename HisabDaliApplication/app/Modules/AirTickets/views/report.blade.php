{{-- M44.04 What air tickets earned (/panel/air_tickets/report?by=month|airline|seller). Needs what TicketSupplierController::report() gives. Added by hand (batch 27). --}}
@php use App\Modules\AirTickets\Support\TicketReport; @endphp
<x-layouts.panel :title="__('air_tickets.report.title')">
    @include('air_tickets::partials.nav', ['at' => 'report'])
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('air_tickets.report.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (TicketReport::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('air_tickets.report.by.'.$key) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    <p class="mb-3 text-sm text-gray-600">{{ __('air_tickets.report.help') }}</p>
    @include('reports::partials.table', ['money' => true])
</x-layouts.panel>
