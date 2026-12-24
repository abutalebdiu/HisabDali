{{-- M49.02 Weeks or months without a collection, for everybody or a group (/panel/coop_savings/holiday). Needs $groups, $today. Added by hand (batch 30). --}}
<x-layouts.panel :title="__('coop_savings.holiday.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('coop_savings.holiday.title') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('coop_savings.holiday.help') }}</p>
    @include('coop_savings::partials.nav')
    <form method="POST" action="{{ route('panel.coop_savings.holiday.store') }}" class="card grid max-w-xl gap-3 sm:grid-cols-2" novalidate>@csrf
        <x-form.date name="from" :label="__('coop_savings.holiday.from')" :value="$today" required /><x-form.date name="until" :label="__('coop_savings.holiday.until')" :value="$today" required />
        @if ($groups !== [])<div class="sm:col-span-2"><x-form.select name="group" :label="__('coop_savings.holiday.group')" :options="$groups" /></div>@endif
        <div class="sm:col-span-2"><x-form.text name="why" :label="__('coop_savings.fields.why')" :help="__('coop_savings.holiday.why_help')" maxlength="120" /></div>
        <div class="flex flex-wrap gap-2 sm:col-span-2"><button type="submit" class="btn-primary">{{ __('coop_savings.buttons.holiday') }}</button><button type="submit" name="back" value="1" class="btn-secondary">{{ __('coop_savings.buttons.holiday_back') }}</button></div>
    </form>
</x-layouts.panel>
