{{-- M50.02 Last day to pay, words under a bill, the fine (none at the start). Needs $set. Added by hand (batch 31). --}}
@php use App\Modules\Ledger\Support\Money; $taka = fn ($p) => $p === null ? null : preg_replace('/\.00$/', '', Money::toTaka((int) $p)); @endphp
<x-layouts.panel :title="__('flat_charges.settings.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('flat_charges.settings.title') }}</h1>
    @include('flat_charges::partials.nav')
    <form method="POST" action="{{ route('panel.flat_charges.settings.update') }}" class="max-w-2xl space-y-4" novalidate>@csrf @method('PUT')
        <fieldset class="card space-y-3"><legend class="font-semibold">{{ __('flat_charges.settings.last') }}</legend><x-form.number name="last_day" :label="__('flat_charges.fields.last_day')" :value="$set['last_day']" :decimals="0" :help="__('flat_charges.settings.last_help')" /><x-form.text name="bill_words" :label="__('flat_charges.fields.bill_words')" :value="$set['bill_words']" maxlength="200" /></fieldset>
        <fieldset class="card space-y-3"><legend class="font-semibold">{{ __('flat_charges.settings.fine') }}</legend><p class="help">{{ __('flat_charges.settings.fine_help') }}</p><div class="grid gap-3 sm:grid-cols-2"><x-form.number name="fine_sum" :label="__('flat_charges.fields.fine_sum')" :value="$taka($set['fine_paisa'])" /><x-form.number name="fine_most" :label="__('flat_charges.fields.fine_most')" :value="$taka($set['fine_most_paisa'])" /></div></fieldset>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
