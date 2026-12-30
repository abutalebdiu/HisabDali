{{-- M81.16 Bookings of an office. Needs $office, $me, $bookings, $places (id => name) and $place. Added by hand (batch 48). --}}
<x-layouts.market :title="__('service_offices.nav.bookings').', '.$office->name" active="services" :sample="false">
    <div class="mx-auto max-w-3xl">
        @include('service_offices::partials.head', ['here' => 'bookings'])
        @if (count($places) > 1)
            <form method="GET" action="{{ route('account.service_offices.bookings.index', $office) }}" class="mt-4 flex flex-wrap items-end gap-2">
                <x-form.select name="place" :label="__('service_offices.bills.place')" :value="$place" :options="['' => __('service_offices.booking.all_places')] + $places" class="h-11" />
                <button type="submit" class="btn-secondary h-11">{{ __('service_offices.booking.look') }}</button>
            </form>
        @endif
        @forelse ($bookings as $booking)
            @include('service_offices::partials.booking_row')
        @empty
            <p class="mt-5 rounded-2xl border border-dashed border-gray-300 bg-white p-6 text-center text-gray-600">{{ __('service_offices.booking.empty') }}</p>
        @endforelse
        <div class="mt-4">{{ $bookings->links() }}</div>
    </div>
</x-layouts.market>
