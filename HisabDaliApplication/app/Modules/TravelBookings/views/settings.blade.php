{{-- M44.03 When a journey becomes income, and the notice about instalments. Needs $settings, $vat. Added by hand (batch 27). --}}
<x-layouts.panel :title="__('travel_bookings.settings_title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('travel_bookings.settings_title') }}</h1>
    @include('travel_bookings::partials.nav', ['at' => 'settings'])
    <form method="POST" action="{{ route('panel.travel_bookings.settings.save') }}" class="max-w-3xl space-y-4" novalidate>
        @csrf @method('PUT')
        <section class="card" aria-labelledby="income-title">
            <h2 id="income-title" class="font-semibold">{{ __('travel_bookings.parts.income') }}</h2>
            <p class="text-sm text-gray-700">{{ __('travel_bookings.help.income') }}</p>
            <x-form.checkbox name="booking_income_auto" :label="__('travel_bookings.fields.booking_income_auto')" :checked="$settings['booking_income_auto']" />
            <p class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('travel_bookings.help.accountant') }}</p>
            <p class="mt-3 text-sm text-gray-700">{{ __('travel_costs.settings_words') }}</p>
            @if ($vat)<p class="mt-2 text-sm text-amber-800">{{ __('travel_bookings.no_vat') }}</p>@endif
        </section>
        <section class="card" aria-labelledby="notice-title">
            <h2 id="notice-title" class="font-semibold">{{ __('travel_bookings.parts.notice') }}</h2>
            <x-form.checkbox name="booking_notice" :label="__('travel_bookings.fields.booking_notice')" :checked="$settings['booking_notice']" />
            <div class="mt-3 max-w-xs"><x-form.number name="booking_remind_days" :label="__('travel_bookings.fields.booking_remind_days')" :value="$settings['booking_remind_days']" :decimals="0" required /></div>
            <p class="help">{{ __('travel_bookings.no_sms') }}</p>
        </section>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
