{{-- M58 Settings of a dairy farm. Needs $set, $range. Added by hand (batch 35). --}}
<x-layouts.panel :title="__('dairy_cows.settings.title')">
    <a href="{{ route('panel.dairy_cows.index') }}" class="btn-link !px-0">← {{ __('dairy_cows.title') }}</a>
    <h1 class="mb-3 text-xl font-semibold">{{ __('dairy_cows.settings.title') }}</h1>
    <form method="POST" action="{{ route('panel.dairy_cows.settings.save') }}" class="card max-w-xl space-y-4" novalidate>@csrf @method('PUT')
        <x-form.number name="heifer_months" :label="__('dairy_cows.fields.heifer_months')" :value="$set['heifer_months']" :decimals="0" :help="__('dairy_cows.help.heifer_months')" required />
        <x-form.number name="drop_pct" :label="__('dairy_cows.fields.drop_pct')" :value="$set['drop_pct']" :decimals="0" required />
        <input type="hidden" name="notice" value="0"><x-form.checkbox name="notice" :label="__('dairy_cows.fields.notice')" :checked="$set['notice'] === 1" />
        <input type="hidden" name="round_notice" value="0"><x-form.checkbox name="round_notice" :label="__('dairy_cows.fields.round_notice')" :checked="$set['round_notice'] === 1" />
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
