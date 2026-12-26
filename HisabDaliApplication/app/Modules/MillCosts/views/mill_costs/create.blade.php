{{-- M61.05 One cost of the mill or the storage. Needs $kind, $parts, $part, $accounts, $account, $headings, $names, $rooms, $runs, $today, $key. Works without javascript. Written by hand (batch 37). --}}
@php
    use App\Modules\MillCosts\Support\Costs;
    $f = fn (string $k) => __('mill_costs.fields.'.$k); $tile = 'flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-gray-300 p-3 text-sm';
    $kind = old('kind', $kind); $part = old('part', $part); $pay = old('pay', 'now'); $account = old('account_id', $account);
@endphp
<x-layouts.panel :title="__('mill_costs.new')">
    <a href="{{ route('panel.mill_costs.index') }}" class="btn-link !px-0">← {{ __('mill_costs.title') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('mill_costs.new') }}</h1>
    <form method="POST" action="{{ route('panel.mill_costs.store') }}" enctype="multipart/form-data" class="card max-w-2xl space-y-5" novalidate>
        @csrf
        <input type="hidden" name="form_key" value="{{ old('form_key', $key) }}">
        @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
        <x-form.number name="sum" :label="$f('sum')" :decimals="2" required class="text-2xl" />
        <fieldset><legend class="label">{{ $f('kind') }}</legend><div class="grid grid-cols-2 gap-2 sm:grid-cols-3">@foreach (array_keys(Costs::KINDS) as $k)<label class="{{ $tile }}"><input type="radio" name="kind" value="{{ $k }}" @checked($kind === $k)> {{ __('mill_costs.kinds.'.$k) }}</label>@endforeach</div>@error('kind')<p class="error">{{ $message }}</p>@enderror</fieldset>
        <details @if ($kind === 'other' || $errors->has('heading_id')) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ __('mill_costs.other_help') }}</summary><div class="mt-2"><x-form.select name="heading_id" :label="$f('heading_id')" :options="$headings" /></div></details>
        @if (count($parts) === 1)<input type="hidden" name="part" value="{{ $parts[0] }}">
        @else<fieldset><legend class="label">{{ $f('part') }}</legend><div class="flex flex-wrap gap-2">@foreach ($parts as $p)<label class="{{ $tile }}"><input type="radio" name="part" value="{{ $p }}" @checked($part === $p)> {{ __('mill_costs.parts.'.$p) }}</label>@endforeach</div>@error('part')<p class="error">{{ $message }}</p>@enderror</fieldset>@endif
        <fieldset><legend class="label">{{ $f('pay') }}</legend><div class="flex flex-wrap gap-2">@foreach (['now', 'owed'] as $p)<label class="{{ $tile }}"><input type="radio" name="pay" value="{{ $p }}" @checked($pay === $p)> {{ __('mill_costs.pay.'.$p) }}</label>@endforeach</div>@error('pay')<p class="error">{{ $message }}</p>@enderror</fieldset>
        <x-form.select name="account_id" :label="$f('account_id')" :options="$accounts" :value="$account" />
        <x-form.text name="who" :label="$f('who')" :help="__('mill_costs.who_help')" maxlength="80" list="mill_cost_names" autocomplete="off" />
        <datalist id="mill_cost_names">@foreach ($names as $name)<option value="{{ $name }}"></option>@endforeach</datalist>
        <x-form.date name="day" :label="$f('day')" :value="$today" :max="$today" required />
        <x-form.text name="words" :label="$f('words')" maxlength="300" />
        @if ($rooms !== [] || $runs !== [])
            <details @if (old('room') || old('run') || $errors->hasAny(['room', 'run'])) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ __('mill_costs.where_help') }}</summary><div class="mt-2 grid gap-3 sm:grid-cols-2">
                @if ($rooms !== [])<x-form.select name="room" :label="$f('room')" :options="$rooms" />@endif
                @if ($runs !== [])<x-form.select name="run" :label="$f('run')" :options="$runs" />@endif</div></details>
        @endif
        <div><label class="label" for="photo">{{ $f('photo') }}</label><input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" class="input"><p class="help">{{ __('mill_costs.photo_help') }}</p>@error('photo')<p class="error">{{ $message }}</p>@enderror</div>
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary !px-8 !py-3 text-base">{{ __('ui.save') }}</button><button type="submit" name="more" value="1" class="btn-secondary">{{ __('mill_costs.more') }}</button></div>
        <p class="text-sm text-gray-600">{{ __('mill_costs.wages') }}</p>
    </form>
</x-layouts.panel>
