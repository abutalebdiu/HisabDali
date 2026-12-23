{{-- M46.03 Rules of the press for proof, advance and delivery. Needs $set, $checks. Added by hand (batch 29). --}}
@php $f = fn (string $k) => __('press_steps.settings.fields.'.$k); $h = fn (string $k) => __('press_steps.settings.help.'.$k); use App\Modules\PressRates\Support\PressWords; @endphp
<x-layouts.panel :title="__('press_steps.settings.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.press_steps.index') }}" class="btn-link !px-0">← {{ __('press_steps.title') }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('press_steps.settings.title') }}</h1>
    <form method="POST" action="{{ route('panel.press_steps.settings.save') }}" class="max-w-2xl space-y-4" novalidate>@csrf @method('PUT')
        <section class="card grid gap-4 sm:grid-cols-2"><h2 class="font-semibold sm:col-span-2">{{ __('press_steps.settings.proof') }}</h2>
            <x-form.select name="proof_check" :label="$f('proof_check')" :value="$set['proof_check']" :options="collect($checks)->mapWithKeys(fn ($c) => [$c => __('press_steps.settings.checks.'.$c)])->all()" required /><x-form.number name="proof_late_days" :decimals="0" :label="$f('proof_late_days')" :value="$set['proof_late_days']" :help="$h('proof_late_days')" required /></section>
        <section class="card grid gap-4 sm:grid-cols-2"><h2 class="font-semibold sm:col-span-2">{{ __('press_steps.settings.advance') }}</h2>
            <x-form.number name="advance" :label="$f('advance')" :value="$set['advance_bp'] === null ? null : PressWords::plain(number_format($set['advance_bp'] / 100, 2, '.', ''))" :help="$h('advance')" /><x-form.checkbox name="advance_warn" :label="$f('advance_warn')" :checked="$set['advance_warn'] && $set['advance_bp'] !== null" :help="$h('advance_warn')" /></section>
        <section class="card grid gap-4 sm:grid-cols-2"><h2 class="font-semibold sm:col-span-2">{{ __('press_steps.settings.delivery') }}</h2>
            <x-form.checkbox name="ask_due" :label="$f('ask_due')" :checked="$set['ask_due']" :help="$h('ask_due')" /><x-form.number name="delivery_late_days" :decimals="0" :label="$f('delivery_late_days')" :value="$set['delivery_late_days']" :help="$h('delivery_late_days')" required /></section>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
