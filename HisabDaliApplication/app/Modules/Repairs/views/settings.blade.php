{{-- M63.03 What the repair table sets for itself (/panel/repairs/settings). Needs $set. Added by hand (batch 38). --}}
<x-layouts.panel :title="__('repairs.settings.title')">
    @include('repairs::partials.nav', ['at' => 'settings'])
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('repairs.settings.title') }}</h1>
    <form method="POST" action="{{ route('panel.repairs.settings.save') }}" class="card max-w-3xl space-y-4" novalidate>@csrf @method('PUT')
        <x-form.checkbox name="ask_yes" :label="__('repairs.settings.fields.ask_yes')" :checked="(int) $set['ask_yes'] === 1" />
        <x-form.number name="warranty_days" :label="__('repairs.settings.fields.warranty_days')" :value="$set['warranty_days']" :decimals="0" :help="__('repairs.settings.warranty_help')" />
        <x-form.number name="collect_days" :label="__('repairs.settings.fields.collect_days')" :value="$set['collect_days']" :decimals="0" :help="__('repairs.settings.collect_help')" />
        <x-form.textarea name="terms" :label="__('repairs.settings.fields.terms')" :value="$set['terms']" maxlength="1000" :help="__('repairs.settings.terms_help')" />
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
    <p class="mt-3"><a href="{{ route('panel.repair_faults.index') }}" class="btn-link !px-0">{{ __('repairs.settings.faults') }}</a></p>
</x-layouts.panel>
