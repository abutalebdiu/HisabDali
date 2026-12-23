{{-- M81.13 On the admin's page of a booking: which visit belongs to which work, claims under the warranty, the list of goods. Needs $booking. Added by hand (batch 24). --}}
@php
    use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServiceWarranty\Support\Claims; use App\Modules\ServiceWarranty\Support\Goods; use App\Modules\ServiceWarranty\Support\Warranty; use App\Support\Display;
    $claims = $booking->parent_id === null ? Claims::of($booking) : collect(); $until = $booking->parent_id === null ? Warranty::until($booking) : null; $list = Goods::of($booking);
@endphp
@if ($booking->parent_id !== null || $claims->isNotEmpty() || $until !== null)
    <section class="card text-sm">
        <h2 class="font-semibold">{{ __('service_warranty.admin.claims') }}</h2>
        @if ($booking->parent_id !== null)<p class="mt-1"><a href="{{ route('admin.service_board.show', $booking->original->number) }}" class="text-indigo-700 hover:underline">{{ __('service_warranty.admin.visit_of', ['number' => $booking->original->number]) }}</a></p>@endif
        @if ($until !== null)<p class="mt-1 text-gray-600">{{ __('service_warranty.'.($until->isFuture() ? 'until' : 'was_until'), ['time' => W::time($until)]) }}</p>@endif
        <ul class="mt-2 space-y-2">
            @foreach ($claims as $claim)
                <li><span class="text-xs text-gray-500">{{ W::time($claim->asked_at) }}</span> @include('service_warranty::partials.state')<span class="block break-words">{{ $claim->words }}</span>@if ($claim->reason)<span class="block text-gray-600">{{ __('service_warranty.reasons.'.$claim->reason) }}: {{ $claim->reason_words }}</span>@endif
                    @if ($claim->visit)<a href="{{ route('admin.service_board.show', $claim->visit->number) }}" class="font-mono text-indigo-700 hover:underline">{{ $claim->visit->number }}</a>@endif @if ($claim->complaint)<span class="font-mono">{{ $claim->complaint->number }}</span>@endif</li>
            @endforeach
        </ul>
    </section>
@endif
@if ($list !== null && $list->lines->isNotEmpty())
    <section class="card text-sm">
        <h2 class="font-semibold">{{ __('service_warranty.admin.goods') }}</h2>
        <p class="mt-1">{{ __('service_warranty.admin.goods_line', ['count' => Display::number($list->lines->count()), 'state' => __('service_warranty.admin.goods_states.'.$list->state)]) }}</p>
        <ul class="mt-2 list-disc space-y-1 pl-5">@foreach ($list->lines as $line)<li>{{ $line->name }} × {{ Display::number($line->quantity) }}@if ($line->result) · {{ __('service_warranty.goods.results.'.$line->result) }}@endif @if ($line->result_note) ({{ $line->result_note }})@endif</li>@endforeach</ul>
    </section>
@endif
