{{-- M70.04 One cost of production. Needs $kind, $orders, $order, $accounts, $account, $headings, $names, $today, $key, $mayView. Works without javascript. Written by hand (batch 42). --}}
@php
    use App\Modules\FactoryCosts\Support\Costs;
    $f = fn (string $k) => __('factory_costs.fields.'.$k); $tile = 'flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-gray-300 p-3 text-sm'; $kind = old('kind', $kind); $pay = old('pay', 'now');
@endphp
<x-layouts.panel :title="__('factory_costs.new')">
    @if ($mayView)<a href="{{ route('panel.factory_costs.costs') }}" class="btn-link !px-0">← {{ __('factory_costs.nav.costs') }}</a>@endif
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('factory_costs.new') }}</h1>
    <form method="POST" action="{{ route('panel.factory_costs.store') }}" class="card max-w-2xl space-y-5" novalidate>
        @csrf
        <input type="hidden" name="form_key" value="{{ is_string(old('form_key')) ? old('form_key') : $key }}">
        @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
        <x-form.number name="sum" :label="$f('sum')" :decimals="2" required class="text-2xl" />
        <fieldset><legend class="label">{{ $f('kind') }}</legend><div class="grid grid-cols-2 gap-2 sm:grid-cols-4">@foreach (array_keys(Costs::KINDS) as $k)<label class="{{ $tile }}"><input type="radio" name="kind" value="{{ $k }}" @checked($kind === $k)> {{ __('factory_costs.kinds.'.$k) }}</label>@endforeach</div>@error('kind')<p class="error">{{ $message }}</p>@enderror</fieldset>
        <details @if ($kind === 'other' || $errors->has('heading_id')) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ __('factory_costs.other_help') }}</summary><div class="mt-2"><x-form.select name="heading_id" :label="$f('heading_id')" :options="$headings" /></div></details>
        <x-form.select name="order" :label="$f('order')" :options="$orders" :value="$order" :help="__('factory_costs.order_help')" />
        <fieldset><legend class="label">{{ $f('pay') }}</legend><div class="flex flex-wrap gap-2">@foreach (['now', 'owed'] as $p)<label class="{{ $tile }}"><input type="radio" name="pay" value="{{ $p }}" @checked($pay === $p)> {{ __('factory_costs.pay.'.$p) }}</label>@endforeach</div>@error('pay')<p class="error">{{ $message }}</p>@enderror</fieldset>
        <x-form.select name="account_id" :label="$f('account_id')" :options="$accounts" :value="$account" />
        <x-form.text name="who" :label="$f('who')" :help="__('factory_costs.who_help')" maxlength="80" list="factory_cost_names" autocomplete="off" />
        <datalist id="factory_cost_names">@foreach ($names as $name)<option value="{{ $name }}"></option>@endforeach</datalist>
        <x-form.date name="day" :label="$f('day')" :value="$today" :max="$today" required />
        <x-form.text name="words" :label="$f('words')" maxlength="300" />
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary !px-8 !py-3 text-base">{{ __('ui.save') }}</button><button type="submit" name="more" value="1" class="btn-secondary">{{ __('factory_costs.more') }}</button></div>
        <p class="text-sm text-gray-600">{{ __('factory_costs.wages') }}</p>
    </form>
</x-layouts.panel>
