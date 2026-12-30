{{--
    M81.04, M81.05 A booking for its buyer (/services/bookings/{number}). Needs
    $booking (with asks, photos, steps, provider, business.owner) and $choose
    (who else is free, only while the buyer has to pick). The provider's number
    shows from the yes until some days after the work. Added by hand (batch 22).
--}}
@php
    use App\Modules\ServiceBookings\Models\ServiceBooking as B; use App\Modules\ServiceBookings\Support\BookingRules; use App\Modules\ServiceBookings\Support\Bookings; use App\Modules\ServiceBookings\Support\BookingWords as W;
    use App\Modules\ServiceCatalog\Support\Slots; use App\Modules\ServiceProviders\Support\Availability; use App\Support\Display;
    $box = 'mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm';
    $when = W::when($booking->day, $booking->slot);
    $last = $booking->asks->last();
    $why = $last === null ? null : ($last->reason === 'gone' ? 'gone' : (in_array($last->result, ['declined', 'late', 'called_off', 'no_show'], true) ? $last->result : null));
    $phone = $booking->contactOpen() ? $booking->business?->owner?->localMobile() : null;
    $may = \App\Modules\ServiceChanges\Support\Cancels::may($booking);
@endphp
<x-layouts.market :title="__('service_booking.show.title')" active="services" :sample="false">
    <div class="mx-auto max-w-3xl">
        <nav class="text-sm text-gray-500"><a href="{{ route('account.bookings') }}" class="hover:text-teal-700">← {{ __('service_booking.mine') }}</a></nav>
        <section class="{{ $box }}">
            <p class="text-sm text-gray-500">{{ __('service_booking.show.number') }}</p>
            <h1 class="flex flex-wrap items-center gap-3 text-2xl font-bold tracking-wide text-gray-900">{{ Display::digits($booking->number) }} @include('service_bookings::partials.state')</h1>
            @if ($booking->state === B::PICK)
                <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900" role="status">{{ $why === null ? __('service_booking.show.choose') : __('service_booking.show.why.'.$why, ['provider' => $booking->provider_name]) }}@if ($last?->reason && $why !== 'gone') {{ __('service_booking.show.reason', ['reason' => __('service_booking.reasons.'.$last->reason)]) }}@endif @if ($booking->pick_until !== null) {{ __('service_booking.show.pick_until', ['time' => W::time($booking->pick_until)]) }}@endif</p>
            @else
                <p class="mt-3 rounded-lg bg-teal-50 px-3 py-2 text-sm text-teal-900" role="status">{{ __('service_booking.show.now.'.W::now($booking), ['provider' => $booking->provider_name, 'time' => W::time($booking->answer_by), 'when' => $when]) }}</p>
            @endif
            @if ($booking->state === B::REQUESTED)<p class="mt-2 text-sm text-gray-600">{{ __('service_booking.show.number_later') }}</p>@endif
            @if (filled($phone))
                <p class="mt-3 flex flex-wrap items-center gap-3 text-sm">{{ __('service_booking.show.number_of') }}: <span class="text-lg font-bold text-gray-900">{{ Display::digits($phone) }}</span> <a href="tel:{{ $phone }}" class="inline-flex h-10 items-center rounded-xl bg-teal-600 px-5 font-semibold text-white hover:bg-teal-700">{{ __('service_booking.show.call') }}</a></p>
            @endif
            @foreach (array_unique($errors->all()) as $message)<p class="mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">{{ $message }}</p>@endforeach
        </section>

        {{-- Batch 23, each draws nothing when it has nothing to say: the codes, the quote and where the job stands (M81.06, M81.07), the bill (M81.09), changing the time (M81.08), complaints (M81.15). Each needs $booking. --}}
        @include('service_providers::partials.person')
        {{-- M81.16 (batch 48): the discount of a member, kept with the booking. --}}
        @include('service_members::partials.booking', ['side' => 'buyer'])
        {{-- M81.13 (batch 24): the list of goods before the work, the warranty after it. --}}
        @include('service_plans::partials.booking_note')
        @includeIf('service_warranty::partials.goods_buyer')
        @includeIf('service_jobs::partials.buyer')
        @includeIf('service_bills::partials.buyer')
        @includeIf('service_warranty::partials.buyer')
        @includeIf('service_changes::partials.buyer')
        {{-- Batch 24 (M81.12): stars for the provider, and what was counted. --}}
        @include('service_ratings::partials.buyer')
        @includeIf('service_board::partials.buyer')

        @if ($choose)
            <section class="{{ $box }}" id="choose">
                <h2 class="font-semibold text-gray-900">{{ __('service_booking.show.choose') }}</h2>
                @if (! $choose['open'])
                    <p class="mt-2 text-sm text-gray-700">{{ __('service_booking.show.service_closed') }}</p>
                @else
                    @php $at = W::when($choose['day'], $choose['slot']); $self = route('services.booking', $booking->number); @endphp
                    @if ($choose['cards']->isNotEmpty())
                        <p class="mt-1 text-sm text-gray-600">{{ __('service_booking.show.choose_note', ['when' => $at]) }}</p>
                        <form method="POST" action="{{ route('services.booking.pick', $booking->number) }}" class="mt-3 space-y-3" novalidate>
                            @csrf
                            <input type="hidden" name="day" value="{{ $choose['day'] }}"><input type="hidden" name="slot" value="{{ $choose['slot'] }}">
                            <fieldset class="space-y-3">
                                <legend class="sr-only">{{ __('service_booking.fields.provider') }}</legend>
                                @foreach ($choose['cards'] as $card)
                                    <input type="hidden" name="seen[{{ $card->provider->slug }}]" value="{{ Bookings::seen(['unit_paisa' => $card->unit, 'visit_paisa' => $card->visit, 'estimate_paisa' => $card->estimate]).\App\Modules\ServiceMembers\Support\MemberView::mark($card->provider) }}">
                                    @include('service_providers::partials.card', ['card' => $card, 'button' => null, 'choice' => ['name' => 'provider', 'checked' => false]])
                                @endforeach
                            </fieldset>
                            <button type="submit" class="inline-flex h-12 w-full items-center justify-center rounded-xl bg-teal-600 px-6 font-semibold text-white hover:bg-teal-700 sm:w-auto">{{ __('service_booking.show.choose_button') }}</button>
                        </form>
                    @else
                        <p class="mt-2 rounded-xl border border-dashed border-gray-300 p-4 text-sm text-gray-700">{{ __('service_booking.form.who_none', ['when' => $at]) }}</p>
                        @if ($choose['others']->isNotEmpty())
                            <h3 class="mt-4 text-sm font-semibold text-gray-900">{{ __('service_booking.form.who_others') }}</h3>
                            <div class="mt-2 space-y-3">
                                @foreach ($choose['others'] as $card)
                                    @php $link = '<a href="'.e($self.'?'.http_build_query(['day' => $card->next['day'], 'slot' => $card->next['slot']])).'#choose" class="inline-flex h-10 items-center justify-center rounded-xl border border-teal-600 px-4 text-sm font-semibold text-teal-700 hover:bg-teal-50">'.e(__('service_booking.form.see_time')).'</a>'; @endphp
                                    @include('service_providers::partials.card', ['card' => $card, 'button' => $link, 'choice' => null])
                                @endforeach
                            </div>
                        @endif
                    @endif
                    <form method="GET" action="{{ $self }}#choose" class="mt-5 grid gap-3 border-t border-gray-100 pt-4 sm:grid-cols-4 sm:items-end">
                        <p class="text-sm font-medium text-gray-900 sm:col-span-4">{{ __('service_booking.show.choose_other') }}</p>
                        <div><label for="day" class="label">{{ __('service_booking.fields.day') }}</label><input type="date" id="day" name="day" value="{{ $choose['day'] }}" min="{{ Availability::firstDay() }}" max="{{ Availability::lastDay() }}" class="input h-12"></div>
                        <div><label for="slot" class="label">{{ __('service_booking.fields.slot') }}</label><select id="slot" name="slot" class="input h-12">@foreach ($choose['slots'] as $s)<option value="{{ $s }}" @selected($s === $choose['slot'])>{{ Slots::label($s) }}</option>@endforeach</select></div>
                        <div><label for="sort" class="label">{{ __('service_booking.fields.sort') }}</label><select id="sort" name="sort" class="input h-12">@foreach (__('service_booking.sorts') as $key => $words)<option value="{{ $key }}" @selected($key === $choose['sort'])>{{ $words }}</option>@endforeach</select></div>
                        <button type="submit" class="inline-flex h-12 items-center justify-center rounded-xl border border-teal-600 px-4 font-semibold text-teal-700 hover:bg-teal-50">{{ __('service_booking.show.choose_look') }}</button>
                    </form>
                @endif
            </section>
        @endif

        <section class="{{ $box }}">
            <h2 class="font-semibold text-gray-900">{{ __('service_booking.show.details') }}</h2>
            <dl class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[10rem_1fr]">
                <dt class="text-gray-500">{{ __('service_booking.show.service') }}</dt><dd class="font-medium text-gray-900">{{ W::what($booking) }} × {{ Display::number($booking->quantity) }}</dd>
                <dt class="text-gray-500">{{ __('service_booking.show.when') }}</dt><dd class="font-medium text-gray-900">{{ $when }}</dd>
                @include('service_offices::partials.booking_place')
                <dt class="text-gray-500">{{ __('service_booking.show.provider') }}</dt><dd class="font-medium text-gray-900">@if ($booking->provider?->isActive())<a href="{{ route('services.provider', $booking->provider->slug) }}" class="text-teal-700 hover:underline">{{ $booking->provider_name }}</a>@else{{ $booking->provider_name }}@endif</dd>
                <dt class="text-gray-500">{{ __('service_booking.show.price') }}</dt><dd class="text-gray-900"><span class="font-medium">{{ $booking->parent_id !== null || $booking->service_contract_id !== null ? __($booking->parent_id !== null ? 'service_warranty.free' : 'service_contracts.job.price') : W::price($booking->price_type, $booking->quantity, $booking->unit_paisa, $booking->visit_paisa, $booking->estimate_paisa) }}</span>@if ($booking->state !== B::PICK && $booking->parent_id === null && $booking->service_contract_id === null)<span class="block text-xs text-gray-500">{{ __('service_booking.show.price_note') }}</span>@endif</dd>
                <dt class="text-gray-500">{{ __('service_booking.show.payment') }}</dt><dd class="text-gray-900">{{ __('service_booking.show.payment_after', ['way' => __('service_booking.payments.'.$booking->payment)]) }}</dd>
                <dt class="text-gray-500">{{ __('service_booking.show.where') }}</dt><dd class="break-words text-gray-900">{{ Display::digits($booking->address) }}, {{ W::place($booking->district, $booking->upazila) }}</dd>
                <dt class="text-gray-500">{{ __('service_booking.show.you') }}</dt><dd class="text-gray-900">{{ $booking->buyer_name }}, {{ Display::digits($booking->maskedMobile()) }}</dd>
                @if (filled($booking->problem))<dt class="text-gray-500">{{ __('service_booking.fields.problem') }}</dt><dd class="whitespace-pre-line break-words text-gray-900">{{ $booking->problem }}</dd>@endif
            </dl>
            @if ($booking->warranty_days > 0)<p class="mt-3 text-sm text-gray-600">{{ __('service_booking.form.warranty', ['days' => Display::number($booking->warranty_days)]) }}</p>@endif
            @if ($booking->photos->isNotEmpty())
                <h3 class="mt-4 text-sm font-medium text-gray-900">{{ __('service_booking.show.photos') }}</h3>
                <p class="mt-2 flex flex-wrap gap-2">@foreach ($booking->photos as $photo)<a href="{{ route('services.booking.photo', [$booking->number, $photo->getKey()]) }}"><img src="{{ route('services.booking.photo', [$booking->number, $photo->getKey()]) }}" alt="{{ __('service_booking.show.photo', ['n' => Display::number($loop->iteration)]) }}" loading="lazy" class="h-24 w-24 rounded-lg object-cover"></a>@endforeach</p>
            @endif
        </section>

        <section class="{{ $box }}">
            <h2 class="font-semibold text-gray-900">{{ __('service_booking.show.steps') }}</h2>
            <ol class="mt-3 space-y-2 text-sm">
                @foreach ($booking->steps as $step)<li class="flex flex-wrap justify-between gap-2 border-l-2 border-teal-500 pl-3"><span class="text-gray-900">{{ __('service_booking.actions.'.$step->action, ['who' => $step->note ?? __('service_booking.fields.provider')]) }}</span><span class="text-xs text-gray-500">{{ W::time($step->created_at) }}</span></li>@endforeach
            </ol>
        </section>

        @if ($may)
            @include('service_changes::partials.cancel')
        @elseif ($booking->item && $booking->parent_id === null && $booking->service_contract_id === null && in_array($booking->state, [B::CANCELLED, B::LAPSED], true))
            <p class="mt-5"><a href="{{ route('services.book', $booking->item->slug) }}" class="inline-flex h-12 items-center rounded-xl bg-teal-600 px-6 font-semibold text-white hover:bg-teal-700">{{ __('service_booking.show.again') }}</a></p>
        @endif
        <p class="mt-5 text-sm text-gray-600">{{ __('service_booking.show.help') }}: <a href="{{ route('site.contact') }}" class="font-medium text-teal-700 hover:underline">{{ __('site.contact.title') }}</a></p>
    </div>
</x-layouts.market>
