{{-- M44.04 On the page of a voucher: the tickets it stands for. Needs $voucher. Added by hand (batch 27). --}}
@php $airSale = \App\Modules\AirTickets\Models\AirTicketSale::query()->with('airline:id,name')->find(((array) $voucher->meta)['sale_id'] ?? null); @endphp
@if ($airSale)
    @allowed('service.travel.ticket.view')<p class="mb-4 text-sm"><a href="{{ route('panel.air_tickets.show', $airSale) }}" class="btn-link !px-0">{{ __('air_tickets.mark', ['way' => $airSale->way()]) }} · {{ $airSale->airline->name }}</a></p>@endallowed
@endif
