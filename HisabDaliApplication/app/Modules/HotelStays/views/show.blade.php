{{--
    M69.02 One booking: days, rooms, people, by whom; the guests (HotelGuests)
    and the money (HotelBills) are parts of their own. A sum only with
    service.hotel.bill.view. Needs what HotelStayController::show gives. Added
    by hand (batch 41).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable;
    $manage = Access::allows('service.hotel.booking.manage'); $row = 'flex justify-between gap-3'; $in = $stay->state === 'in'; $clock = fn ($t) => Display::date($t->setTimezone('Asia/Dhaka')).', '.Display::digits($t->setTimezone('Asia/Dhaka')->format('H:i'));
    $say = fn (string $k, mixed $v) => match (true) { in_array($k, ['arrive', 'leave'], true) && filled($v) => Display::date(CarbonImmutable::parse($v)), $k === 'total' => Money::show((int) $v), $k === 'state' && filled($v) => __('hotel_stays.states.'.$v), (string) $v === '' => '…', default => Display::digits((string) $v) };
    $moving = $errors->hasAny(['from_room', 'to_room', 'from_night', 'move_reason', 'move_price']) || old('to_room');
@endphp
<x-layouts.panel :title="$stay->guest()">
    <a href="{{ route('panel.hotel_stays.index', ['from' => $stay->arrive_on->toDateString()]) }}" class="btn-link !px-0">← {{ __('hotel_stays.nav.calendar') }}</a>
    <div class="mb-4 flex max-w-3xl flex-wrap items-start justify-between gap-3"><div><h1 class="text-xl font-semibold sm:text-2xl">{{ $stay->guest() }}</h1><p class="text-gray-700">{{ $stay->daysLabel() }}</p><p class="text-sm text-gray-600">{{ Display::digits($stay->code()) }}</p></div>@include('hotel_stays::partials.state')</div>
    <div class="max-w-3xl space-y-4">
        @if ($stay->cancel_reason)<p class="card text-sm">{{ __('hotel_stays.show.why', ['reason' => $stay->cancel_reason]) }}</p>@endif
        <div class="flex flex-wrap gap-2">
            @if ($stay->state === 'booked' && $stay->arrive_on->toDateString() <= $today && Route::has('panel.hotel_desk.form') && Access::allows('service.hotel.guest.manage'))<a href="{{ route('panel.hotel_desk.form', $stay) }}" class="btn-primary">{{ __('hotel_stays.show.check_in') }}</a>@endif
            @if ($in && Route::has('panel.hotel_bills.checkout') && Access::allows('service.hotel.bill.view') && Access::allows('service.hotel.bill.record'))<a href="{{ route('panel.hotel_bills.checkout', $stay) }}" class="btn-primary">{{ __('hotel_stays.show.check_out') }}</a>@endif
            @if ($manage && $stay->isOpen())<a href="{{ route('panel.hotel_stays.edit', $stay) }}" class="btn-secondary">{{ __('hotel_stays.form.edit') }}</a>@endif
            <a href="{{ route('panel.hotel_stays.sheet', $stay) }}" class="btn-secondary">{{ __('hotel_stays.show.sheet') }}</a>
        </div>
        <section class="card"><dl class="space-y-1">
            <div class="{{ $row }}"><dt class="text-gray-600">{{ __('hotel_stays.fields.people') }}</dt><dd>{{ $stay->peopleLabel() }}</dd></div>
            <div class="{{ $row }}"><dt class="text-gray-600">{{ __('hotel_stays.fields.asked_by') }}</dt><dd class="text-right">{{ __('hotel_stays.asked_by.'.$stay->asked_by) }}@if ($stay->agent_ref)<span class="block text-sm text-gray-600">{{ $stay->agent_ref }}</span>@endif</dd></div>
            @if ($stay->checked_in_at)<div class="{{ $row }}"><dt class="text-gray-600">{{ __('hotel_stays.show.came') }}</dt><dd>{{ $clock($stay->checked_in_at) }}</dd></div>@endif
            @if ($stay->checked_out_at)<div class="{{ $row }}"><dt class="text-gray-600">{{ __('hotel_stays.show.left') }}</dt><dd>{{ $clock($stay->checked_out_at) }}</dd></div>@endif
        </dl>@if ($stay->note)<p class="mt-2 whitespace-pre-line text-sm">{{ $stay->note }}</p>@endif</section>

        <section class="card !p-0"><h2 class="px-4 pt-3 font-semibold">{{ __('hotel_stays.show.rooms') }}</h2><ul class="divide-y divide-gray-100">
            @forelse ($lines as $line)<li class="px-4 py-3"><p class="{{ $row }}"><span class="font-medium">{{ $line['room']?->fullLabel() }}</span>@if ($see)<span class="shrink-0">{{ $line['missing'] ? __('hotel_room_types.no_price') : Money::show($line['paisa']) }}</span>@endif</p>
                <p class="text-sm text-gray-700">{{ __('hotel_stays.days', ['from' => Display::date(CarbonImmutable::parse($line['from'])), 'to' => Display::date(CarbonImmutable::parse($line['to'])), 'n' => Display::number($line['nights'])]) }}@if ($see && ! $line['missing']) × {{ Money::show($line['price']) }}@endif</p>
                @if ($see && $line['billed'])<p class="text-xs text-gray-600">{{ __('hotel_stays.show.billed') }}</p>@endif</li>
            @empty<li class="px-4 py-3 text-gray-600">{{ __('hotel_stays.show.no_nights') }}</li>@endforelse</ul></section>

        @if ($manage && $stay->isOpen())<section class="card space-y-3"><h2 class="font-semibold">{{ __('hotel_stays.show.change') }}</h2>
            <form method="POST" action="{{ route('panel.hotel_stays.leave', $stay) }}" class="flex flex-wrap items-end gap-2" novalidate>@csrf<div><x-form.date name="new_leave" :label="__('hotel_stays.fields.new_leave')" :value="$stay->leave_on->toDateString()" /></div><button type="submit" class="btn-secondary">{{ __('hotel_stays.show.leave_save') }}</button></form>@error('leave_on')<p class="error" role="alert">{{ $message }}</p>@enderror @error('rooms')<p class="error" role="alert">{{ $message }}</p>@enderror
            <details @if ($moving) open @endif><summary class="cursor-pointer text-emerald-800">{{ __('hotel_stays.show.move') }}</summary>
                @if ($free->isEmpty())<p class="mt-2 text-sm text-gray-600">{{ __('hotel_stays.show.move_none') }}</p>
                @else<form method="POST" action="{{ route('panel.hotel_stays.move', $stay) }}" class="mt-2 space-y-3" novalidate>@csrf
                    <div class="grid grid-cols-2 gap-3"><x-form.select name="from_room" :label="__('hotel_stays.fields.from_room')" :options="$now->mapWithKeys(fn ($r) => [(string) $r->id => $r->label()])->all()" :value="$now->count() === 1 ? (string) $now->first()->id : null" required /><x-form.select name="to_room" :label="__('hotel_stays.fields.to_room')" :options="$free->mapWithKeys(fn ($r) => [(string) $r->id => $r->fullLabel()])->all()" required />
                        <x-form.date name="from_night" :label="__('hotel_stays.fields.from_night')" :value="$in ? max($today, $stay->arrive_on->toDateString()) : $stay->arrive_on->toDateString()" required />@if ($see && $own)<x-form.number name="move_price" :label="__('hotel_stays.fields.price')" />@endif</div>
                    <x-form.text name="move_reason" :label="__('hotel_stays.fields.move_reason')" maxlength="200" required />@if ($errors->has('fits') || old('fits'))<x-form.checkbox name="fits" :label="__('hotel_stays.form.fits')" />@endif
                    <p class="help">{{ __('hotel_stays.show.move_help') }}</p><button type="submit" class="btn-secondary">{{ __('hotel_stays.show.move_save') }}</button></form>@endif</details></section>@endif

        @includeIf('hotel_guests::partials.stay')
        @includeIf('hotel_bills::partials.stay')
        @includeIf('hotel_agents::partials.stay')

        @if ($stay->changes->isNotEmpty())<section class="card text-sm"><h2 class="font-semibold">{{ __('hotel_stays.show.history') }}</h2><ul class="mt-2 divide-y divide-gray-100">@foreach ($stay->changes as $change)
            @php $what = collect($change->after)->keys()->filter(fn ($k) => $k !== 'total' || $see)->map(fn ($k) => __('hotel_stays.show.from_to', ['what' => __('hotel_stays.snap.'.$k), 'from' => $say($k, $change->before[$k] ?? ''), 'to' => $say($k, $change->after[$k])])); @endphp
            @if ($what->isNotEmpty())<li class="py-2">{{ $what->implode('; ') }}@if ($change->reason) · {{ $change->reason }}@endif<span class="block text-xs text-gray-600">{{ $clock($change->created_at) }}@if ($change->creator) · {{ $change->creator->name }}@endif</span></li>@endif @endforeach</ul></section>@endif
        <section class="text-sm text-gray-600">@if ($stay->creator)<p>{{ __('hotel_stays.show.by', ['name' => $stay->creator->name, 'day' => Display::date($stay->created_at->setTimezone('Asia/Dhaka'))]) }}</p>@endif
            @if (Access::allows('core.party.party.view'))<p><a href="{{ route('panel.parties.show', $stay->party_id) }}" class="btn-link !px-0">{{ __('hotel_stays.show.party') }}</a></p>@endif
            @if ($stay->state === 'booked' && Route::has('panel.hotel_bills.cancel') && Access::allows('service.hotel.bill.view') && Access::allows('service.hotel.bill.manage'))<p><a href="{{ route('panel.hotel_bills.cancel', $stay) }}" class="btn-link !px-0 text-rose-700">{{ __('hotel_stays.show.cancel') }}</a></p>@endif</section>
    </div>
</x-layouts.panel>
