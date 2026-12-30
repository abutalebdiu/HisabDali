{{-- M81.16 One booking for the people of its office. Needs $office, $me, $booking (officePlace.contact, officeAsker, bills), $job (ServiceJobs\Support\JobPage::buyer or null) and $atDoor (asked for it, or is the contact of the place: sees the code). Added by hand (batch 48). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServiceOffices\Support\OfficeRequests; use App\Support\Display;
    $box = 'mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm'; $t = fn (string $k, array $v = []) => __('service_offices.booking.'.$k, $v); $user = auth()->user();
    $quote = $job['waiting'] ?? null; $money = $me->may('pay') || $me->may('manage') || $me->may('approve') || (string) $booking->user_id === (string) $user->getKey();
@endphp
<x-layouts.market :title="$t('title')" active="services" :sample="false">
    <div class="mx-auto max-w-3xl">
        @include('service_offices::partials.head', ['here' => 'bookings'])
        <section class="{{ $box }}">
            <h2 class="flex flex-wrap items-center gap-3 text-xl font-bold text-gray-900">{{ Display::digits($booking->number) }} @include('service_bookings::partials.state')</h2>
            <dl class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[10rem_1fr]">
                <dt class="text-gray-500">{{ __('service_booking.show.service') }}</dt><dd class="font-medium text-gray-900">{{ W::what($booking) }} × {{ Display::number($booking->quantity) }}</dd>
                <dt class="text-gray-500">{{ __('service_booking.show.when') }}</dt><dd class="font-medium text-gray-900">{{ W::when($booking->day, $booking->slot) }}</dd>
                <dt class="text-gray-500">{{ __('service_offices.request.place') }}</dt><dd>{{ $booking->officePlace?->label }}, {{ W::place($booking->district, $booking->upazila) }}</dd>
                <dt class="text-gray-500">{{ $t('at_door') }}</dt><dd>{{ $booking->buyer_name }}</dd>
                <dt class="text-gray-500">{{ __('service_offices.request.provider') }}</dt><dd>{{ $booking->provider_name }}</dd>
                <dt class="text-gray-500">{{ __('service_offices.request.asked_by') }}</dt><dd>{{ $booking->officeAsker?->name ?? '-' }}</dd>
                @if ($booking->office_reference)<dt class="text-gray-500">{{ __('service_offices.request.reference') }}</dt><dd>{{ $booking->office_reference }}</dd>@endif
                @if ($money)<dt class="text-gray-500">{{ __('service_booking.show.price') }}</dt><dd>{{ W::price($booking->price_type, $booking->quantity, $booking->unit_paisa, $booking->visit_paisa, $booking->estimate_paisa) }}</dd>@endif
            </dl>
            @if ((string) $booking->user_id === (string) $user->getKey())
                <p class="mt-4"><a href="{{ route('services.booking', $booking->number) }}" class="btn-secondary h-11">{{ $t('manage') }}</a></p>
            @else
                <p class="mt-4 text-xs text-gray-600">{{ $t('manage_help') }}</p>
            @endif
        </section>
        @if ($quote !== null && $money)
            <section class="mt-5 rounded-2xl border border-amber-400 bg-white p-5 shadow-sm ring-1 ring-amber-400" id="quote">
                <h2 class="text-lg font-bold text-gray-900">{{ $t('quote_wait') }}</h2>
                <p class="mt-1 text-sm text-gray-700">{{ __('service_job.quote.intro', ['provider' => $booking->provider_name]) }}</p>
                @include('service_jobs::partials.quote_lines', ['quote' => $quote])
                <p class="mt-3 text-sm font-medium text-gray-900">{{ __('service_job.quote.after', ['amount' => Money::show($job['after']['total'])]) }}</p>
                @if (OfficeRequests::mayQuote($booking, $quote, $user))
                    <form method="POST" action="{{ route('account.service_offices.bookings.quote_yes', [$office, $booking->number, $quote->getKey()]) }}" class="mt-4">@csrf<button type="submit" class="btn-primary h-14 w-full text-lg">{{ __('service_job.quote.yes') }}</button></form>
                @endif
                @if ($me->may('approve') || (string) $booking->user_id === (string) $user->getKey())
                    <details class="mt-3">
                        <summary class="flex h-12 cursor-pointer items-center justify-center rounded-xl border border-gray-300 px-6 font-semibold text-gray-800">{{ __('service_job.quote.no') }}</summary>
                        <form method="POST" action="{{ route('account.service_offices.bookings.quote_no', [$office, $booking->number, $quote->getKey()]) }}" class="mt-3 space-y-3" novalidate>@csrf<x-form.text name="why" :label="__('service_job.quote.why')" maxlength="200" /><button type="submit" class="btn-danger h-12">{{ __('service_job.quote.no') }}</button></form>
                    </details>
                @endif
            </section>
        @endif
        @if ($atDoor && ($job['code'] ?? null) !== null && ! $job['locked'])
            <section class="{{ $box }} !border-teal-500" id="code">
                <h2 class="font-semibold text-gray-900">{{ $t('code.'.$job['kind']) }}</h2>
                <p class="mt-1 font-mono text-4xl font-bold tracking-[0.3em] text-teal-800">{{ Display::digits($job['code']) }}</p>
                <p class="mt-2 text-sm text-gray-900">{{ $t('code_help') }}</p>
            </section>
        @endif
        @if ($money)
            @foreach ($booking->bills as $bill)
                <section class="{{ $box }}">
                    <h2 class="flex flex-wrap items-center gap-3 font-semibold text-gray-900">{{ $t('bill') }} {{ Display::digits($bill->number) }} @include('service_bills::partials.state')</h2>
                    <p class="mt-2 text-sm text-gray-700">{{ Money::show($bill->total_paisa) }}@if ($bill->left() > 0) · {{ __('service_offices.bills.left', ['amount' => Money::show($bill->left())]) }}@endif @if ($bill->pay_by && $bill->isOpen()) · {{ __('service_offices.bills.pay_by', ['date' => Display::date($bill->pay_by)]) }}@endif</p>
                    @if ($me->may('pay') || $me->may('manage'))<p class="mt-2 text-sm"><a href="{{ route('account.service_offices.bill', [$office, $bill]) }}" class="font-medium text-teal-700 hover:underline">{{ __('service_bill.paper') }}</a></p>@endif
                </section>
            @endforeach
        @endif
    </div>
</x-layouts.market>
