{{-- M55.04 One kind of bill for the units of a house at once. Needs what RentChargeController::many gives. Added by hand (batch 34). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Modules\RentCharges\Models\RentCharge; use App\Support\Display; $ways = array_diff_key(__('rent_charges.options.way'), $meters === [] ? ['meter' => 1] : []); $shared = $units->contains('shared', true); @endphp
<x-layouts.panel :title="__('rent_charges.many.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('rent_charges.many.title') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('rent_charges.many.help') }}</p>
    @include('rent_bills::partials.nav', ['at' => 'charges'])
    @if ($units->isEmpty() && count($houses) < 2)<p class="card max-w-3xl text-gray-600">{{ __('rent_charges.none_help') }}</p>@else
    <form method="GET" action="{{ route('panel.rent_charges.many') }}" class="card mb-4 flex max-w-3xl flex-wrap items-end gap-3">
        <div><label class="label" for="pick_house">{{ __('rent_units.fields.house_id') }}</label><select id="pick_house" name="house" class="input">@foreach ($houses as $id => $name)<option value="{{ $id }}" @selected($house === (string) $id)>{{ $name }}</option>@endforeach</select></div>
        <div><label class="label" for="pick_kind">{{ __('rent_charges.fields.kind') }}</label><select id="pick_kind" name="kind" class="input">@foreach (__('rent_charges.options.kind') as $key => $name)<option value="{{ $key }}" @selected($kind === $key)>{{ $name }}</option>@endforeach</select></div>
        <button type="submit" class="btn-secondary">{{ __('rent_charges.buttons.show') }}</button></form>
    @foreach (['units', 'units.*', 'kind', 'meter_id'] as $f)@error($f)<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
    @if ($units->isNotEmpty())<form method="POST" action="{{ route('panel.rent_charges.many.store', ['house' => $house]) }}" class="card max-w-3xl space-y-4" novalidate>@csrf <input type="hidden" name="kind" value="{{ $kind }}">
        <h2 class="font-semibold">{{ $houses[$house] ?? '' }}: {{ __('rent_charges.options.kind.'.$kind) }}</h2>
        <div class="grid gap-4 sm:grid-cols-2"><x-form.select name="way" :label="__('rent_charges.fields.way')" value="fixed" :options="$ways" required /><x-form.number name="sum" :label="__('rent_charges.fields.sum')" />
            <x-form.text type="month" name="from_month" :label="__('rent_charges.fields.from_month')" :value="$month" required /><x-form.text name="words" :label="__('rent_charges.fields.words')" maxlength="60" />
            @if ($shared)<x-form.select name="split" :label="__('rent_charges.fields.split')" value="alike" :options="__('rent_charges.options.split')" />@endif</div>
        <ul class="divide-y divide-gray-100 text-sm">@foreach ($units as $u)@php $id = (string) $u->getKey(); $now = ($charges[$id] ?? collect())->firstWhere('kind', $kind); @endphp
            <li class="flex flex-wrap items-center gap-3 py-2"><label class="flex min-w-40 flex-1 items-center gap-3"><input type="checkbox" name="units[]" value="{{ $id }}" class="h-6 w-6 rounded border-gray-300 text-emerald-600" @checked(old('units') === null ? $now === null : in_array($id, (array) old('units'), true))><span><strong class="text-base text-emerald-800">{{ $u->label() }}</strong>@if ($now)<span class="block text-xs text-gray-600">{{ __('rent_charges.many.now', ['what' => $now->way === RentCharge::FIXED ? SheetList::sum((int) $now->content()['sum']) : __('rent_charges.options.way.'.$now->way)]) }}</span>@endif</span></label>
                <input name="sums[{{ $id }}]" value="{{ old('sums.'.$id) }}" inputmode="decimal" autocomplete="off" class="input w-32 text-right" placeholder="{{ __('rent_charges.many.own') }}" aria-label="{{ $u->label() }}: {{ __('rent_charges.fields.sum') }}">
                @if ($meters !== [])<select name="meters[{{ $id }}]" class="input w-44" aria-label="{{ $u->label() }}: {{ __('rent_charges.fields.meter_id') }}"><option value="">{{ __('rent_charges.fields.meter_id') }}</option>@foreach ($meters as $m => $name)<option value="{{ $m }}" @selected((string) old('meters.'.$id, $now?->meter_id) === (string) $m)>{{ $name }}</option>@endforeach</select>@endif
                @error('sums.'.$id)<p class="error w-full" role="alert">{{ $message }}</p>@enderror</li>
        @endforeach</ul>
        <button type="submit" class="btn-primary">{{ __('rent_charges.buttons.save') }}</button></form>@endif
    @endif
</x-layouts.panel>
