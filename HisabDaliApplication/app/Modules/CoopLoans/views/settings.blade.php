{{-- M49.03 The society's own limits for loans; all of them start empty. Added by hand (batch 30). --}}
@php use App\Modules\Ledger\Support\Money; $f = fn (string $k) => __('coop_loans.fields.'.$k); @endphp
<x-layouts.panel :title="__('coop_loans.settings.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('coop_loans.settings.title') }}</h1>
    @include('coop_loans::partials.nav', ['at' => 'settings'])
    <form method="POST" action="{{ route('panel.coop_loans.settings.save') }}" class="card max-w-2xl space-y-4" novalidate>@csrf @method('PUT')
        <p class="text-sm text-gray-700">{{ __('coop_loans.help.settings') }}</p>
        <x-form.number name="loan_times" :decimals="0" :label="$f('loan_times')" :value="$set['loan_times']" :help="__('coop_loans.settings.times_unit')" />
        <x-form.number name="loan_most" :label="$f('loan_most')" :value="$set['loan_most_paisa'] === null ? null : Money::toTaka($set['loan_most_paisa'])" />
        <x-form.number name="loan_guarantors" :decimals="0" :label="$f('loan_guarantors')" :value="$set['loan_guarantors']" />
        <x-form.checkbox name="loan_one" :label="$f('loan_one')" :checked="(bool) $set['loan_one']" />
        <button type="submit" class="btn-primary">{{ __('coop_loans.settings.save') }}</button>
    </form>
</x-layouts.panel>
