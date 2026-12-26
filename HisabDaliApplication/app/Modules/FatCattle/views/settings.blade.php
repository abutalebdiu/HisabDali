{{-- M59 Settings of a fattening farm. Needs $set, $range. Added by hand (batch 36). --}}
<x-layouts.panel :title="__('fat_cattle.settings.title')">
    <a href="{{ route('panel.fat_cattle.index') }}" class="btn-link !px-0">← {{ __('fat_cattle.title') }}</a>
    <h1 class="mb-3 text-xl font-semibold">{{ __('fat_cattle.settings.title') }}</h1>
    <form method="POST" action="{{ route('panel.fat_cattle.settings.save') }}" class="card max-w-xl space-y-4" novalidate>@csrf @method('PUT')
        <input type="hidden" name="weigh_notice" value="0"><x-form.checkbox name="weigh_notice" :label="__('fat_cattle.settings.fields.weigh_notice')" :checked="$set['weigh_notice'] === 1" />
        <x-form.number name="weigh_days" :label="__('fat_cattle.settings.fields.weigh_days')" :value="$set['weigh_days']" :decimals="0" :help="__('fat_cattle.settings.range', ['from' => \App\Support\Display::number($range['weigh_days'][0]), 'to' => \App\Support\Display::number($range['weigh_days'][1])])" required />
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
