{{-- M68.01 Days shut, events outside at once, and the notice. Needs $set, $shut (day => words, from today). Added by hand (batch 40). --}}
@php use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable; @endphp
<x-layouts.panel :title="__('event_bookings.settings.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('event_bookings.settings.title') }}</h1>
    @include('event_bookings::partials.nav', ['at' => 'settings'])
    @if (Access::allowsAll(['service.events.money.view', 'service.events.money.manage']))<p class="mb-3"><a href="{{ route('panel.event_money.rules') }}" class="btn-link !px-0">{{ __('event_bookings.settings.rules') }} →</a></p>@endif
    <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ __('event_bookings.settings.shut') }}</h2><p class="help">{{ __('event_bookings.settings.shut_help') }}</p>
        @if ($shut === [])<p class="mt-2 text-sm text-gray-600">{{ __('event_bookings.settings.shut_none') }}</p>
        @else<ul class="mt-2 divide-y divide-gray-100">@foreach ($shut as $day => $words)<li class="flex items-center justify-between gap-3 py-2"><span>{{ Display::date(CarbonImmutable::parse($day)) }} · {{ $words }}</span><form method="POST" action="{{ route('panel.event_bookings.shut') }}">@csrf<input type="hidden" name="day" value="{{ $day }}"><input type="hidden" name="open" value="1"><button type="submit" class="btn-link">{{ __('event_bookings.settings.open') }}</button></form></li>@endforeach</ul>@endif
        <form method="POST" action="{{ route('panel.event_bookings.shut') }}" class="mt-3 grid gap-3 sm:grid-cols-[1fr_2fr_auto] sm:items-end" novalidate>@csrf<x-form.date name="day" :label="__('event_bookings.fields.day')" /><x-form.text name="words" :label="__('event_bookings.fields.words')" maxlength="80" /><button type="submit" class="btn-secondary">{{ __('event_bookings.settings.shut_add') }}</button></form></section>
    <form method="POST" action="{{ route('panel.event_bookings.settings.save') }}" class="card max-w-2xl space-y-3" novalidate>@csrf @method('PUT')
        <x-form.number name="outside_most" :label="__('event_bookings.fields.outside_most')" :value="$set['outside_most']" :decimals="0" :help="__('event_bookings.settings.outside_help')" />
        <x-form.number name="remind_days" :label="__('event_bookings.fields.remind_days')" :value="$set['remind_days']" :decimals="0" :help="__('event_bookings.settings.remind_help')" />
        <button type="submit" class="btn-primary">{{ __('event_bookings.settings.save') }}</button></form>
</x-layouts.panel>
