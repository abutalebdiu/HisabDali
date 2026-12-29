{{-- M68.06 On the page of a booking: the way to its profit and loss, only for who may see it, without a sum. Needs $booking. Added by hand (batch 41). --}}
@allowed('service.events.profit.view')<p class="text-sm print:hidden"><a href="{{ route('panel.event_profits.show', $booking) }}" class="btn-link !px-0">{{ __('event_profits.link') }}</a></p>@endallowed
