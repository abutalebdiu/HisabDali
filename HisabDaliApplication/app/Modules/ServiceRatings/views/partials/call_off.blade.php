{{-- M81.12 In the form of calling off, before the button: how many this month, how many are free, what one more leads to. Needs $booking (with this business as its provider). Added by hand (batch 24). --}}
@php
    use App\Support\Display; $standing = $booking->provider === null || \App\Modules\ServiceRatings\Support\Ratings::isFree($booking) ? null : \App\Modules\ServiceRatings\Support\Standing::next($booking->provider);
@endphp
@if ($standing !== null)
    <div class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-950">
        <p class="font-medium">{{ __('service_rating.next.now', ['used' => Display::number($standing['used']), 'free' => Display::number($standing['free'])]) }}</p>
        <p class="mt-1">{{ $standing['then'] }}</p>
        <p class="mt-1">{{ __('service_rating.next.asked') }}</p>
    </div>
@endif
