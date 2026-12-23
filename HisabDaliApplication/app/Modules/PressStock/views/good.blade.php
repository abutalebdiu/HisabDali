{{-- M46.04 Ink, a plate or a chemical goes into the stock of the press (/panel/press_stock/goods/create?kind=…). Needs $kind, $names, $unit, $units, $others. Added by hand (batch 29). --}}
@php use App\Modules\PressStock\Models\PressGood; @endphp
<x-layouts.panel :title="__('press_stock.good.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.press_stock.index') }}" class="btn-link !px-0">← {{ __('press_stock.title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('press_stock.good.title') }}</h1>
    <nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('press_stock.fields.kind') }}">@foreach (PressGood::KINDS as $one)<a href="{{ route('panel.press_stock.goods.create', ['kind' => $one]) }}" @if ($one === $kind) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $one === $kind, 'border-gray-200 bg-white text-gray-600' => $one !== $kind])>{{ __('press_stock.kinds.'.$one) }}</a>@endforeach</nav>
    <form method="POST" action="{{ route('panel.press_stock.goods.store') }}" class="card max-w-xl space-y-4" novalidate>@csrf<input type="hidden" name="kind" value="{{ $kind }}">
        @if ($names !== [])<datalist id="good-names">@foreach ($names as $name)<option value="{{ $name }}"></option>@endforeach</datalist>@endif
        <x-form.text name="name" :label="__('press_stock.fields.name')" maxlength="120" list="good-names" autocomplete="off" :help="$names === [] ? null : __('press_stock.good.name_help', ['names' => implode(', ', array_slice($names, 0, 3))])" />
        <x-form.select name="unit" :label="__('press_stock.fields.unit')" :value="$unit" :options="collect($units)->mapWithKeys(fn ($u) => [$u => __('press_stock.units.'.$u)])->all()" />
        <x-form.number name="low" :decimals="3" :label="__('press_stock.fields.low')" :help="__('press_stock.good.low_help')" />
        @if ($others !== [])<details @if ($errors->has('item_id') || filled(old('item_id'))) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ __('press_stock.good.other') }}</summary><div class="mt-2"><x-form.select name="item_id" :label="__('press_stock.fields.item')" :options="$others" :help="__('press_stock.good.other_help')" /></div></details>@endif
        <button type="submit" class="btn-primary !py-3 text-base">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
