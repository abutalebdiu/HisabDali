{{-- M55.06 Write or put right a cost of a house, or of a repair. Needs $voucher (null = new), $repair (or null), $places, $accounts, $headings, $names, $old, $photo, $key, $today. Added by hand (batch 34). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\RentRepairs\Support\Costs;
    $w = fn (string $k) => __('rent_costs.form.'.$k); $f = fn (string $k) => __('rent_costs.fields.'.$k); $tile = 'flex cursor-pointer items-center gap-2 rounded-lg border border-gray-300 p-3 text-sm';
    $title = $w($voucher !== null ? 'edit' : ($repair !== null ? 'repair' : 'new')); $kind = old('kind', $old['kind']); $account = old('account_id', $old['account']);
    $back = $repair !== null ? route('panel.rent_repairs.show', $repair) : route('panel.rent_costs.index');
@endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ $back }}" class="btn-link !px-0">← {{ $repair !== null ? $repair->kindLabel().', '.$repair->placeLabel() : __('rent_costs.title') }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <form method="POST" action="{{ $voucher === null ? route('panel.rent_costs.store') : route('panel.rent_costs.update', $voucher) }}" enctype="multipart/form-data" class="card max-w-2xl space-y-5" novalidate>@csrf @if ($voucher !== null) @method('PUT') @endif
        <input type="hidden" name="form_key" value="{{ $key }}">
        @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
        <x-form.number name="sum" :label="$f('sum')" :value="$voucher === null ? null : (int) $voucher->total_paisa / 100" required class="text-2xl" />
        @if ($repair !== null)<input type="hidden" name="repair" value="{{ $repair->getKey() }}">
        @else
            <fieldset><legend class="label">{{ $f('kind') }}</legend><div class="grid grid-cols-2 gap-2 sm:grid-cols-3">@foreach (array_keys(Costs::KINDS) as $k)<label class="{{ $tile }}"><input type="radio" name="kind" value="{{ $k }}" @checked($kind === $k)> {{ __('rent_costs.kinds.'.$k) }}</label>@endforeach</div>@error('kind')<p class="error">{{ $message }}</p>@enderror</fieldset>
            <details @if ($kind === 'other' || $errors->has('heading_id')) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ $w('heading') }}</summary><div class="mt-2"><x-form.select name="heading_id" :label="$f('heading_id')" :value="$old['heading']" :options="$headings" /></div></details>
            <x-form.select name="place" :label="$f('place')" :value="$old['place']" :options="$places" required />
        @endif
        <fieldset><legend class="label">{{ $f('account_id') }}</legend><div class="flex flex-wrap gap-2">@foreach ($accounts as $id => $name)<label class="{{ $tile }}"><input type="radio" name="account_id" value="{{ $id }}" @checked($account === (string) $id)> {{ $name }}</label>@endforeach</div>@error('account_id')<p class="error">{{ $message }}</p>@enderror</fieldset>
        <x-form.date name="day" :label="$f('day')" :value="$voucher?->voucher_date->toDateString() ?? $today" :max="$today" required />
        <x-form.text name="who" :label="$f('who')" :value="$voucher?->party?->name" :help="$w('who')" maxlength="80" list="rent_cost_names" autocomplete="off" />
        <datalist id="rent_cost_names">@foreach ($names as $name)<option value="{{ $name }}"></option>@endforeach</datalist>
        <x-form.text name="words" :label="$f('words')" :value="$voucher?->notes" :help="$w('words')" maxlength="300" />
        <div><label class="label" for="photo">{{ $f('photo') }}</label><input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" class="input"><p class="help">@if ($photo){{ $w('photo_new') }} <a class="underline" href="{{ route('panel.rent_costs.photo', $voucher) }}" target="_blank" rel="noopener">{{ __('rent_costs.receipt') }}</a>@else{{ $w('photo') }}@endif</p>@error('photo')<p class="error">{{ $message }}</p>@enderror</div>
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary !px-8 !py-3 text-base">{{ __('ui.save') }}</button>@if ($voucher === null && $repair === null)<button type="submit" name="again" value="1" class="btn-secondary">{{ $w('again') }}</button>@endif<a href="{{ $back }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
    @if ($voucher !== null)<details class="card mt-4 max-w-2xl" @if ($errors->has('why')) open @endif><summary class="cursor-pointer text-sm text-red-700">{{ $w('undo') }}</summary><p class="help mt-2">{{ $w('undo_help') }}</p>
        <form method="POST" action="{{ route('panel.rent_costs.undo', $voucher) }}" class="mt-2 space-y-3">@csrf<div class="flex flex-wrap gap-3 text-sm">@foreach (Costs::WHY as $i => $why)<label class="flex items-center gap-2"><input type="radio" name="why" value="{{ $why }}" @checked($i === 0)> {{ __('rent_costs.reasons.'.$why) }}</label>@endforeach</div><button type="submit" class="btn-danger">{{ $w('undo') }}</button></form></details>@endif
</x-layouts.panel>
