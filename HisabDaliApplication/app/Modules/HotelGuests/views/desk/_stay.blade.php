{{-- M69.03 One stay on the desk: room, who booked, how many, until when, and one press. Needs $stay, $way (coming, leaving, here), $manage, $forms, $today. No sum and no mobile. Added by hand (batch 41). --}}
@php use App\Modules\HotelStays\Support\Stays; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Facades\Route;
    $rooms = $way === 'coming' ? $stay->rooms() : Stays::roomsNow($stay); $dirty = $way === 'coming' ? $rooms->filter(fn ($r) => $r->cleaning === 'dirty') : collect(); $sees = Access::allows('service.hotel.booking.view'); $wait = (int) ($forms[(string) $stay->getKey()] ?? 0); @endphp
<li class="px-4 py-3">
    <p class="flex justify-between gap-3"><span class="min-w-0 break-words font-medium">@if ($sees)<a href="{{ route('panel.hotel_stays.show', $stay) }}" class="underline">{{ $stay->guest() }}</a>@else{{ $stay->guest() }}@endif</span><span class="shrink-0 font-semibold">{{ __('hotel_desk.rooms', ['rooms' => $rooms->map(fn ($r) => $r->label())->implode(', ')]) }}</span></p>
    <p class="text-sm text-gray-700">{{ $stay->peopleLabel() }} · {{ __('hotel_desk.nights', ['n' => Display::number($stay->nightCount())]) }} · {{ __('hotel_desk.until', ['day' => Display::date($stay->leave_on)]) }}</p>
    @if ($way === 'coming' && $stay->arrive_on->toDateString() < $today)<p class="text-sm text-amber-800">{{ __('hotel_desk.late', ['day' => Display::date($stay->arrive_on)]) }}</p>@endif
    @if ($way !== 'coming' && $stay->leave_on->toDateString() < $today)<p class="text-sm text-amber-800">{{ __('hotel_desk.over', ['day' => Display::date($stay->leave_on)]) }}</p>@endif
    @if ($dirty->isNotEmpty())<p class="text-sm text-amber-800">{{ __('hotel_desk.dirty', ['rooms' => $dirty->map(fn ($r) => $r->label())->implode(', ')]) }}@if (Access::allows('service.hotel.room.view') && Route::has('panel.hotel_rooms.cleaning')) <a href="{{ route('panel.hotel_rooms.cleaning') }}" class="underline">{{ __('hotel_desk.cleaning') }}</a>@endif</p>@endif
    @if ($wait > 0 && $way === 'here')<p class="text-sm text-amber-800">{{ __('hotel_desk.form_d', ['n' => Display::number($wait)]) }}</p>@endif
    @if ($manage)<p class="mt-2 flex flex-wrap gap-2">
        @if ($way === 'coming')<a href="{{ route('panel.hotel_desk.form', $stay) }}" class="btn-primary">{{ __('hotel_desk.check_in') }}</a>
            @if (Route::has('panel.hotel_bills.cancel') && Access::allows('service.hotel.bill.manage') && Access::allows('service.hotel.bill.view'))<a href="{{ route('panel.hotel_bills.cancel', $stay) }}" class="btn-secondary">{{ __('hotel_desk.not_come') }}</a>@endif
        @elseif (Route::has('panel.hotel_bills.checkout') && Access::allows('service.hotel.bill.view') && Access::allows('service.hotel.bill.record'))<a href="{{ route('panel.hotel_bills.checkout', $stay) }}" class="{{ $way === 'leaving' ? 'btn-primary' : 'btn-secondary' }}">{{ __('hotel_desk.check_out') }}</a>@endif</p>@endif
</li>
