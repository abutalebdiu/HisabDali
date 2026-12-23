{{-- M39.01 The rules for renting out (/panel/rentals/settings). Needs $settings. Added by hand (batch 24). --}}
@php use App\Modules\Rentals\Support\RentalSettings; @endphp
<x-layouts.panel :title="__('rentals.settings.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('rentals.settings.title') }}</h1>
    @include('rentals::partials.nav', ['at' => 'settings'])
    <form method="POST" action="{{ route('panel.rentals.settings.save') }}" class="max-w-3xl space-y-4" novalidate>
        @csrf @method('PUT')
        <section class="card grid gap-4 sm:grid-cols-2">
            <x-form.number name="gap_minutes" :label="__('rentals.settings.fields.gap_minutes')" :value="$settings['gap_minutes']" :decimals="0" :help="__('rentals.settings.gap_help')" required />
            <x-form.number name="half_hours" :label="__('rentals.settings.fields.half_hours')" :value="$settings['half_hours']" :decimals="0" :help="__('rentals.settings.half_help')" required />
            <x-form.number name="advance_percent" :label="__('rentals.settings.fields.advance_percent')" :value="$settings['advance_percent']" :decimals="0" :help="__('rentals.settings.advance_help')" required />
            <x-form.select name="fuel_by" :label="__('rentals.fields.fuel_by')" :options="collect(RentalSettings::FUEL_BY)->mapWithKeys(fn ($f) => [$f => __('rentals.fuel.'.$f)])" :value="$settings['fuel_by']" required />
            <x-form.select name="paper" :label="__('rentals.settings.fields.paper')" :options="__('rentals.papers')" :value="$settings['paper']" required />
            <x-form.text name="bill_note" :label="__('rentals.settings.fields.bill_note')" :value="$settings['bill_note']" maxlength="200" />
        </section>
        <section class="card"><x-form.checkbox name="notice" :label="__('rentals.settings.fields.notice')" :checked="(bool) $settings['notice']" :help="__('rentals.settings.notice_help')" /></section>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
