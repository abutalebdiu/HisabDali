{{-- M81.13 The two ways to write things on a list of goods: many at once, or one with its state and a picture. Needs $action, $side (buyer or provider). Added by hand (batch 24). --}}
@php $g = fn (string $key) => __('service_warranty.goods.'.$key); $one = $errors->hasAny(['goods_name', 'goods_quantity', 'goods_state', 'goods_note', 'goods_value', 'goods_photo']); @endphp
<form method="POST" action="{{ $action }}" class="mt-4 max-w-md space-y-3" novalidate>
    @csrf
    <x-form.textarea name="goods_many" :label="$g('many')" :help="$g('many_help')" maxlength="6000" rows="4" :placeholder="$g('many_sample')" required />
    <button type="submit" class="btn-secondary h-12 w-full sm:w-auto">{{ $g('add_many') }}</button>
</form>
<details class="mt-3" @if ($one) open @endif>
    <summary class="flex h-12 cursor-pointer items-center text-sm font-medium text-gray-700 hover:text-gray-900">{{ $g('one') }}</summary>
    <form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="mt-2 max-w-md space-y-3" novalidate>
        @csrf
        <x-form.text name="goods_name" :label="$g('name')" maxlength="100" required />
        <x-form.number name="goods_quantity" :label="$g('quantity')" value="1" :decimals="0" required />
        <x-form.select name="goods_state" :label="$g('state')" value="good" :options="$g('states')" required />
        <x-form.text name="goods_note" :label="$g('note')" maxlength="200" />
        @if ($side === 'buyer')<x-form.number name="goods_value" :label="$g('value')" :help="$g('value_help')" />@endif
        <div><label for="goods_photo" class="label">{{ $g('photo') }}</label><input type="file" id="goods_photo" name="goods_photo" accept=".jpg,.jpeg,.png,.webp" class="block w-full text-sm">@error('goods_photo')<p class="error">{{ $message }}</p>@enderror</div>
        <button type="submit" class="btn-secondary h-12 w-full sm:w-auto">{{ $g('add') }}</button>
    </form>
</details>
