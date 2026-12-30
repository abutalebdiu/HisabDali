{{-- M55.01 A tenant moves to another unit. Needs $tenancy, $units, $today, $carry (offer to take the account along). Added by hand (batch 33). --}}
@php $title = __('rent_tenants.move.title', ['name' => $tenancy->party?->name]); @endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ route('panel.rent_tenants.show', $tenancy) }}" class="btn-link !px-0">← {{ $tenancy->party?->name }}</a></p>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $title }}</h1><p class="mb-3 max-w-2xl text-sm text-gray-600">{{ __('rent_tenants.move.now', ['unit' => $tenancy->unit->fullLabel()]) }}</p>
    @error('form')<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror
    @if ($billed !== null)<div class="mb-3 max-w-2xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900"><p>{{ __('rent_tenants.move.billed', ['month' => \App\Modules\MessMoney\Support\Months::label($billed['bill']->month), 'sum' => \App\Modules\CoopSavings\Support\SheetList::sum($billed['rent']), 'day' => \App\Modules\CoopSavings\Support\SheetList::sum($billed['day'])]) }}</p>
        <p class="mt-2"><a href="{{ $mayBill ? route('panel.rent_bills.edit', $billed['bill']) : route('panel.rent_bills.show', $billed['bill']) }}" class="btn-secondary">{{ __('rent_tenants.move.see_bill') }}</a></p></div>@endif
    @if ($units === [])<p class="card max-w-2xl text-gray-700">{{ __('rent_tenants.form.no_room') }}</p>@else
    <form method="POST" action="{{ route('panel.rent_tenants.move.store', $tenancy) }}" class="card max-w-2xl space-y-4" novalidate>@csrf
        <x-form.select name="unit_id" :label="__('rent_tenants.move.to')" required :options="$units" />
        <x-form.date name="from" :label="__('rent_tenants.move.from')" :value="$today" :help="__('rent_tenants.move.help')" required />
        @if ($carry)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="carry" value="1" class="h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(old('_token') === null || old('carry'))> {{ __('rent_advances.carry.tick') }}</label>@endif
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('rent_tenants.move.button') }}</button><a href="{{ route('panel.rent_tenants.show', $tenancy) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>@endif
</x-layouts.panel>
