{{-- M79.06 The owner's rules about advances (/panel/staff_advances/settings). Needs $settings. Added by hand (batch 19). --}}
<x-layouts.panel :title="__('staff_advances.settings.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('staff_advances.settings.title') }}</h1>
    <p class="mb-3 mt-1 text-sm text-gray-600">{{ __('staff_advances.settings.intro') }}</p>
    @include('hr::partials.nav', ['at' => 'staff_advances'])
    @allowed('hr.salary.view')@include('staff_money::partials.links', ['at' => 'staff_advances.settings.title'])@endallowed
    <form method="POST" action="{{ route('panel.staff_advances.settings.save') }}" class="card max-w-3xl space-y-4" novalidate>
        @csrf @method('PUT')
        <x-form.checkbox name="self_ask" :label="__('staff_advances.settings.fields.self_ask')" :checked="(bool) $settings['self_ask']" :help="__('staff_advances.settings.help.self_ask')" />
        <x-form.number name="limit_percent" :label="__('staff_advances.settings.fields.limit_percent')" :value="$settings['limit_percent']" :decimals="0" :help="__('staff_advances.settings.help.limit_percent')" required />
        <x-form.select name="over" :label="__('staff_advances.settings.fields.over')" :options="__('staff_advances.settings.over')" :value="$settings['over']" required />
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
