{{-- M44.06 The days of the reminders, the SMS switch with what it costs at most, the words (/panel/travel_reminders/settings). Needs $business, $set, $cost, $used, $empty, $locale. Added by hand (batch 28). --}}
@php use App\Modules\TravelReminders\Models\TravelMessage; use App\Modules\TravelReminders\Support\TellWords; use App\Support\Access\Access; use App\Support\Display; $f = fn (string $key) => __('travel_reminders.fields.'.$key); @endphp
<x-layouts.panel :title="__('travel_reminders.settings.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('travel_reminders.settings.title') }}</h1>
    @include('travel_reminders::partials.nav', ['at' => 'settings'])
    <form method="POST" action="{{ route('panel.travel_reminders.settings.save') }}" class="grid max-w-3xl gap-4" novalidate>@csrf @method('PUT')
        <section class="card"><h2 class="font-semibold">{{ __('travel_reminders.settings.app_title') }}</h2><p class="help">{{ __('travel_reminders.settings.app_help') }}</p>
            <x-form.checkbox name="notice" :label="$f('notice')" :checked="(int) $set['notice'] === 1" />
            <div class="mt-3 grid grid-cols-3 gap-3">@foreach (['step_1', 'step_2', 'step_3'] as $key)<x-form.number :name="$key" :label="$f($key)" :value="$set[$key]" :decimals="0" />@endforeach</div>
            <div class="mt-3 max-w-sm"><x-form.number name="ending_days" :label="$f('ending_days')" :value="$set['ending_days']" :decimals="0" /></div></section>
        <section class="card"><h2 class="font-semibold">{{ __('travel_reminders.settings.tell_title') }}</h2><p class="help">{{ __('travel_reminders.settings.tell_help') }}</p>
            <div class="mt-3 grid gap-3 sm:grid-cols-3">@foreach (['departure_days', 'papers_days', 'due_days'] as $key)<x-form.number :name="$key" :label="$f($key)" :value="$set[$key]" :decimals="0" />@endforeach</div>
            <x-form.checkbox name="visa_ours" :label="$f('visa_ours')" :checked="(int) $set['visa_ours'] === 1" :help="__('travel_reminders.settings.visa_help')" /></section>
        <section class="card"><h2 class="font-semibold">{{ __('travel_reminders.settings.sms_title') }}</h2>
            <p class="text-sm text-gray-600">{{ __('travel_reminders.settings.help') }}</p>
            @if ($empty && (int) $set['sms'] === 1)<p class="mt-2 text-sm font-medium text-rose-700" role="alert">{{ __('travel_reminders.empty_sms') }}</p>@endif
            <p class="mt-3 text-sm font-medium">{{ __('travel_reminders.settings.cost', ['messages' => Display::number($cost['messages']), 'month' => Display::number($cost['month']), 'parts' => Display::number($cost['parts'])]) }}</p>
            <p class="text-sm text-gray-600">{{ __('travel_reminders.settings.balance', ['n' => Display::number($cost['balance'])]) }} @if (Access::allows('core.notification.sms.view'))<a href="{{ route('panel.sms.balance') }}" class="underline">{{ __('travel_reminders.settings.buy') }}</a>@endif</p>
            <p class="text-sm text-gray-600">{{ __('travel_reminders.settings.used', ['day' => Display::number($used['day']), 'month' => Display::number($used['month'])]) }}</p>
            <x-form.checkbox name="sms" id="sms_switch" :label="$f('sms')" :checked="(int) $set['sms'] === 1" />
            <div class="mt-3 grid grid-cols-2 gap-3"><x-form.number name="sms_day" :label="$f('sms_day')" :value="$set['sms_day']" :decimals="0" required /><x-form.number name="sms_month" :label="$f('sms_month')" :value="$set['sms_month']" :decimals="0" required /></div></section>
        <section class="card"><h2 class="font-semibold">{{ __('travel_reminders.settings.words_title') }}</h2>
            <p class="help">{{ __('travel_reminders.settings.words_help') }} {{ __('travel_reminders.settings.words_locale', ['locale' => __('travel_reminders.settings.locale.'.$locale)]) }}</p>
            @foreach (TravelMessage::KINDS as $which)
                <fieldset class="mt-4 border-t border-gray-100 pt-3"><legend class="float-left w-full font-medium">{{ __('travel_reminders.settings.which.'.$which) }}</legend>
                    <p class="clear-both text-xs text-gray-600">@foreach (TellWords::fields($which) as $word)<span class="mr-2 inline-block"><code>{{ '{'.$word.'}' }}</code> {{ __('travel_reminders.words.'.$word) }}</span>@endforeach</p>
                    @foreach (['bn', 'en'] as $one)<div class="pt-2"><x-form.textarea :name="$which.'_'.$one" :label="$f($which.'_'.$one)" :value="TellWords::template($business, $which, $one)" maxlength="400" rows="2" /></div>@endforeach
                    @php $parts = TellWords::mostParts($business, TellWords::template($business, $which, $locale), $locale); @endphp
                    <p class="mt-2 rounded-lg bg-gray-50 px-3 py-2 text-sm"><span class="text-gray-600">{{ __('travel_reminders.settings.sample') }}</span> {{ TellWords::sample($business, $which, $locale) }}</p>
                    <p class="help">{{ trans_choice('travel_reminders.settings.parts', $parts, ['n' => Display::number($parts)]) }}</p></fieldset>
            @endforeach
        </section>
        <div><button type="submit" class="btn-primary">{{ __('travel_reminders.settings.save') }}</button></div>
    </form>
</x-layouts.panel>
