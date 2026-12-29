{{--
    M68.01 A new booking (/panel/event_bookings/create?day=…&hall=…&shift=…&party=…):
    who, the event, what is in it, and money now or a date that is only held;
    on one page. Works without a script. Needs what EventBookingController::create gives.
    Added by hand (batch 40).
--}}
@php $keep = array_filter(['day' => $asked['day'] ?? null, 'hall' => $asked['hall'] ?? null, 'shift' => $asked['shift'] ?? null, 'guests' => $asked['guests'] ?? null]); @endphp
<x-layouts.panel :title="__('event_bookings.new')">
    <a href="{{ route('panel.event_bookings.index') }}" class="btn-link !px-0">← {{ __('event_bookings.calendar.title') }}</a>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('event_bookings.new') }}</h1>
    <section class="card mb-4 max-w-3xl"><h2 class="mb-2 font-semibold">{{ __('event_bookings.form.customer') }}</h2>
        @if ($party)<p class="font-medium">{{ $party->name }} <a href="{{ route('panel.event_bookings.create', $keep) }}" class="ml-2 text-sm font-normal underline">{{ __('event_bookings.form.other') }}</a></p>
        @else
            <form method="GET" action="{{ route('panel.event_bookings.create') }}" class="flex items-end gap-2" role="search">@foreach ($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach<div class="min-w-0 flex-1"><label for="find_q" class="label">{{ __('event_bookings.form.find') }}</label><input type="search" id="find_q" name="q" value="{{ $words }}" maxlength="60" class="input"></div><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
            @if ($found === [])<p class="mt-2 text-sm text-gray-600">{{ __('event_bookings.form.nobody') }}</p>
            @elseif ($found)<ul class="mt-2 divide-y divide-gray-100 rounded-lg border border-gray-200">@foreach ($found as $id => $label)<li><a href="{{ route('panel.event_bookings.create', $keep + ['party' => $id]) }}" class="block px-3 py-3 hover:bg-gray-50">{{ $label }}</a></li>@endforeach</ul>@endif
        @endif
    </section>
    <form method="POST" action="{{ route('panel.event_bookings.store') }}" class="max-w-3xl" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ $key }}">
        {{-- Enter in a field saves the booking and does not only bring more rows. --}}
        <button type="submit" class="sr-only" tabindex="-1" aria-hidden="true">{{ __('event_bookings.form.save') }}</button>
        @if ($party)<input type="hidden" name="party_id" value="{{ $party->getKey() }}">
        @else<section class="card mb-4"><div class="grid gap-3 sm:grid-cols-2"><x-form.text name="name" :label="__('event_bookings.fields.name')" :value="$name" maxlength="100" required /><x-form.mobile name="mobile" :label="__('event_bookings.fields.mobile')" :value="$mobile" /></div>
            @if ($errors->has('same_person') || old('same_person'))<div class="mt-2"><x-form.checkbox name="same_person" :label="__('event_bookings.form.same')" /></div>@endif</section>@endif
        <section class="card mb-4"><h2 class="mb-2 font-semibold">{{ __('event_bookings.form.event') }}</h2>@include('event_bookings::partials.event')</section>
        <section class="card mb-4"><h2 class="mb-2 font-semibold">{{ __('event_bookings.form.what') }}</h2>
            @if ($see && $own)<div class="mb-3"><x-form.number name="hall_rate" :label="__('event_bookings.fields.hall_rate')" :help="__('event_bookings.form.rate_help')" /></div>@endif
            @include('event_bookings::partials.rows')
            @include('event_bookings::partials.discount')</section>
        @if ($take)<section class="card mb-4"><h2 class="mb-2 font-semibold">{{ __('event_bookings.form.money') }}</h2>
            <div class="grid grid-cols-2 gap-3"><x-form.number name="paid" :label="__('event_bookings.fields.paid')" /><x-form.select name="account_id" :label="__('event_bookings.fields.account_id')" :options="$accounts" :value="$cash" /></div>
            <p class="help">{{ __('event_bookings.form.money_help') }}</p>@if ($see && $rules)<ul class="mt-2 list-disc pl-5 text-sm text-gray-700">@foreach ($rules as $rule)<li>{{ $rule }}</li>@endforeach</ul>@endif</section>@endif
        <section class="card mb-4"><h2 class="font-semibold">{{ __('event_bookings.form.hold') }}</h2><x-form.checkbox name="hold" :label="__('event_bookings.fields.hold')" />
            <div class="mt-2 max-w-xs"><x-form.date name="held_until" :label="__('event_bookings.fields.held_until')" /></div><p class="help">{{ __('event_bookings.form.hold_help') }}</p></section>
        <button type="submit" class="btn-primary w-full !py-3 sm:w-auto">{{ __('event_bookings.form.save') }}</button>
    </form>
</x-layouts.panel>
