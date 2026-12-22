{{-- M38 The owner's rules about the daily deposit, and the SMS with its cost (/panel/daily_deposits/settings). Needs $settings, $example (DepositSms::example), $drivers. Added by hand (batch 21). --}}
@php use App\Modules\DailyDeposits\Support\DailySettings; use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('daily_deposits.settings.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('daily_deposits.settings.title') }}</h1>
    @include('daily_deposits::partials.nav', ['at' => 'settings'])
    <form method="POST" action="{{ route('panel.daily_deposits.settings.save') }}" class="max-w-3xl space-y-4" novalidate>
        @csrf @method('PUT')
        <section class="card grid gap-4 sm:grid-cols-2">
            <x-form.number name="back_days" :label="__('daily_deposits.settings.fields.back_days')" :value="$settings['back_days']" :help="__('daily_deposits.settings.back_days_help', ['max' => Display::number((int) DailySettings::get('back_days_max'))])" :decimals="0" required />
            <x-form.select name="paper" :label="__('daily_deposits.settings.fields.paper')" :options="__('daily_deposits.papers')" :value="$settings['paper']" required />
        </section>
        <section class="card" aria-labelledby="sms-title">
            <h2 id="sms-title" class="font-semibold">{{ __('daily_deposits.settings.sms_title') }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ __('daily_deposits.settings.sms_help') }}</p>
            <p class="mt-3 text-xs text-gray-500">{{ __('daily_deposits.settings.example') }}</p>
            <p class="rounded-lg bg-gray-50 px-3 py-2 text-sm">{{ $example['text'] }}</p>
            <p class="mt-2 text-sm font-medium">{{ __('daily_deposits.settings.cost', ['segments' => Display::number($example['segments'])]) }}@if ($drivers > 0) {{ __('daily_deposits.settings.cost_day', ['drivers' => Display::number($drivers), 'count' => Display::number($drivers * $example['segments'])]) }}@endif</p>
            <p @class(['text-sm', 'text-rose-700' => $example['balance'] < $example['segments'], 'text-gray-600' => $example['balance'] >= $example['segments']])>{{ __('daily_deposits.settings.balance', ['count' => Display::number($example['balance'])]) }} @if (Access::allows('core.notification.sms.view'))<a href="{{ route('panel.sms.balance') }}" class="underline">{{ __('daily_deposits.settings.buy') }}</a>@endif</p>
            <x-form.checkbox name="sms" :label="__('daily_deposits.settings.fields.sms')" :checked="(bool) $settings['sms']" />
        </section>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
