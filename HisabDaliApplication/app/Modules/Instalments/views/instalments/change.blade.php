{{-- M13.10 New terms for the rest of a plan (/panel/instalments/{plan}/change). Added by hand (batch 21). --}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    $open = array_values(array_filter($rows, fn ($r) => $r['state'] !== 'paid'));
@endphp
<x-layouts.panel :title="__('instalments.change.title')">
    <a href="{{ route('panel.instalments.show', $plan) }}" class="btn-link !px-0">← {{ $plan->asset->name }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('instalments.change.title') }}</h1>
    <p class="mb-1 mt-1 max-w-2xl text-sm text-gray-600">{{ __('instalments.change.intro', ['owed' => Money::show($money['owed'])]) }}</p>
    <p class="mb-4 text-sm font-medium">{{ __('instalments.change.now', ['open' => Display::number(count($open)), 'left' => Money::show($money['left'])]) }}</p>

    <form method="POST" action="{{ route('panel.instalments.change.save', $plan) }}" class="card max-w-3xl" novalidate>
        @csrf
        <input type="hidden" name="version" value="{{ $plan->version }}">
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.number name="count" :label="__('instalments.change.count')" :value="count($open)" :decimals="0" :help="__('instalments.help.count_or_each')" />
            <x-form.number name="instalment" :label="__('instalments.fields.instalment')" />
            <x-form.date name="first_due_on" :label="__('instalments.change.first')" :value="$next['due_on'] ?? $today" required />
            <x-form.select name="freq" :label="__('instalments.fields.freq')" :options="__('instalments.freqs')" :value="$plan->freq" required />
            <x-form.number name="every" :label="__('instalments.fields.every')" :value="$plan->every" :decimals="0" :help="__('instalments.help.every')" />
            <x-form.number name="charge_left" :label="__('instalments.fields.charge_left')" :value="Money::toTaka($money['left'] - $money['owed'])" :help="__('instalments.help.charge_left')" />
            <x-form.number name="remind_before_days" :label="__('instalments.fields.remind_before_days')" :value="$plan->remind_before_days" :decimals="0" />
            <x-form.text name="reason" :label="__('instalments.fields.reason')" maxlength="250" required />
        </div>
        <div class="mt-4 flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('instalments.change.button') }}</button><a href="{{ route('panel.instalments.show', $plan) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
