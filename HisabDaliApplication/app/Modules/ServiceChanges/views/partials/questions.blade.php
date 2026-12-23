{{-- M81.08 Over a list of bookings: those where the other side asks for another time and waits for a yes or no. Draws nothing when there are none. Needs $side: "panel" (the open business) or "buyer" (the signed-in person). Added by hand (batch 23). --}}
@php
    use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServiceChanges\Models\ServiceMove; use App\Support\Access\CurrentBusiness; use App\Support\Display;
    $asked = ServiceMove::query()->open()->with('booking')->where('side', $side === 'panel' ? ServiceMove::BUYER : ServiceMove::PROVIDER)
        ->when($side === 'panel', fn ($q) => $q->where('business_id', CurrentBusiness::get()?->getKey()), fn ($q) => $q->whereHas('booking', fn ($b) => $b->where('user_id', auth()->id())))->orderBy('answer_by')->limit(50)->get();
@endphp
@foreach ($asked as $move)
    <a href="{{ route($side === 'panel' ? 'panel.service_bookings.show' : 'services.booking', $move->booking->number) }}#time" class="mt-3 block rounded-2xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 hover:bg-amber-100">
        <span class="font-semibold">{{ __('service_changes.'.($side === 'panel' ? 'panel.asked' : 'buyer.offer'), ['provider' => $move->booking->provider_name]) }}: {{ W::when($move->to_day, $move->to_slot) }}</span>
        <span class="mt-1 block">{{ Display::digits($move->booking->number) }}, {{ $move->booking->words() }}. {{ __('service_booking.panel.until', ['time' => W::time($move->answer_by)]) }}</span>
    </a>
@endforeach
