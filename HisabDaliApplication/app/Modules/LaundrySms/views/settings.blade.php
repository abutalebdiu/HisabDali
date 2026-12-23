{{-- M43.06 The SMS switch with what it costs at most, the days of the reminders, the words (/panel/laundry_sms/settings). Needs $business, $set, $cost, $used, $empty, $locale. Added by hand (batch 27). --}}
@php use App\Modules\LaundrySms\Support\ReadyWords; use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('laundry_sms.settings.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('laundry_sms.settings.title') }}</h1>
    @include('laundry_sms::partials.nav', ['at' => 'settings'])
    <form method="POST" action="{{ route('panel.laundry_sms.settings.save') }}" class="grid max-w-3xl gap-4" novalidate>@csrf @method('PUT')
        <section class="card">
            <p class="text-sm text-gray-600">{{ __('laundry_sms.settings.help') }}</p>
            @if ($empty && (int) $set['sms'] === 1)<p class="mt-2 text-sm font-medium text-rose-700" role="alert">{{ __('laundry_sms.empty_sms') }}</p>@endif
            <p class="mt-3 text-sm font-medium">{{ __('laundry_sms.settings.cost', ['messages' => Display::number($cost['messages']), 'month' => Display::number($cost['month']), 'parts' => Display::number($cost['parts'])]) }}</p>
            <p class="text-sm text-gray-600">{{ __('laundry_sms.settings.balance', ['n' => Display::number($cost['balance'])]) }} @if (Access::allows('core.notification.sms.view'))<a href="{{ route('panel.sms.balance') }}" class="underline">{{ __('laundry_sms.settings.buy') }}</a>@endif</p>
            <p class="text-sm text-gray-600">{{ __('laundry_sms.settings.used', ['day' => Display::number($used['day']), 'month' => Display::number($used['month'])]) }}</p>
            <x-form.checkbox name="sms" id="sms_switch" :label="__('laundry_sms.settings.switch')" :checked="(int) $set['sms'] === 1" />
            <div class="mt-3 grid grid-cols-2 gap-3"><x-form.number name="sms_day" :label="__('laundry_sms.fields.sms_day')" :value="$set['sms_day']" :decimals="0" required /><x-form.number name="sms_month" :label="__('laundry_sms.fields.sms_month')" :value="$set['sms_month']" :decimals="0" required /></div>
        </section>
        <section class="card"><h2 class="font-semibold">{{ __('laundry_sms.settings.days_title') }}</h2><p class="help">{{ __('laundry_sms.settings.days_help') }}</p>
            <div class="mt-2 grid grid-cols-2 gap-3"><x-form.number name="first_days" :label="__('laundry_sms.fields.first_days')" :value="$set['first_days']" :decimals="0" /><x-form.number name="second_days" :label="__('laundry_sms.fields.second_days')" :value="$set['second_days']" :decimals="0" /></div></section>
        <section class="card"><h2 class="font-semibold">{{ __('laundry_sms.settings.words_title') }}</h2>
            <p class="help">{{ __('laundry_sms.settings.words_help') }} {{ __('laundry_sms.settings.words_locale', ['locale' => __('laundry_sms.settings.locale.'.$locale)]) }}</p>
            <p class="mt-1 text-xs text-gray-600">@foreach (ReadyWords::FIELDS as $word)<span class="mr-2 inline-block"><code>{{ '{'.$word.'}' }}</code> {{ __('laundry_sms.words.'.$word) }}</span>@endforeach</p>
            @foreach (ReadyWords::TEXTS as $which)
                <fieldset class="mt-4 border-t border-gray-100 pt-3"><legend class="float-left w-full font-medium">{{ __('laundry_sms.settings.which.'.$which) }}</legend>
                    @foreach (['bn', 'en'] as $one)<div class="clear-both pt-2"><x-form.textarea :name="$which.'_'.$one" :label="__('laundry_sms.fields.'.$which.'_'.$one)" :value="ReadyWords::template($business, $which, $one)" maxlength="400" rows="2" /></div>@endforeach
                    @php $parts = ReadyWords::mostParts($business, ReadyWords::template($business, $which, $locale), $locale); @endphp
                    <p class="mt-2 rounded-lg bg-gray-50 px-3 py-2 text-sm"><span class="text-gray-600">{{ __('laundry_sms.settings.sample') }}</span> {{ ReadyWords::sample($business, $which, $locale) }}</p>
                    <p class="help">{{ trans_choice('laundry_sms.settings.parts', $parts, ['n' => Display::number($parts)]) }}</p></fieldset>
            @endforeach
        </section>
        <div><button type="submit" class="btn-primary">{{ __('laundry_sms.settings.save') }}</button></div>
    </form>
</x-layouts.panel>
