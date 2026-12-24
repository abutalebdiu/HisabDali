{{-- M50.02 How much each flat pays a month, from which month on. Needs $rows, $set, $months, $month. Added by hand (batch 31). --}}
@php use App\Modules\Ledger\Support\Money; $taka = fn ($p) => $p === null ? null : preg_replace('/\.00$/', '', Money::toTaka((int) $p)); @endphp
<x-layouts.panel :title="__('flat_charges.rates.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('flat_charges.rates.title') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('flat_charges.rates.help') }}</p>
    @include('flat_charges::partials.nav')
    @if ($rows->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('flat_charges.none_yet') }}</p>@else
        <form method="POST" action="{{ route('panel.flat_charges.rates.store') }}" class="max-w-3xl space-y-4" novalidate>@csrf
            @include('flat_charges::partials.pick', ['ways' => __('flat_charges.rates.ways'), 'way' => $set['charge_way'], 'words' => 'flat_charges.rates', 'sums' => ['charge' => $taka($set['charge_paisa']), 'rate' => $taka($set['charge_rate_paisa'])]])
            <div class="card grid gap-4 sm:grid-cols-2"><x-form.select name="month" :label="__('flat_charges.fields.month')" :options="$months" :value="$month" required /><x-form.number name="reserve" :label="__('flat_charges.fields.reserve')" :value="$taka($set['reserve_paisa'])" :help="__('flat_charges.rates.reserve_help')" /></div>
            <p class="help">{{ __('flat_charges.rates.zero') }} {{ __('flat_charges.accountant') }}</p>
            <button type="submit" class="btn-primary !px-6 !py-3 !text-base">{{ __('flat_charges.rates.button') }}</button>
        </form>
    @endif
</x-layouts.panel>
