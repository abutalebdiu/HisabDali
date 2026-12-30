{{-- M81.16 The top of every page of one office: its name, the ways to its other pages this person may open, and what was done or refused. Needs $office, $me and $here (a key of service_offices.nav). Added by hand (batch 48). --}}
@php
    $money = $me->may('pay') || $me->may('manage');
    $ways = array_filter(['show' => route('account.service_offices.show', $office), 'bookings' => route('account.service_offices.bookings.index', $office), 'bills' => $money ? route('account.service_offices.bills', $office) : null, 'places' => route('account.service_offices.places.index', $office),
        'people' => $me->may('manage') ? route('account.service_offices.people.index', $office) : null, 'edit' => $me->may('manage') ? route('account.service_offices.edit', $office) : null]);
@endphp
<nav class="text-sm text-gray-500"><a href="{{ route('account.service_offices.index') }}" class="hover:text-teal-700">← {{ __('service_offices.back') }}</a></nav>
<h1 class="mt-2 flex flex-wrap items-center gap-2 text-2xl font-bold text-gray-900">{{ $office->name }} @if ($office->isChecked())@include('service_offices::partials.mark')@endif</h1>
<nav class="mt-3 flex flex-wrap gap-2" aria-label="{{ __('service_offices.title') }}">
    @foreach ($ways as $key => $href)
        <a href="{{ $href }}" @class(['inline-flex min-h-10 items-center rounded-full border px-4 text-sm', 'border-teal-600 bg-teal-50 font-semibold text-teal-900' => $here === $key, 'border-gray-300 bg-white text-gray-700 hover:border-teal-400' => $here !== $key]) @if ($here === $key) aria-current="page" @endif>{{ __('service_offices.nav.'.$key) }}</a>
    @endforeach
</nav>
@if ($office->state === 'paused')<p class="mt-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('service_offices.show.paused', ['why' => $office->state_why]) }}</p>@endif
@if ($office->state === 'closed')<p class="mt-4 rounded-xl bg-gray-100 px-4 py-3 text-sm text-gray-800">{{ __('service_offices.show.closed') }}</p>@endif
@include('service_offices::partials.said')
