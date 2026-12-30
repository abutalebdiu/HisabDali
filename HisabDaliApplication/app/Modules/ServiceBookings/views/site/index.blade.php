{{-- M81.04 A person's own bookings of services (/account/bookings). Needs $bookings and $requests (sent from the short form, without choosing anybody). Added by hand (batch 22). --}}
@php use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Support\Display; @endphp
<x-layouts.market :title="__('service_booking.mine')" active="services" :sample="false">
    <div class="mx-auto max-w-3xl">
        <nav class="text-sm text-gray-500"><a href="{{ route('account.home') }}" class="hover:text-teal-700">← {{ __('account.menu') }}</a></nav>
        <h1 class="mt-2 text-2xl font-bold text-gray-900">{{ __('service_booking.mine') }}</h1>
        <p class="mt-1 text-sm"><a href="{{ route('account.service_ratings') }}" class="font-medium text-teal-700 hover:underline">{{ __('service_rating.mine.title') }} →</a></p>
        @include('service_changes::partials.questions', ['side' => 'buyer'])
        @if ($bookings->isEmpty())
            <p class="mt-4 rounded-2xl border border-dashed border-gray-300 bg-white p-6 text-center text-gray-600">{{ __('service_booking.list.empty') }} <a href="{{ route('services.index') }}" class="font-medium text-teal-700 hover:underline">{{ __('service_booking.list.find') }}</a></p>
        @else
            <ul class="mt-4 space-y-3">
                @foreach ($bookings as $booking)
                    <li class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
                        <a href="{{ route('services.booking', $booking->number) }}" class="flex flex-wrap items-center gap-2">
                            <span class="min-w-0 flex-1"><span class="block font-semibold text-gray-900">{{ W::what($booking) }}</span><span class="block text-sm text-gray-600">{{ W::when($booking->day, $booking->slot) }}</span><span class="block text-sm text-gray-600">{{ $booking->provider_name }} · <span class="font-mono">{{ Display::digits($booking->number) }}</span></span>@if ($booking->office)<span class="block text-sm text-teal-800">{{ $booking->office->name }}, {{ $booking->officePlace?->label }}</span>@endif</span>
                            @include('service_bookings::partials.state')
                        </a>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $bookings->links() }}</div>
        @endif
        @if ($requests->isNotEmpty())
            <h2 class="mt-8 font-semibold text-gray-900">{{ __('service_booking.list.requests') }}</h2>
            <p class="text-sm text-gray-600">{{ __('service_booking.list.requests_note') }}</p>
            <ul class="mt-3 space-y-2 text-sm">@foreach ($requests as $row)<li class="rounded-xl border border-gray-200 bg-white px-4 py-3"><a href="{{ route('services.booking', $row->number) }}" class="font-medium text-teal-700 hover:underline">{{ $row->subject }}</a> · <span class="font-mono">{{ Display::digits($row->number) }}</span> · {{ W::time($row->created_at) }}</li>@endforeach</ul>
        @endif
    </div>
</x-layouts.market>
