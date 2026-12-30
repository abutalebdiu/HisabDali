{{--
    M10.05 Owner's dues-reminder settings (SRS R1 Part 7 §7.1 business
    settings, PG-A60): reminder on or off, when (a day of the month, or when
    a due is old), the smallest due, how often, and the month-end
    statement. Written by hand. SMS go at any hour (BR-M10.05-02).
--}}
@php
    use App\Support\Display;
    [$d1, $d2] = \App\Modules\Parties\Support\PartiesSettings::range('reminder_ranges.day_of_month');
@endphp

<x-layouts.panel :title="__('parties.reminder_settings.title')">
    <a href="{{ route('panel.parties.reminders') }}" class="btn-link !px-0">← {{ __('parties.reminder.title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1">{{ __('parties.reminder_settings.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('parties.reminder_settings.intro') }}</p>

    <form method="POST" action="{{ route('panel.parties.reminder_settings_update') }}" class="space-y-4 max-w-2xl">
        @csrf @method('PUT')
        <section class="card space-y-3">
            <h2 class="font-semibold">{{ __('parties.reminder_settings.reminder') }}</h2>
            <x-form.checkbox name="enabled" :label="__('parties.reminder_settings.fields.enabled')" :checked="$reminder['enabled']" :help="__('parties.reminder_settings.help.enabled')" />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.select name="mode" :label="__('parties.reminder_settings.fields.mode')" :value="old('mode', $reminder['mode'])"
                    :options="['aged' => __('parties.reminder_settings.modes.aged'), 'day_of_month' => __('parties.reminder_settings.modes.day_of_month')]" />
                <x-form.number name="day_of_month" :label="__('parties.reminder_settings.fields.day_of_month')" :value="$reminder['day_of_month']" :decimals="0"
                    :help="__('parties.reminder_settings.help.day_of_month', ['min' => Display::number($d1), 'max' => Display::number($d2)])" />
                <x-form.number name="min_age_days" :label="__('parties.reminder_settings.fields.min_age_days')" :value="$reminder['min_age_days']" :decimals="0" :help="__('parties.reminder_settings.help.min_age_days')" />
                <x-form.number name="min_amount" :label="__('parties.reminder_settings.fields.min_amount')" :value="$reminder['min_amount']" :decimals="2" />
                <x-form.number name="repeat_days" :label="__('parties.reminder_settings.fields.repeat_days')" :value="$reminder['repeat_days']" :decimals="0" :help="__('parties.reminder_settings.help.repeat_days')" />
            </div>
        </section>

        <section class="card space-y-3">
            <h2 class="font-semibold">{{ __('parties.reminder_settings.statement') }}</h2>
            <x-form.checkbox name="statement_enabled" :label="__('parties.reminder_settings.fields.statement_enabled')" :checked="$statement['enabled']" :help="__('parties.reminder_settings.help.statement_enabled')" />
            <x-form.select name="statement_channel" :label="__('parties.reminder_settings.fields.statement_channel')" :value="old('statement_channel', $statement['channel'])"
                :options="['sms' => __('parties.reminder_settings.channels.sms'), 'link' => __('parties.reminder_settings.channels.link')]" :help="__('parties.reminder_settings.help.statement_channel', ['sms' => Display::number($parts['sms']), 'link' => Display::number($parts['link']), 'days' => Display::number($linkDays)])" />
        </section>

        <p class="help">{{ __('parties.reminder_settings.help.paid') }}</p>
        <div class="flex gap-2">
            <button class="btn-primary">{{ __('parties.save') }}</button>
            <a href="{{ route('panel.parties.reminders') }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>
</x-layouts.panel>
