{{--
    M69.02 A new booking (/panel/hotel_stays/create?from=…&nights=…&people=…&room=…&party=…):
    days and people, who, which rooms; works without a script. Needs what
    HotelStayController::create gives. Added by hand (batch 41).
--}}
@php use App\Support\Display; use Carbon\CarbonImmutable; @endphp
<x-layouts.panel :title="__('hotel_stays.new')">
    <a href="{{ $asked['desk'] && Route::has('panel.hotel_desk.index') ? route('panel.hotel_desk.index') : route('panel.hotel_stays.index') }}" class="btn-link !px-0">← {{ $asked['desk'] ? __('hotel_stays.nav.desk') : __('hotel_stays.nav.calendar') }}</a>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('hotel_stays.'.($asked['desk'] ? 'new_desk' : 'new')) }}</h1>
    <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('hotel_stays.form.days') }}</h2>
        <form method="GET" action="{{ route('panel.hotel_stays.create') }}" class="mt-2 grid grid-cols-2 items-end gap-3 sm:grid-cols-4">@foreach (array_filter(['room' => $asked['room'], 'desk' => $asked['desk'] ? 1 : null, 'party' => $party?->getKey(), 'q' => $words]) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            <div class="col-span-2 sm:col-span-1"><label for="ask_from" class="label">{{ __('hotel_stays.fields.arrive_on') }}</label><input type="date" id="ask_from" name="from" value="{{ $asked['from'] }}" class="input" required></div>
            <div><label for="ask_nights" class="label">{{ __('hotel_stays.fields.nights') }}</label><input type="text" inputmode="numeric" id="ask_nights" name="nights" value="{{ Display::digits((string) $asked['nights']) }}" maxlength="3" class="input" autocomplete="off" required></div>
            <div><label for="ask_people" class="label">{{ __('hotel_stays.fields.people') }}</label><input type="text" inputmode="numeric" id="ask_people" name="people" value="{{ Display::digits((string) ($asked['people'] ?? 1)) }}" maxlength="4" class="input" autocomplete="off"></div>
            <button type="submit" class="btn-secondary col-span-2 sm:col-span-1">{{ __('hotel_stays.form.look') }}</button></form>
        <p class="mt-2 text-sm text-gray-700">{{ __('hotel_stays.free.answer', ['from' => Display::date(CarbonImmutable::parse($asked['from'])), 'to' => Display::date(CarbonImmutable::parse($asked['leave'])), 'n' => Display::number($asked['nights'])]) }}</p></section>
    <section class="card mb-4 max-w-3xl"><h2 class="mb-2 font-semibold">{{ __('hotel_stays.form.who') }}</h2>
        @if ($party)<p class="font-medium">{{ $party->name }} <a href="{{ route('panel.hotel_stays.create', $keep) }}" class="ml-2 text-sm font-normal underline">{{ __('hotel_stays.form.other') }}</a></p>
        @else<form method="GET" action="{{ route('panel.hotel_stays.create') }}" class="flex items-end gap-2" role="search">@foreach ($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach<div class="min-w-0 flex-1"><label for="find_q" class="label">{{ __('hotel_stays.form.find') }}</label><input type="search" id="find_q" name="q" value="{{ $words }}" maxlength="60" class="input"></div><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
            @if ($found === [])<p class="mt-2 text-sm text-gray-600">{{ __('hotel_stays.form.nobody') }}</p>
            @elseif ($found)<ul class="mt-2 divide-y divide-gray-100 rounded-lg border border-gray-200">@foreach ($found as $id => $label)<li><a href="{{ route('panel.hotel_stays.create', $keep + ['party' => $id]) }}" class="block px-3 py-3 hover:bg-gray-50">{{ $label }}</a></li>@endforeach</ul>@endif @endif
    </section>
    <form method="POST" action="{{ route('panel.hotel_stays.store') }}" class="max-w-3xl" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ $key }}"><input type="hidden" name="arrive_on" value="{{ $asked['from'] }}"><input type="hidden" name="nights" value="{{ $asked['nights'] }}">@if ($asked['desk'])<input type="hidden" name="desk" value="1">@endif
        @foreach (['arrive_on', 'nights', 'leave_on', 'party_id'] as $f)@error($f)<p class="alert-error" role="alert">{{ $message }}</p>@enderror @endforeach
        @if ($party)<input type="hidden" name="party_id" value="{{ $party->getKey() }}">
        @else<section class="card mb-4"><div class="grid gap-3 sm:grid-cols-2"><x-form.text name="name" :label="__('hotel_stays.fields.name')" :value="$name" maxlength="100" required /><x-form.mobile name="mobile" :label="__('hotel_stays.fields.mobile')" :value="$mobile" /></div>
            @if ($errors->has('same_person') || old('same_person'))<div class="mt-2"><x-form.checkbox name="same_person" :label="__('hotel_stays.form.same')" /></div>@endif</section>@endif
        <section class="card mb-4"><h2 class="font-semibold">{{ __('hotel_stays.form.rooms') }}</h2>@error('rooms')<p class="error" role="alert">{{ $message }}</p>@enderror
            @if ($types->isEmpty())<p class="mt-1 text-rose-700">{{ __('hotel_stays.free.none') }}</p>@else @include('hotel_stays::partials.rooms', ['picked' => array_filter([$asked['room']])])@endif</section>
        <section class="card mb-4">@include('hotel_stays::partials.about', ['people' => $asked['people'] ?? 1])</section>
        <button type="submit" class="btn-primary w-full !py-3 sm:w-auto">{{ __('hotel_stays.form.'.($asked['desk'] ? 'save_desk' : 'save')) }}</button>
    </form>
</x-layouts.panel>
