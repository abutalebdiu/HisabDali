{{-- M44.03 Another plan of instalments for a booking. Needs $booking, $money, $today. Added by hand (batch 27). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\TravelBookings\Support\Dues; use App\Support\Display; @endphp
<x-layouts.panel :title="__('travel_bookings.dues_title')">
    <p class="text-sm"><a href="{{ route('panel.travel_bookings.show', $booking) }}" class="hover:underline">{{ Display::digits($booking->number()) }} · {{ $booking->party?->name }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('travel_bookings.dues_title') }}</h1>
    <form method="POST" action="{{ route('panel.travel_bookings.dues.save', $booking) }}" class="max-w-3xl space-y-4" novalidate>
        @csrf @error('booking')<p class="alert-error" role="alert">{{ $message }}</p>@enderror
        <section class="card text-sm"><p>{{ __('travel_bookings.money.total') }}: <strong>{{ Money::show($booking->total_paisa) }}</strong> · {{ __('travel_bookings.money.paid') }}: {{ Money::show($money['paid']) }}</p><p class="help">{{ __('travel_bookings.help.dues') }}</p></section>
        <section class="card">@include('travel_bookings::partials.plan', ['rows' => Dues::rows($booking->dues), 'kind' => 'own'])
            <p class="help mt-2">{{ __('travel_bookings.help.before_day', ['date' => Display::date($booking->group->departs_on)]) }}</p></section>
        <button type="submit" class="btn-primary">{{ __('travel_bookings.buttons.save_dues') }}</button>
    </form>
</x-layouts.panel>
