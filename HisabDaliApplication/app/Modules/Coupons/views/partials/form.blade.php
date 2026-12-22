{{-- M21.01 The form of a coupon. Needs $coupon, $fixed (only name, last day and limits change), $categories, $products (null: HisabDali's own), $picked, $limit, $area. Added by hand (batch 18). --}}
@php
    use App\Modules\Stock\Support\Num; use App\Support\Display;
    $plain = fn (?int $n) => $n === null ? null : rtrim(rtrim(Num::format($n, 2), '0'), '.');
@endphp
@error('coupon')<p class="mb-4 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
@if ($limit !== null)<p class="mb-4 max-w-3xl rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('shop_offer.your_limit', ['max' => Display::digits(rtrim(rtrim(number_format($limit, 2, '.', ''), '0'), '.'))]) }}</p>@endif
<form method="POST" action="{{ $coupon->exists ? route($area.'.coupons.update', $coupon) : route($area.'.coupons.store') }}" class="card grid max-w-3xl gap-4 sm:grid-cols-2" novalidate>
    @csrf
    @if ($coupon->exists)@method('PUT')@endif
    <x-form.text name="name" :label="__('coupon.fields.name')" :value="$coupon->name" maxlength="100" required />
    @if ($fixed)
        <p class="self-center text-sm text-gray-600"><span class="font-mono text-base font-medium text-gray-900">{{ $coupon->code }}</span> · {{ $coupon->offLabel() }}. {{ __('coupon.help.fixed') }}</p>
        @foreach (['code' => $coupon->code, 'kind' => $coupon->kind, 'percent' => $plain($coupon->percent_bp), 'off' => $plain($coupon->off_paisa), 'max_off' => $plain($coupon->max_off_paisa), 'min_items' => $plain($coupon->min_items_paisa),
            'category_id' => $coupon->category_id, 'starts_on' => $coupon->starts_on->format('Y-m-d'), 'first_order' => $coupon->first_order ? 1 : 0, 'scope' => $coupon->scope] as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
        @foreach ($picked as $id)<input type="hidden" name="listings[]" value="{{ $id }}">@endforeach
    @else
        <x-form.text name="code" :label="__('coupon.fields.code')" :value="$coupon->code" maxlength="20" :help="__('coupon.help.code')" autocapitalize="characters" autocomplete="off" required />
        <x-form.select name="kind" :label="__('coupon.fields.kind')" :value="$coupon->kind" :options="__('shop_offer.kinds')" required />
        <x-form.number name="percent" :label="__('coupon.fields.percent')" :value="$plain($coupon->percent_bp)" />
        <x-form.number name="off" :label="__('coupon.fields.off')" :value="$plain($coupon->off_paisa)" :help="__('coupon.help.off')" />
        <x-form.number name="max_off" :label="__('coupon.fields.max_off')" :value="$plain($coupon->max_off_paisa)" :help="__('coupon.help.max_off')" />
        <x-form.number name="min_items" :label="__('coupon.fields.min_items')" :value="$plain($coupon->min_items_paisa ?: null)" :help="__('coupon.help.min_items')" />
        <x-form.select name="category_id" :label="__('coupon.fields.category_id')" :value="$coupon->category_id" :options="$categories" :help="__('coupon.help.category')" />
        <x-form.date name="starts_on" :label="__('coupon.fields.starts_on')" :value="$coupon->starts_on?->format('Y-m-d')" required />
    @endif
    <x-form.date name="ends_on" :label="__('coupon.fields.ends_on')" :value="$coupon->ends_on?->format('Y-m-d')" :help="__('coupon.help.ends_on')" required />
    <x-form.number name="max_uses" :label="__('coupon.fields.max_uses')" :value="$coupon->max_uses" :decimals="0" :help="__('coupon.help.max_uses')" />
    <x-form.number name="per_buyer" :label="__('coupon.fields.per_buyer')" :value="$coupon->per_buyer" :decimals="0" required />
    @if ($products === null)<x-form.number name="budget" :label="__('coupon.fields.budget')" :value="$plain($coupon->budget_paisa)" :help="__('coupon.help.budget')" required />@endif
    @unless ($fixed)<x-form.checkbox name="first_order" :label="__('coupon.fields.first_order')" :checked="(bool) $coupon->first_order" />@endunless
    <x-form.checkbox name="is_public" :label="__('coupon.fields.is_public')" :checked="(bool) $coupon->is_public" :help="__('coupon.help.is_public')" />
    @if ($products !== null && ! $fixed)
        <div class="sm:col-span-2"><x-form.select name="scope" :label="__('coupon.fields.scope')" :value="$coupon->scope" :options="__('shop_offer.scopes')" required /></div>
        @if ($products !== [])<x-form.checkboxes name="listings" :label="__('coupon.fields.listings')" :options="$products" :value="$picked" :help="__('coupon.help.listings')" />@endif
    @endif
    <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button></div>
</form>
