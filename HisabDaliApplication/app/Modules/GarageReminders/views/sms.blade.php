{{-- M84.05 SMS of a garage (/panel/garage_sms): two switches, what they cost at most, the limits the owner types, the words. Needs $business, $set, $cost, $used, $empty, $locale. Added by hand (batch 47). --}}
@php use App\Modules\GarageReminders\Support\SmsRules; use App\Modules\GarageReminders\Support\SmsWords; use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('garage_sms.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('garage_sms.title') }}</h1>
    @include('garage_reminders::partials.nav', ['at' => 'sms'])
    <form method="POST" action="{{ route('panel.garage_sms.settings.save') }}" class="grid max-w-3xl gap-4" novalidate>@csrf @method('PUT')
        <section class="card space-y-3">
            <p class="text-sm text-gray-600">{{ __('garage_sms.help') }}</p>
            @if ($empty && SmsRules::on($business))<p class="text-sm font-medium text-rose-700" role="alert">{{ __('garage_sms.empty') }}</p>@endif
            @foreach (SmsRules::SWITCHES as $one)<x-form.checkbox :name="$one" :id="$one.'_switch'" :label="__('garage_sms.switches.'.$one)" :checked="$set[$one] === 1" :help="__('garage_sms.switch_help.'.$one)" />@endforeach
            <div class="grid gap-3 sm:grid-cols-3"><x-form.number name="before" :label="__('garage_sms.fields.before')" :value="$set['before']" :decimals="0" /><x-form.number name="sms_day" :label="__('garage_sms.fields.sms_day')" :value="$set['sms_day']" :decimals="0" /><x-form.number name="sms_month" :label="__('garage_sms.fields.sms_month')" :value="$set['sms_month']" :decimals="0" /></div>
            <p class="help">{{ __('garage_sms.limits') }}</p>
            <div class="text-sm"><p class="font-medium">{{ $cost['month'] === null ? __('garage_sms.cost_open', ['parts' => Display::number($cost['parts'])]) : __('garage_sms.cost', ['messages' => Display::number($cost['messages']), 'month' => Display::number($cost['month']), 'parts' => Display::number($cost['parts'])]) }}</p>
                <p class="text-gray-600">{{ __('garage_sms.balance', ['n' => Display::number($cost['balance'])]) }} @if (Access::allows('core.notification.sms.view'))<a href="{{ route('panel.sms.balance') }}" class="underline">{{ __('garage_sms.buy') }}</a>@endif {{ __('garage_sms.used', ['day' => Display::number($used['day']), 'month' => Display::number($used['month'])]) }}</p></div>
        </section>
        @foreach (SmsRules::SWITCHES as $kind)
            <section class="card"><h2 class="font-semibold">{{ __('garage_sms.words_title.'.$kind) }}</h2>
                @if ($loop->first)<p class="help">{{ __('garage_sms.words_help') }} {{ __('garage_sms.words_locale', ['locale' => __('garage_sms.locale.'.$locale)]) }}</p>@endif
                <p class="mt-1 text-xs text-gray-600">@foreach (SmsWords::FIELDS[$kind] as $word)<span class="mr-2 inline-block"><code>{{ '{'.$word.'}' }}</code> {{ __('garage_sms.words.'.$word) }}</span>@endforeach</p>
                @foreach (['bn', 'en'] as $one)<div class="pt-2"><x-form.textarea :name="$kind.'_'.$one" :label="__('garage_sms.fields.'.$kind.'_'.$one)" :value="SmsWords::template($business, $kind, $one)" maxlength="400" rows="2" /></div>@endforeach
                <p class="mt-2 rounded-lg bg-gray-50 px-3 py-2 text-sm"><span class="text-gray-600">{{ __('garage_sms.sample') }}</span> {{ SmsWords::sample($business, $kind, $locale) }}</p>
                <p class="help">{{ __('garage_sms.length', ['n' => Display::number(SmsWords::mostParts($business, SmsWords::template($business, $kind, $locale), $locale))]) }}</p>
            </section>
        @endforeach
        <div><button type="submit" class="btn-primary">{{ __('ui.save') }}</button></div>
    </form>
</x-layouts.panel>
