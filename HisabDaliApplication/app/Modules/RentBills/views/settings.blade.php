{{-- M55.03 The day rent is paid until, notices, SMS (off at the start). Needs $set, $may. Added by hand (batch 34). --}}
<x-layouts.panel :title="__('rent_bills.settings.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('rent_bills.settings.title') }}</h1>
    @include('rent_bills::partials.nav', ['at' => 'settings'])
    <form method="POST" action="{{ route('panel.rent_bills.settings.update') }}" class="max-w-2xl space-y-4" novalidate>@csrf @method('PUT')
        <section class="card"><x-form.number name="due_day" :label="__('rent_bills.settings.fields.due_day')" :value="$set['due_day']" :decimals="0" :help="__('rent_bills.settings.due_day_help')" required /></section>
        <section class="card !pt-0">@foreach (['bill_notice', 'late_notice'] as $k)<x-form.checkbox :name="$k" :label="__('rent_bills.settings.fields.'.$k)" :checked="$set[$k]" />@endforeach</section>
        <section class="card !pt-0">@foreach (['sms_receipt', 'sms_remind'] as $k)<x-form.checkbox :name="$k" :label="__('rent_bills.settings.fields.'.$k)" :checked="$set[$k]" />@endforeach<p class="help mt-3">{{ __('rent_bills.settings.sms_help') }}</p></section>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
