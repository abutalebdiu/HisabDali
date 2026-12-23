{{-- M46.02 Profit, wages, rounding, the gap for the cutter. Needs $set. Added by hand (batch 28). --}}
@php
    use App\Modules\PressRates\Support\PressSettings; use App\Modules\PressRates\Support\PressWords;
    $f = fn (string $k) => __('press_rates.settings.fields.'.$k); $h = fn (string $k) => __('press_rates.settings.help.'.$k);
@endphp
<x-layouts.panel :title="__('press_rates.settings.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.press_rates.index') }}" class="btn-link !px-0">← {{ __('press_rates.title') }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('press_rates.settings.title') }}</h1>
    <form method="POST" action="{{ route('panel.press_rates.settings.save') }}" class="card max-w-2xl space-y-4" novalidate>
        @csrf @method('PUT')
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.number name="profit" :label="$f('profit')" :value="$set['profit_bp'] === null ? null : PressWords::plain(number_format($set['profit_bp'] / 100, 2, '.', ''))" :help="$h('profit')" />
            <x-form.select name="round_paisa" :label="$f('round_paisa')" :value="$set['round_paisa']" :options="collect(PressSettings::get('round_steps'))->mapWithKeys(fn ($s) => [$s => __('press_rates.settings.rounds.'.$s)])->all()" required />
            <x-form.number name="labour_job" :label="$f('labour_job')" :value="PressWords::box($set['labour_job_paisa'])" :help="$h('labour_job')" />
            <x-form.number name="labour_hour" :label="$f('labour_hour')" :value="PressWords::box($set['labour_hour_paisa'])" :help="$h('labour_hour')" />
            <x-form.number name="gap" :decimals="3" :label="$f('gap')" :value="$set['gap']" :help="$h('gap')" required />
        </div>
        <x-form.checkbox name="full_thousand" :label="$f('full_thousand')" :checked="$set['full_thousand']" :help="$h('full_thousand')" />
        <x-form.checkbox name="day_notice" :label="$f('day_notice')" :checked="$set['day_notice']" :help="$h('day_notice')" />
        <div class="flex gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.press_rates.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
