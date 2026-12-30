{{-- M81.16 One office: what waits for an approval, the latest bookings, and the ways on. Needs $office, $me, $waiting, $bookings, $placesCount, $peopleCount, $owed (paisa or null). Added by hand (batch 48). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $t = fn (string $k, array $v = []) => __('service_offices.show.'.$k, $v); $box = 'mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm'; @endphp
<x-layouts.market :title="$office->name" active="services" :sample="false">
    <div class="mx-auto max-w-3xl">
        @include('service_offices::partials.head', ['here' => 'show'])
        <p class="mt-4 text-sm text-gray-600">{{ __('service_offices.kinds.'.$office->kind) }} · {{ $t('places', ['count' => Display::number($placesCount)]) }} · {{ $t('people', ['count' => Display::number($peopleCount)]) }}@if ($owed !== null) · {{ $t('owed') }} <strong class="text-gray-900">{{ Money::show($owed) }}</strong>@endif</p>
        @if ($office->isActive() && $me->may('ask'))
            @if ($placesCount > 0)
                <p class="mt-4"><a href="{{ route('services.index') }}" class="btn-primary h-12 text-base">{{ $t('book') }}</a></p>
            @else
                <p class="mt-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ $t('place_first') }} @if ($me->may('manage'))<a href="{{ route('account.service_offices.places.create', $office) }}" class="font-semibold text-teal-700 hover:underline">{{ __('service_offices.places.add') }}</a>@endif</p>
            @endif
        @endif
        <section class="{{ $box }}">
            <h2 class="font-semibold text-gray-900">{{ $t('waiting') }}</h2>
            @forelse ($waiting as $ask)
                <a href="{{ route('account.service_offices.requests.show', [$office, $ask]) }}" class="mt-3 block rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm hover:border-amber-500">
                    <span class="block font-semibold text-gray-900">{{ $ask->item?->label() }} × {{ Display::number($ask->quantity) }}</span>
                    <span class="block text-gray-700">{{ \App\Modules\ServiceBookings\Support\BookingWords::when($ask->day, $ask->slot) }} · {{ $ask->place?->label }}</span>
                    <span class="block text-gray-700">{{ __('service_offices.booking.asked_by', ['name' => $ask->asker?->name ?? '-']) }}</span>
                </a>
            @empty
                <p class="mt-2 text-sm text-gray-600">{{ $t('waiting_none') }}</p>
            @endforelse
        </section>
        <section class="{{ $box }}">
            <h2 class="font-semibold text-gray-900">{{ $t('latest') }}</h2>
            @forelse ($bookings as $booking)
                @include('service_offices::partials.booking_row')
            @empty
                <p class="mt-2 text-sm text-gray-600">{{ __('service_offices.booking.empty') }}</p>
            @endforelse
            @if ($bookings->isNotEmpty())<p class="mt-3 text-sm"><a href="{{ route('account.service_offices.bookings.index', $office) }}" class="font-medium text-teal-700 hover:underline">{{ $t('all_bookings') }} →</a></p>@endif
        </section>
        <section class="{{ $box }}">
            <h2 class="font-semibold text-gray-900">{{ $t('mine') }}</h2>
            <p class="mt-1 text-sm text-gray-700">{{ collect($me->rights())->map(fn ($r) => __('service_offices.rights.'.$r))->join(', ') }}</p>
            <details class="mt-3">
                <summary class="cursor-pointer text-sm font-medium text-red-700">{{ $t('leave') }}</summary>
                <p class="mt-2 text-sm text-gray-600">{{ $t('leave_help') }}</p>
                <form method="POST" action="{{ route('account.service_offices.leave', $office) }}" class="mt-3">@csrf<button type="submit" class="btn-danger h-11">{{ $t('leave_sure') }}</button></form>
            </details>
        </section>
    </div>
</x-layouts.market>
