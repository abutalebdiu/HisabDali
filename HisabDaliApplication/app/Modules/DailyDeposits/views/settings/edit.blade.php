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
        {{-- Batch 22: M38.03, M38.05, M38.04. --}}
        <section class="card space-y-3" aria-labelledby="notice-title">
            <h2 id="notice-title" class="font-semibold">{{ __('daily_deposits.settings.notice_title') }}</h2>
            <x-form.checkbox name="notice" :label="__('daily_deposits.settings.fields.notice')" :checked="(bool) $settings['notice']" />
            <x-form.number name="notice_hour" :label="__('daily_deposits.settings.fields.notice_hour')" :value="$settings['notice_hour']" :decimals="0" required :help="__('daily_deposits.settings.notice_help')" />
        </section>
        <section class="card space-y-3" aria-labelledby="late-title">
            <h2 id="late-title" class="font-semibold">{{ __('daily_deposits.settings.late_title') }}</h2>
            <x-form.checkbox name="late_ask" :label="__('daily_deposits.settings.fields.late_ask')" :checked="(bool) $settings['late_ask']" />
            <x-form.number name="late_until" :label="__('daily_deposits.settings.fields.late_until')" :value="$settings['late_until']" :decimals="0" required :help="__('daily_deposits.settings.late_help')" />
        </section>
        <section class="card" aria-labelledby="waiver-title">
            <h2 id="waiver-title" class="font-semibold">{{ __('daily_deposits.settings.waiver_title') }}</h2>
            <p class="mb-3 mt-1 text-sm text-gray-600">{{ __('daily_deposits.settings.waiver_help') }}</p>
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach (['waiver_max', 'waiver_month_max'] as $limit)<x-form.number :name="$limit" :label="__('daily_deposits.settings.fields.'.$limit)" :value="$settings[$limit] === null ? null : \App\Modules\DailyDeposits\Controllers\DailyDepositController::short((int) $settings[$limit])" />@endforeach
            </div>
        </section>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
