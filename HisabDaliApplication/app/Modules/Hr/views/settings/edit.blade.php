{{-- M79.02 The owner's rules for attendance (/panel/hr_settings). Needs $settings, $shifts, $holidays. Added by hand (batch 18). --}}
@php use App\Modules\Hr\Support\HrSettings; use App\Support\Display; @endphp
<x-layouts.panel :title="__('hr_attendance.settings.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('hr_attendance.settings.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('hr_attendance.settings.intro') }}</p>
    @include('hr::partials.nav', ['at' => 'settings'])
    <form method="POST" action="{{ route('panel.hr_settings.update') }}" class="max-w-4xl space-y-4" novalidate>
        @csrf
        @method('PUT')
        <section class="card">
            <x-form.checkboxes name="weekly_off" :label="__('hr_attendance.settings.fields.weekly_off')" :options="collect(HrSettings::WEEK)->mapWithKeys(fn ($d) => [$d => __('hr_attendance.week.'.$d)])->all()" :value="$settings['weekly_off']" :help="__('hr_attendance.settings.help.weekly_off')" />
        </section>
        <section class="card grid gap-4 sm:grid-cols-2">
            @foreach (['edit_days', 'half_late_minutes', 'half_work_percent', 'over_after'] as $key)
                <x-form.number :name="$key" :label="__('hr_attendance.settings.fields.'.$key)" :value="$settings[$key]" :help="__('hr_attendance.settings.help.'.$key)" :decimals="0" required />
            @endforeach
        </section>
        <section class="card">
            <h2 class="font-semibold">{{ __('hr_attendance.settings.own') }}</h2>
            <x-form.checkbox name="self_check" :label="__('hr_attendance.settings.fields.self_check')" :checked="(bool) $settings['self_check']" :help="__('hr_attendance.settings.help.self_check')" />
            <x-form.checkbox name="self_code" :label="__('hr_attendance.settings.fields.self_code')" :checked="(bool) $settings['self_code']" :help="__('hr_attendance.settings.help.self_code')" />
        </section>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
    <div class="mt-6 grid max-w-4xl gap-4 sm:grid-cols-2">
        <section class="card text-sm"><h2 class="mb-2 font-semibold">{{ __('hr_shifts.title') }}</h2>
            @forelse ($shifts as $shift)<p>{{ $shift->optionLabel() }}@if ($shift->is_default) · {{ __('hr_shifts.fields.is_default') }}@endif</p>@empty<p class="text-gray-600">{{ __('hr_attendance.settings.no_shift') }}</p>@endforelse
            <a href="{{ route('panel.hr_shifts.index') }}" class="btn-link !px-0">{{ __('hr_attendance.settings.change') }}</a></section>
        <section class="card text-sm"><h2 class="mb-2 font-semibold">{{ __('hr_holidays.title') }}</h2>
            @forelse ($holidays as $holiday)<p>{{ Display::date($holiday->day) }}: {{ $holiday->name }}</p>@empty<p class="text-gray-600">{{ __('hr_attendance.settings.no_holiday') }}</p>@endforelse
            <a href="{{ route('panel.hr_holidays.index') }}" class="btn-link !px-0">{{ __('hr_attendance.settings.change') }}</a></section>
    </div>
</x-layouts.panel>
