{{--
    M42.06 When customers are reminded and the SMS switch with what a month
    can cost at most (/panel/salon_reminders/rules). Needs $rules, $set, $cost
    (ReminderSms::cost), $used, $empty. Added by hand (batch 26).
--}}
@php use App\Modules\SalonReminders\Models\SalonReminderRule; use App\Modules\SalonReminders\Support\ReminderRules; use App\Modules\SalonReminders\Support\ReminderSettings; use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('salon_reminders.rules.title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('salon_reminders.rules.title') }}</h1>
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('salon_reminders.rules.intro') }}</p>
    @include('salon_reminders::partials.nav', ['at' => 'rules'])

    <ul class="grid max-w-4xl gap-3">
        @foreach ($rules as $rule)
            <li class="card !p-4 sm:flex sm:items-center sm:justify-between sm:gap-4">
                <div class="min-w-0"><p class="font-medium">{{ ReminderRules::label($rule) }} <span @class(['ml-1 rounded-full px-2 py-0.5 text-xs', 'bg-emerald-100 text-emerald-800' => $rule->is_on, 'bg-gray-100 text-gray-600' => ! $rule->is_on])>{{ __('salon_reminders.rules.'.($rule->is_on ? 'on' : 'off')) }}</span></p>
                    <p class="text-xs text-gray-600">{{ __('salon_reminders.rule_help.'.$rule->kind) }} @if ($rule->is_on){{ __('salon_reminders.rules.'.($rule->by_sms ? 'with_sms' : 'without_sms')) }}@endif</p></div>
                <div class="mt-3 flex shrink-0 items-center gap-2 sm:mt-0">
                    <form method="POST" action="{{ route('panel.salon_reminders.rules.turn', $rule->ref()) }}">@csrf<button type="submit" name="on" value="{{ $rule->is_on ? 0 : 1 }}" class="{{ $rule->is_on ? 'btn-secondary' : 'btn-primary' }}">{{ __('salon_reminders.rules.'.($rule->is_on ? 'turn_off' : 'turn_on')) }}</button></form>
                    <a href="{{ route('panel.salon_reminders.rules.edit', $rule->ref()) }}" class="btn-link">{{ __('salon_reminders.rules.edit') }}</a>
                </div>
            </li>
        @endforeach
    </ul>
    <a href="{{ route('panel.salon_reminders.rules.create') }}" class="btn-secondary mt-3">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4']) {{ __('salon_reminders.rules.add') }}</a>

    <form id="sms" method="POST" action="{{ route('panel.salon_reminders.sms') }}" class="card mt-6 max-w-4xl" aria-labelledby="sms-title" novalidate>
        @csrf @method('PUT')
        <h2 id="sms-title" class="font-semibold">{{ __('salon_reminders.sms.title') }}</h2>
        <p class="mt-1 text-sm text-gray-600">{{ __('salon_reminders.sms.help', ['gap' => Display::number((int) ReminderSettings::get('gap_days'))]) }}</p>
        @if ($empty && (int) $set['sms'] === 1)<p class="mt-2 text-sm font-medium text-rose-700" role="alert">{{ __('salon_reminders.empty_sms') }}</p>@endif
        <p class="mt-3 text-sm font-medium">{{ __('salon_reminders.sms.cost', ['messages' => Display::number($cost['messages']), 'month' => Display::number($cost['month']), 'parts' => Display::number($cost['parts'])]) }}</p>
        <p class="text-sm text-gray-600">{{ __('salon_reminders.sms.balance', ['n' => Display::number($cost['balance'])]) }} @if (Access::allows('core.notification.sms.view'))<a href="{{ route('panel.sms.balance') }}" class="underline">{{ __('salon_reminders.sms.buy') }}</a>@endif</p>
        <p class="text-sm text-gray-600">{{ __('salon_reminders.sms.used', ['day' => Display::number($used['day']), 'month' => Display::number($used['month'])]) }}</p>
        <x-form.checkbox name="sms" id="sms_switch" :label="__('salon_reminders.sms.switch')" :checked="(int) $set['sms'] === 1" />
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <x-form.number name="sms_day" :label="__('salon_reminders.fields.sms_day')" :value="$set['sms_day']" :decimals="0" required />
            <x-form.number name="sms_month" :label="__('salon_reminders.fields.sms_month')" :value="$set['sms_month']" :decimals="0" required />
        </div>
        <button type="submit" class="btn-primary mt-4">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
