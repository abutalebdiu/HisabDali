{{-- M74.03 A lesson outside the timetable: batch, day and time, then the page of the attendance. Written by hand (batch 44). Needs $batches (group id => name), $today. --}}
<x-layouts.panel :title="__('edu_days.nav.extra')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('edu_days.nav.extra') }}</h1>
    <p class="mb-3 max-w-2xl text-sm text-gray-600">{{ __('edu_days.extra_help') }}</p>
    @include('edu_days::partials.nav', ['at' => 'extra'])
    @if ($batches === [])<p class="card max-w-2xl text-gray-600">{{ __('edu_days.none_batches') }}</p>
    @else<form method="GET" action="{{ route('panel.coaching_days.extra') }}" class="card max-w-md space-y-4" novalidate>
        <x-form.select name="group" :label="__('edu_days.fields.group')" :options="$batches" :value="array_key_first($batches)" required />
        <x-form.date name="day" :label="__('edu_days.fields.day')" :value="$today" required />
        <div class="grid grid-cols-2 gap-3">@foreach (['from', 'until'] as $f)<div><label for="{{ $f }}" class="label">{{ __('edu_days.fields.'.$f) }} <span class="text-red-600">*</span></label><input type="time" id="{{ $f }}" name="{{ $f }}" value="{{ is_string(old($f)) ? old($f) : '' }}" class="input" required></div>@endforeach</div>
        @error('until')<p class="error" role="alert">{{ $message }}</p>@enderror
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('edu_days.buttons.next') }}</button></form>@endif
</x-layouts.panel>
