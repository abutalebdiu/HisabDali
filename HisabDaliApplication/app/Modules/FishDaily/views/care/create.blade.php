{{-- M85.03 Medicine, lime, fertiliser or other work, for one pond or several. Needs $what, $ponds, $cycles, $pond, $items, $stores, $payments, $payment, $parties, $buys, $names, $today, $formKey. Works without javascript. Added by hand (batch 47). --}}
@php
    use App\Modules\FishDaily\Support\Care;
    $w = fn (string $k, array $v = []) => __('fish_daily.care.'.$k, $v); $f = fn (string $k) => __('fish_daily.fields.'.$k); $what = old('what', $what); $source = old('source', 'none'); $tile = 'flex cursor-pointer items-center gap-2 rounded-lg border border-gray-300 px-3 py-3 text-sm';
    $units = collect((array) __('livestock.units'))->only(['kg', 'gram', 'litre', 'ml', 'piece', 'bag'])->all();
@endphp
<x-layouts.panel :title="$w('new')">
    <a href="{{ route('panel.fish_daily.care') }}" class="btn-link !px-0">← {{ $w('title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ $w('new') }}</h1>
    @if ($ponds->isEmpty())<p class="card max-w-2xl text-gray-600">{{ $w('no_ponds') }}</p>
    @else
        <form method="POST" action="{{ route('panel.fish_daily.care.store') }}" class="max-w-3xl space-y-4" novalidate>@csrf
            <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
            @foreach (['form_key', 'form', 'stock_location_id'] as $bagName)@error($bagName)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
            <fieldset class="card"><legend class="float-left mb-2 w-full font-semibold">{{ $f('what') }}</legend>
                <div class="clear-both grid grid-cols-2 gap-2 sm:grid-cols-3">@foreach (Care::WHAT as $k)<label class="{{ $tile }}"><input type="radio" name="what" value="{{ $k }}" class="h-5 w-5" @checked($what === $k)> {{ $w('whats.'.$k) }}</label>@endforeach</div>
                @error('what')<p class="error">{{ $message }}</p>@enderror</fieldset>
            <section class="card grid gap-4 sm:grid-cols-2">
                <x-form.date name="done_on" :label="$f('done_on')" :value="$today" :max="$today" required />
                <x-form.text name="name" :label="$f('material')" maxlength="100" list="names" />
                <datalist id="names">@foreach ($names as $word)<option value="{{ $word }}"></option>@endforeach</datalist>
                <x-form.number name="qty" :label="$f('qty')" :decimals="3" :help="$w('qty_help')" />
                <x-form.select name="unit" :label="$f('unit')" :options="$units" value="kg" />
                @include('fish_daily::partials.ponds', ['ticked' => $pond !== null ? [$pond] : ($ponds->count() === 1 ? $ponds->keys()->all() : [])])
                @include('fish_daily::partials.of_cycle', ['alone' => true])
            </section>
            @if ($items !== [] || $buys)
                <fieldset class="card space-y-3"><legend class="float-left mb-1 w-full font-semibold">{{ $f('source') }}</legend>
                    <div class="clear-both flex flex-wrap gap-2 text-sm">@foreach (array_filter(['none', $items !== [] ? 'stock' : null, $buys ? 'bought' : null]) as $s)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="source" value="{{ $s }}" class="h-5 w-5" @checked($source === $s)> {{ __('livestock.sources.'.$s) }}</label>@endforeach</div>
                    @error('source')<p class="error">{{ $message }}</p>@enderror
                    @if ($items !== [])<details @if ($source === 'stock') open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ __('livestock.sources.stock') }}</summary><div class="mt-3 grid gap-4 sm:grid-cols-2"><x-form.select name="item_id" :label="$f('item_id')" :options="$items" />@if (count($stores) > 1)<x-form.select name="stock_location_id" :label="$f('stock_location_id')" :options="$stores" :value="array_key_first($stores)" />@endif</div></details>@endif
                    @if ($buys)<details @if ($source === 'bought') open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ __('livestock.sources.bought') }}</summary><div class="mt-3 grid gap-4 sm:grid-cols-2">@include('fish_daily::partials.pay')</div></details>@endif
                </fieldset>
            @else<input type="hidden" name="source" value="none">@endif
            <section class="card grid gap-4 sm:grid-cols-2">
                <x-form.text name="seen" :label="$f('seen')" maxlength="300" :help="$w('seen_hint')" />
                <x-form.text name="by_whom" :label="$f('by_whom')" maxlength="100" />
                <x-form.number name="wait_days" :label="$f('wait_days')" :decimals="0" :help="$w('wait_help')" />
                <x-form.text name="note" :label="$f('note')" maxlength="300" />
            </section>
            <p class="text-sm text-gray-600">{{ $w('advice') }}</p>
            <button type="submit" class="btn-primary">{{ $w('save') }}</button>
        </form>
    @endif
</x-layouts.panel>
