{{--
    M04.02 / M09.01 Product form (PG-A32): ধরন ও নাম, একক ও দাম, মজুদ,
    বাড়তি তথ্য. Field rules: SRS R1 Part 2a M04.02 and M04.03, Part 3a M09.01.
    A service keeps no stock, so the stock section hides for it.
--}}
@php
    $kind = old('item_type', $item->item_type);
    $categoryId = old('category_id', $item->category_id);
    $showRegistration = in_array($categoryId, $requiresRegistration, true) || $item->registration_no;
    $today = now('Asia/Dhaka')->toDateString();
@endphp

<div class="lg:col-span-2 space-y-4" data-item-form data-registration='@json($requiresRegistration)'>
    <section class="card" aria-labelledby="info-title">
        <h2 id="info-title" class="font-semibold mb-3">{{ __('items.section_info') }}</h2>
        <fieldset class="mb-4">
            <legend class="label">{{ __('items.fields.item_type') }} <span class="text-red-600">*</span></legend>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                @foreach (\App\Modules\Items\Models\Item::TYPES as $key)
                    <label class="cursor-pointer">
                        <input type="radio" name="item_type" value="{{ $key }}" class="peer sr-only" @checked($kind === $key) data-kind>
                        <span class="flex items-start gap-2 rounded-xl border-2 border-gray-200 p-3 text-sm peer-checked:border-emerald-600 peer-checked:bg-emerald-50 h-full">
                            @include('site.partials.icon', ['name' => $key === 'service' ? 'sparkle' : ($key === 'input' ? 'bag' : 'box'), 'class' => 'h-5 w-5 shrink-0 text-gray-500'])
                            <span class="font-medium">{{ __('items.types.'.$key) }}<span class="block text-xs font-normal text-gray-500">{{ __('items.type_help.'.$key) }}</span></span>
                        </span>
                    </label>
                @endforeach
            </div>
            @error('item_type')<p class="error">{{ $message }}</p>@enderror
        </fieldset>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.text name="name" :label="__('items.fields.name')" :value="$item->name" required maxlength="120" :help="__('items.help.name')" />
            <x-form.text name="name_en" :label="__('items.fields.name_en')" :value="$item->name_en" maxlength="120" :help="__('items.help.name_en')" />
            <x-form.select name="category_id" :label="__('items.fields.category_id')" :options="$categories" :value="$item->category_id" required data-category />
            <x-form.text name="code" :label="__('items.fields.code')" :value="$item->code" maxlength="40" :help="__('items.help.code')" />
        </div>
    </section>

    <section class="card" aria-labelledby="price-title">
        <h2 id="price-title" class="font-semibold">{{ __('items.section_price') }}</h2>
        <p class="help !mt-0 mb-3">{{ __('items.help.unit') }}</p>
        <div class="grid gap-4 sm:grid-cols-2">
            @if ($stockLocked)
                <div>
                    <p class="label">{{ __('items.fields.base_unit_id') }}</p>
                    <p class="input bg-gray-50 text-gray-700">{{ $baseUnits[$item->base_unit_id] ?? '' }}</p>
                    <p class="help">{{ __('items.unit_locked') }}</p>
                </div>
            @else
                <x-form.select name="base_unit_id" :label="__('items.fields.base_unit_id')" :options="$baseUnits" :value="$item->base_unit_id" required :help="__('items.help.base_unit')" />
            @endif
            <div class="grid grid-cols-2 gap-2">
                <x-form.select name="pack_unit_id" :label="__('items.fields.pack_unit_id')" :options="$packUnits" :value="$item->pack_unit_id" />
                <x-form.number name="pack_factor" :label="__('items.fields.pack_factor')" :value="$item->pack_factor !== null ? \App\Support\Display::quantity($item->pack_factor) : null" :decimals="3" :help="__('items.help.pack_factor')" />
            </div>
            <x-form.number name="buy_price" :label="__('items.fields.buy_price')" :value="$item->buy_price" :decimals="2" :help="__('items.help.buy_price')" />
            <x-form.number name="sell_price" :label="__('items.fields.sell_price')" :value="$item->sell_price" :decimals="2" :help="__('items.help.sell_price')" />
        </div>
    </section>

    <section class="card" aria-labelledby="stock-title" data-stock @if ($kind === 'service') hidden @endif>
        <h2 id="stock-title" class="font-semibold">{{ __('items.section_stock') }}</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            @if ($stockLocked)
                <div class="sm:col-span-2 rounded-xl bg-gray-50 p-3 text-sm text-gray-700">{{ __('items.track_locked') }}</div>
            @else
                <label class="sm:col-span-2 flex items-start gap-3 rounded-xl border border-gray-200 p-3 cursor-pointer">
                    <input type="hidden" name="track_stock" value="0">
                    <input type="checkbox" name="track_stock" value="1" class="mt-1 h-5 w-5 accent-emerald-600 shrink-0" @checked(old('track_stock', $item->track_stock))>
                    <span class="text-sm"><span class="font-medium">{{ __('items.fields.track_stock') }}</span><span class="block text-xs text-gray-500">{{ __('items.help.track_stock') }}</span></span>
                </label>
            @endif
            <x-form.number name="low_stock_qty" :label="__('items.fields.low_stock_qty')" :value="$item->low_stock_qty !== null ? \App\Support\Display::quantity($item->low_stock_qty) : null" :decimals="3" :help="__('items.help.low_stock_qty')" />
        </div>

        @if (! $item->exists)
            <div class="mt-4 border-t border-gray-100 pt-4">
                <h3 class="font-medium">{{ __('items.section_opening') }}</h3>
                <p class="help !mt-0 mb-3">{{ __('items.help.opening') }}</p>
                <div class="grid gap-4 sm:grid-cols-3">
                    <x-form.number name="opening_qty" :label="__('items.fields.opening_qty')" :decimals="3" :help="__('items.help.opening_qty')" />
                    <x-form.number name="opening_rate" :label="__('items.fields.opening_rate')" :decimals="4" :help="__('items.help.opening_rate')" />
                    <x-form.text type="date" name="opening_date" :label="__('items.fields.opening_date')" :value="$today" :max="$today" />
                </div>
                @if ($errors->has('opening_rate') && old('opening_qty'))
                    <label class="mt-3 flex items-start gap-2 rounded-xl bg-amber-50 p-3 text-sm cursor-pointer">
                        <input type="checkbox" name="opening_zero_ok" value="1" class="mt-1 h-4 w-4 accent-amber-600 shrink-0">
                        <span>{{ __('items.zero_price_ok') }}</span>
                    </label>
                @endif
            </div>
        @endif
    </section>

    <section class="card" aria-labelledby="more-title">
        <h2 id="more-title" class="font-semibold mb-3">{{ __('items.section_more') }}</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.text name="brand" :label="__('items.fields.brand')" :value="$item->brand()" maxlength="60" />
            <x-form.text name="pack_size" :label="__('items.fields.pack_size')" :value="$item->packSize()" maxlength="30" :help="__('items.help.pack_size')" />
            <div class="sm:col-span-2" data-registration-field @unless ($showRegistration) hidden @endunless>
                <x-form.text name="registration_no" :label="__('items.fields.registration_no')" :value="$item->registration_no" maxlength="60" :help="__('items.help.registration_no')" />
            </div>
        </div>
    </section>

    <div class="flex flex-wrap gap-2">
        <button type="submit" class="btn-primary">{{ __('items.save') }}</button>
        <a href="{{ $item->exists ? route('panel.items.show', $item) : route('panel.items.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
    </div>
</div>

<aside class="card h-fit text-sm text-gray-600">
    <h2 class="font-semibold text-gray-900">{{ __('items.tips_title') }}</h2>
    <ul class="mt-2 list-disc pl-5 space-y-1.5">
        @foreach (__('items.tips') as $tip)
            <li>{{ $tip }}</li>
        @endforeach
    </ul>
</aside>

<script>
    (() => {
        const form = document.querySelector('[data-item-form]');
        if (!form) return;
        const stock = form.querySelector('[data-stock]');
        const reg = form.querySelector('[data-registration-field]');
        const needs = JSON.parse(form.dataset.registration || '[]');
        form.querySelectorAll('[data-kind]').forEach((radio) => radio.addEventListener('change', () => {
            if (stock) stock.hidden = radio.value === 'service';
        }));
        const category = form.querySelector('[data-category]');
        if (category && reg) category.addEventListener('change', () => { reg.hidden = !needs.includes(category.value) && !reg.querySelector('input').value; });
    })();
</script>
