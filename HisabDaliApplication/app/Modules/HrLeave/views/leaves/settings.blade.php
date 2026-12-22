{{-- M79.03 The owner's rules about leave (/panel/hr_leave/settings). Needs $settings, $kinds. Added by hand (batch 19). --}}
<x-layouts.panel :title="__('hr_leave.settings.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('hr_leave.settings.title') }}</h1>
    <p class="mb-3 mt-1 text-sm text-gray-600">{{ __('hr_leave.settings.intro') }}</p>
    @include('hr::partials.nav', ['at' => 'leave'])
    @include('hr_leave::partials.links', ['at' => 'settings.title'])
    <div class="grid max-w-5xl gap-4 lg:grid-cols-2">
        <form method="POST" action="{{ route('panel.hr_leave.settings.save') }}" class="card space-y-4" novalidate>
            @csrf @method('PUT')
            <x-form.checkbox name="self_request" :label="__('hr_leave.settings.fields.self_request')" :checked="(bool) $settings['self_request']" :help="__('hr_leave.settings.help.self_request')" />
            <x-form.select name="over" :label="__('hr_leave.settings.fields.over')" :options="__('hr_leave.settings.over')" :value="$settings['over']" :help="__('hr_leave.settings.help.over')" required />
            <x-form.select name="unnamed_paid" :label="__('hr_leave.settings.fields.unnamed_paid')" :options="__('hr_leave.settings.unnamed_paid')" :value="$settings['unnamed_paid']" :help="__('hr_leave.settings.help.unnamed_paid')" required />
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
        </form>
        <section class="card" aria-labelledby="kinds-title"><h2 id="kinds-title" class="font-semibold">{{ __('hr_leave.settings.kinds') }}</h2>
            <ul class="mt-2 space-y-1 text-sm">@foreach ($kinds as $kind)<li><a href="{{ route('panel.hr_leave_kinds.show', $kind) }}" class="btn-link !px-0">{{ $kind->name }}</a> · {{ __('hr_leave.show.'.($kind->paid ? 'paid' : 'unpaid')) }}@if ($kind->days_a_year) · {{ __('hr_leave.days', ['count' => \App\Support\Display::number($kind->days_a_year)]) }}@endif @unless ($kind->active)<span class="text-gray-500">({{ __('hr_leave_kinds.off') }})</span>@endunless</li>@endforeach</ul>
            <a href="{{ route('panel.hr_leave_kinds.index') }}" class="btn-secondary mt-3">{{ __('hr_leave.settings.change') }}</a>
            <p class="help">{{ __('hr_leave.starting') }}</p>
        </section>
    </div>
</x-layouts.panel>
