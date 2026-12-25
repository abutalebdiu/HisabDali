{{-- M55.03 A rest that is let off, with a reason. Needs $tenancy, $due, $today, $key, $may. Added by hand (batch 34). --}}
@php use App\Modules\CoopSavings\Support\SheetList; @endphp
<x-layouts.panel :title="__('rent_dues.let_off.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('rent_dues.let_off.title') }}</h1><p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ $tenancy->unit->fullLabel() }}, {{ $tenancy->party?->name }}. {{ __('rent_dues.let_off.help') }}</p>
    @include('rent_bills::partials.nav', ['at' => 'dues'])
    @error('amount')<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('panel.rent_dues.let_off.store', $tenancy) }}" class="card max-w-2xl space-y-4" novalidate>@csrf <input type="hidden" name="form_key" value="{{ old('form_key', $key) }}">
        <x-form.number name="sum" :label="__('rent_bills.fields.sum')" :help="__('rent_bills.take.owes', ['sum' => SheetList::sum($due)])" required />
        <x-form.text name="words" :label="__('rent_bills.fields.reason')" maxlength="200" required />
        <x-form.date name="day" :label="__('rent_bills.fields.day')" :value="$today" required />
        <button type="submit" class="btn-primary">{{ __('rent_dues.let_off.button') }}</button>
    </form>
</x-layouts.panel>
