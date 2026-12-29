{{-- M78.03 The SMS before a vaccine day: the switch, what it costs at most, days and limits (/panel/vet_sms). Needs $set, $cost, $used, $empty, $sample. Added by hand (batch 45). --}}
@php use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('vet_sms.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('vet_sms.title') }}</h1>
    @include('vet_vaccines::partials.nav', ['at' => 'sms'])
    <form method="POST" action="{{ route('panel.vet_sms.settings.save') }}" class="card max-w-3xl space-y-4" novalidate>@csrf @method('PUT')
        <p class="text-sm text-gray-600">{{ __('vet_sms.help') }}</p>
        @if ($empty && $set['sms'] === 1)<p class="text-sm font-medium text-rose-700" role="alert">{{ __('vet_sms.empty') }}</p>@endif
        <p class="rounded-lg bg-gray-50 px-3 py-2 text-sm"><span class="text-gray-600">{{ __('vet_sms.sample') }}</span> {{ $sample }}</p>
        <div class="text-sm"><p class="font-medium">{{ __('vet_sms.cost', ['messages' => Display::number($cost['messages']), 'month' => Display::number($cost['month']), 'parts' => Display::number($cost['parts'])]) }}</p>
            <p class="text-gray-600">{{ __('vet_sms.balance', ['n' => Display::number($cost['balance'])]) }} @if (Access::allows('core.notification.sms.view'))<a href="{{ route('panel.sms.balance') }}" class="underline">{{ __('vet_sms.buy') }}</a>@endif {{ __('vet_sms.used', ['day' => Display::number($used['day']), 'month' => Display::number($used['month'])]) }}</p></div>
        <x-form.checkbox name="sms" id="sms_switch" :label="__('vet_sms.switch')" :checked="$set['sms'] === 1" />
        <div class="grid gap-3 sm:grid-cols-3"><x-form.number name="before" :label="__('vet_sms.fields.before')" :value="$set['before']" :decimals="0" required /><x-form.number name="sms_day" :label="__('vet_sms.fields.sms_day')" :value="$set['sms_day']" :decimals="0" required /><x-form.number name="sms_month" :label="__('vet_sms.fields.sms_month')" :value="$set['sms_month']" :decimals="0" required /></div>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
