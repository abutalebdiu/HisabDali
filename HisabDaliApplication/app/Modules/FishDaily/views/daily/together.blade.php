{{-- M85.03 The same feed for several ponds, one paper. Needs $ponds, $cycles, $ticked, $bag, $items, $stores, $payments, $payment, $parties, $buys, $names, $today, $day, $formKey. Added by hand (batch 47). --}}
@php $w = fn (string $k, array $v = []) => __('fish_daily.'.$k, $v); $f = fn (string $k) => __('fish_daily.fields.'.$k); $from = old('from', ''); @endphp
<x-layouts.panel :title="$w('together.title')">
    <a href="{{ route('panel.fish_daily.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $w('together.title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ $w('together.help') }}</p>
    @if ($ponds->isEmpty())<p class="card max-w-2xl text-gray-600">{{ $w('together.none') }}</p>
    @else
        <form method="POST" action="{{ route('panel.fish_daily.together.store') }}" class="card max-w-3xl space-y-4" novalidate>@csrf
            <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
            @foreach (['form_key', 'form', 'item_id', 'stock_location_id'] as $bagName)@error($bagName)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
            <x-form.date name="done_on" :label="$f('done_on')" :value="$day" :max="$today" required />
            <div class="grid grid-cols-[1fr_auto] items-end gap-2"><x-form.number name="feed" :label="$f('qty')" :decimals="3" class="text-lg" required /><x-form.select name="unit" :label="$f('unit')" :options="(array) $w('units')" value="kg" /></div>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.number name="bag_kg" :label="$f('bag_kg')" :value="$bag" :decimals="3" />
                @if ($items !== [] || $buys)<div><label class="label" for="from">{{ $f('from') }}</label><select id="from" name="from" class="input"><option value="">{{ $w('from.none') }}</option>@if ($items !== [])<optgroup label="{{ $w('from.stock') }}">@foreach ($items as $item => $label)<option value="{{ $item }}" @selected($from === (string) $item)>{{ $label }}</option>@endforeach</optgroup>@endif @if ($buys)<option value="bought" @selected($from === 'bought')>{{ $w('from.bought') }}</option>@endif</select>@error('from')<p class="error">{{ $message }}</p>@enderror</div>@endif
                @if (count($stores) > 1)<x-form.select name="stock_location_id" :label="$f('stock_location_id')" :options="$stores" :value="array_key_first($stores)" />@endif
                <x-form.text name="name" :label="$f('name')" :value="$names[0] ?? null" maxlength="100" list="feeds" />
            </div>
            <datalist id="feeds">@foreach ($names as $word)<option value="{{ $word }}"></option>@endforeach</datalist>
            @if ($buys)<details @if ($from === 'bought') open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ $w('bought_more') }}</summary><div class="mt-2 grid grid-cols-2 gap-3">@include('fish_daily::partials.pay')</div></details>@endif
            @include('fish_daily::partials.ponds', ['ticked' => $ticked])
            @include('fish_daily::partials.of_cycle', ['alone' => false])
            <x-form.text name="note" :label="$f('note')" maxlength="300" />
            <button type="submit" class="btn-primary">{{ $w('together.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
