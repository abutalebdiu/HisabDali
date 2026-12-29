{{-- M68.01, M68.03 One booking: the event, what was agreed, the money (only for who sees sums), what was changed. Needs what EventBookingController::show gives; $money null = no sum on this page. Added by hand (batch 40). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable;
    $manage = Access::allows('service.events.booking.manage'); $cash_may = Access::allows('service.events.money.take'); $boss = Access::allows('service.events.money.manage'); $row = 'flex justify-between gap-3';
    $past = $booking->event_on->toDateString() < now('Asia/Dhaka')->toDateString(); $came = $booking->event_on->toDateString() <= now('Asia/Dhaka')->toDateString();
    $say = fn (string $k, mixed $v) => match (true) { $k === 'day' => Display::date(CarbonImmutable::parse($v)), $k === 'total' => Money::show((int) $v), in_array($k, ['guests', 'charged'], true) => Display::number($v), $k === 'hall' && $v === '' => __('event_bookings.outside'), default => (string) $v === '' ? '…' : $v };
@endphp
<x-layouts.panel :title="$booking->title">
    <a href="{{ route('panel.event_bookings.index', ['month' => $booking->event_on->format('Y-m')]) }}" class="btn-link !px-0">← {{ __('event_bookings.calendar.title') }}</a>
    @if (session('warning'))<p class="alert-error max-w-3xl" role="status">{{ session('warning') }}</p>@endif
    <div class="mb-4 flex max-w-3xl flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $booking->title }}</h1><p class="text-gray-700">{{ $booking->customer() }} · {{ $booking->occasionLabel() }}</p><p class="text-sm text-gray-600">{{ Display::digits($booking->code()) }}</p></div>
        @include('event_bookings::partials.state')
    </div>
    <div class="max-w-3xl space-y-4">
        @if ($booking->cancel_reason)<p class="card text-sm">{{ __('event_bookings.show.cancelled', ['reason' => $booking->cancel_reason]) }}</p>@endif
        @if ($booking->state === 'held')<p class="card text-sm">{{ $booking->holdIsOver() ? __('event_bookings.show.over') : __('event_bookings.show.held', ['day' => Display::date($booking->held_until)]) }}</p>@endif
        @if ($booking->state === 'booked' && $past)<p class="card text-sm">{{ __('event_bookings.show.bill_waits') }}</p>@endif
        <div class="flex flex-wrap gap-2">
            @if ($boss && $booking->state === 'booked' && $came)<a href="{{ route('panel.event_money.bill', $booking) }}" class="btn-primary">{{ __('event_money.show.bill') }}</a>@endif
            @if ($manage && $booking->state === 'held')<form method="POST" action="{{ route('panel.event_bookings.book', $booking) }}">@csrf<button type="submit" class="btn-primary">{{ __('event_bookings.show.book') }}</button></form>@endif
            @if ($manage && $booking->isOpen())<a href="{{ route('panel.event_bookings.edit', $booking) }}" class="btn-secondary">{{ __('event_bookings.show.change') }}</a>@endif
            @if ($money)<a href="{{ route('panel.event_bookings.sheet', $booking) }}" class="btn-secondary">{{ __('event_bookings.show.sheet') }}</a>@endif
            <a href="{{ route('panel.event_bookings.kitchen', $booking) }}" class="btn-secondary">{{ __('event_bookings.show.kitchen') }}</a>
            @if (Route::has('panel.event_costs.event') && Access::allowsAny(['service.events.cost.view', 'service.events.cost.record']))<a href="{{ route('panel.event_costs.event', $booking) }}" class="btn-secondary">{{ __('event_bookings.show.costs') }}</a>@endif
        </div>

        <section class="card"><dl class="space-y-1">
            <div class="{{ $row }}"><dt class="text-gray-600">{{ __('event_bookings.show.day') }}</dt><dd class="font-semibold">{{ __('event_bookings.weekdays')[$booking->event_on->dayOfWeek] }}, {{ Display::date($booking->event_on) }}@if ($booking->hours()) · {{ $booking->hours() }}@endif</dd></div>
            <div class="{{ $row }}"><dt class="text-gray-600">{{ __('event_bookings.show.where') }}</dt><dd class="text-right font-medium">{{ $booking->whereLabel() }}@if ($booking->place)<span class="block text-sm font-normal">{{ $booking->place }}</span>@endif</dd></div>
            <div class="{{ $row }}"><dt class="text-gray-600">{{ __('event_bookings.show.guests') }}</dt><dd class="text-right">{{ Display::number($booking->guests) }}@if ($booking->charged_guests !== null)<span class="block text-sm text-gray-600">{{ __('event_bookings.show.charged', ['n' => Display::number($booking->charged_guests)]) }}</span>@endif</dd></div>
            @if ($booking->wants)<div class="{{ $row }}"><dt class="text-gray-600">{{ __('event_bookings.show.wants') }}</dt><dd>{{ implode(', ', array_map(fn ($w) => __('event_bookings.wants.'.$w), $booking->wants)) }}</dd></div>@endif
        </dl>@if ($booking->note)<p class="mt-2 whitespace-pre-line text-sm">{{ $booking->note }}</p>@endif
        @if ($control)<p class="mt-3 border-t border-gray-100 pt-2 text-sm text-gray-600">{{ $control }}</p>@endif</section>

        <section class="card !p-0"><h2 class="px-4 pt-3 font-semibold">{{ __('event_bookings.show.lines') }}</h2><ul class="divide-y divide-gray-100">
            @foreach ($booking->lines as $line)<li class="px-4 py-3"><p class="{{ $row }}"><span class="font-medium">{{ $line->name }}@if ($line->unit === 'per_guest' || $line->qty > 1) · {{ Display::number($line->qty) }}@if ($money) × {{ Money::show($line->rate_paisa) }}@endif @endif</span>@if ($money)<span class="shrink-0">{{ Money::show($line->paisa) }}</span>@endif</p>
                @if ($line->contents)<p class="text-sm text-gray-700">{{ implode(', ', $line->contents) }}</p>@endif
                @if ($money && $line->kind === 'hall' && $line->list_paisa === null && $line->rate_paisa === 0)<p class="text-sm text-amber-800">{{ __('event_bookings.show.no_rent') }}</p>@endif</li>@endforeach
            @if ($money && $booking->discount_paisa > 0)<li class="space-y-1 px-4 py-3 text-sm"><p class="{{ $row }}"><span>{{ __('event_bookings.show.goods') }}</span><span>{{ Money::show($booking->goods_paisa) }}</span></p><p class="{{ $row }}"><span>{{ __('event_bookings.show.discount') }}</span><span>- {{ Money::show($booking->discount_paisa) }}</span></p></li>@endif
        </ul></section>

        @includeWhen(Access::allows('service.events.gear.view'), 'event_gears::partials.booking'){{-- batch 41 (M68.05) --}}

        @if ($money)@include('event_money::partials.booking')@endif
        @include('event_profit::partials.link')

        @if ($booking->changes->isNotEmpty())<section class="card text-sm"><h2 class="font-semibold">{{ __('event_bookings.show.history') }}</h2><ul class="mt-2 divide-y divide-gray-100">@foreach ($booking->changes as $change)
            @php $what = collect($change->after)->keys()->filter(fn ($k) => $k !== 'total' || $money)->map(fn ($k) => __('event_bookings.show.from_to', ['what' => __('event_bookings.snap.'.$k), 'from' => $say($k, $change->before[$k] ?? ''), 'to' => $say($k, $change->after[$k])])); @endphp
            @if ($what->isNotEmpty())<li class="py-2">{{ $what->implode('; ') }}@if ($change->reason) · {{ $change->reason }}@endif<span class="block text-xs text-gray-600">{{ Display::date($change->created_at->setTimezone('Asia/Dhaka')) }} @if ($change->creator)· {{ $change->creator->name }}@endif</span></li>@endif @endforeach</ul></section>@endif

        <section class="text-sm text-gray-600">@if ($booking->creator)<p>{{ __('event_bookings.show.by', ['name' => $booking->creator->name, 'day' => Display::date($booking->created_at->setTimezone('Asia/Dhaka'))]) }}</p>@endif
            @if (Access::allows('core.party.party.view'))<p><a href="{{ route('panel.parties.show', $booking->party_id) }}" class="btn-link !px-0">{{ __('event_bookings.show.customer') }}</a></p>@endif</section>
        @if ($booking->state === 'held' && $manage)<details class="card"><summary class="cursor-pointer text-rose-700">{{ __('event_bookings.show.release') }}</summary><form method="POST" action="{{ route('panel.event_bookings.release', $booking) }}" class="mt-2 flex items-end gap-2" novalidate>@csrf<div class="min-w-0 flex-1"><x-form.text name="reason" id="release_reason" :label="__('event_bookings.fields.reason')" maxlength="200" /></div><button type="submit" class="btn-secondary shrink-0">{{ __('event_bookings.show.release_save') }}</button></form></details>
        @elseif ($booking->state === 'booked' && $boss)<p><a href="{{ route('panel.event_money.cancel', $booking) }}" class="btn-link !px-0 text-rose-700">{{ __('event_money.show.cancel') }}</a></p>@endif
    </div>
</x-layouts.panel>
