{{-- M44.04 One supplier of tickets (/panel/air_tickets/suppliers/{party}): the account over a time, and each ticket to compare with the sheet of the airline or BSP. Needs what TicketSupplierController::show() gives. Added by hand (batch 27). --}}
@php use App\Modules\AirTickets\Support\TicketReport; use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; @endphp
<x-layouts.panel :title="$party->name">
    <p class="mb-2 text-sm"><a href="{{ route('panel.air_tickets.suppliers') }}" class="btn-link !px-0">← {{ __('air_tickets.suppliers.title') }}</a></p>
    <div class="card mb-4 flex flex-wrap items-center justify-between gap-3">
        <div><p class="text-lg font-semibold">{{ $party->name }}</p><p class="text-sm text-gray-600">{{ __('air_tickets.suppliers.'.($owed > 0 ? 'owed' : ($owed < 0 ? 'ahead' : 'even'))) }}@if ($owed !== 0) <span class="font-semibold text-gray-900">{{ Money::show(abs($owed)) }}</span>@endif</p>@if ($owed < 0)<p class="text-xs text-gray-600">{{ __('air_tickets.suppliers.ahead_help') }}</p>@endif</div>
        @allowed('core.purchase.supplier_payment.create')<a href="{{ route('panel.supplier_payments.create', ['party' => $party->getKey()]) }}" class="btn-primary">{{ __('air_tickets.suppliers.pay') }}</a>@endallowed
    </div>
    <p class="mb-3 text-sm text-gray-600">{{ __('air_tickets.form.agency_rule') }}</p>
    @php ob_start(); @endphp
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="open" value="1" class="size-4" @checked($open)>{{ __('air_tickets.suppliers.only_open') }}</label>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])

    <dl class="card mb-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">
        @foreach ($account as $key => $sum)@continue($key === 'other' && $sum === 0)<div><dt class="text-gray-600">{{ __('air_tickets.suppliers.account.'.$key) }}</dt><dd @class(['font-semibold' => $key === 'after'])>{{ Fmt::money($sum) }}</dd></div>@endforeach
    </dl>
    <p class="-mt-2 mb-4 text-xs text-gray-600">{{ __('air_tickets.suppliers.account_help') }}</p>

    @if ($tickets->isEmpty())<p class="card text-gray-600">{{ __('air_tickets.suppliers.no_tickets') }}</p>
    @else
        <form method="POST" action="{{ route('panel.air_tickets.match', $party) }}">@csrf
            <p class="mb-2 text-sm text-gray-600">{{ __('air_tickets.suppliers.match_help') }}</p>
            <ul class="card divide-y divide-gray-100 p-0">
                @foreach ($tickets as $ticket)
                    @php $cells = TicketReport::sheetCells($ticket); @endphp
                    <li class="flex items-start gap-3 px-4 py-3"><input type="hidden" name="shown[]" value="{{ $ticket->getKey() }}"><input type="checkbox" name="matched[]" value="{{ $ticket->getKey() }}" @checked($ticket->matched_at) class="mt-1 size-5" aria-label="{{ __('air_tickets.suppliers.matched') }} {{ $ticket->ticket_number ?? $ticket->name }}">
                        <span class="min-w-0 flex-1"><a href="{{ route('panel.air_tickets.show', $ticket->sale_id) }}" class="font-mono font-medium underline">{{ $ticket->ticket_number ?? $ticket->name }}</a><span class="block text-sm text-gray-700">{{ $ticket->name }} · {{ $cells['way'] }}</span>
                            <span class="block text-xs text-gray-600">{{ $cells['day'] }} · {{ $ticket->sale->airline->name }}@if ($cells['pnr'] !== '') · PNR {{ $cells['pnr'] }}@endif @if ($ticket->matched_at) · {{ __('air_tickets.one.matched', ['name' => $ticket->matcher?->name ?? '—', 'date' => \App\Support\Display::date($ticket->matched_at)]) }}@endif</span></span>
                        <span class="shrink-0 text-right text-sm tabular-nums"><span class="block font-medium">{{ $cells['net'] }}</span>@if ($ticket->sums['airline'] > 0)<span class="block text-xs text-gray-600">{{ $cells['cost'] }} - {{ $cells['airline'] }}</span>@endif</span></li>
                @endforeach
            </ul>
            @allowed('service.travel.ticket.create')<button type="submit" class="btn-primary mt-3">{{ __('air_tickets.suppliers.match_save') }}</button>@endallowed
        </form>
    @endif
</x-layouts.panel>
