{{-- M43.01 When it is due, express, discount and the note, for a new order and for a change. Needs $order (or null), $look, $hasRules. Added by hand (batch 27). --}}
@php use App\Modules\LaundryPrices\Support\LaundryWords; $type = old('discount_type', $order?->discount_type ?? 'amount'); @endphp
<section class="card mb-4">
    <h2 class="mb-2 font-semibold">{{ __('laundry_orders.form.when') }}</h2>
    <div class="grid grid-cols-2 gap-3">
        <x-form.date name="due_on" :label="__('laundry_orders.form.due_on')" :value="$order?->due_on?->toDateString()" />
        <div><label for="due_time" class="label">{{ __('laundry_orders.form.due_time') }}</label><input type="time" id="due_time" name="due_time" value="{{ old('due_time', LaundryWords::clock($order?->due_at)) }}" @class(['input', 'input-error' => $errors->has('due_time')])>@error('due_time')<p class="error">{{ $message }}</p>@enderror</div>
    </div>
    @if ($order === null)<p class="help">{{ __('laundry_orders.form.due_help') }}</p>@endif
    <div class="mt-3"><x-form.checkbox name="express" :label="__('laundry_orders.form.express')" :checked="$order?->express ?? false" /></div>
    <input type="hidden" name="express_seen" value="{{ $look['express_paisa'] ?? old('express_seen') }}">
    <p class="help">{{ __($hasRules ? 'laundry_orders.form.express_help' : 'laundry_orders.form.express_none') }}</p>
</section>
<details class="card mb-4" @if (filled(old('discount_value', $order?->discount_value)) || filled(old('notes', $order?->notes)) || $errors->has('discount_value')) open @endif><summary class="cursor-pointer font-semibold">{{ __('laundry_orders.form.extra') }}</summary>
    <div class="mt-3 grid grid-cols-2 gap-3">
        <x-form.number name="discount_value" :label="__('laundry_orders.form.discount')" :value="$order?->discount_value === null ? null : rtrim(rtrim((string) $order->discount_value, '0'), '.')" />
        <div><label for="discount_type" class="label">&nbsp;</label><select id="discount_type" name="discount_type" class="input" aria-label="{{ __('laundry_orders.form.discount') }}">@foreach (['amount', 'percent'] as $k)<option value="{{ $k }}" @selected($type === $k)>{{ __('laundry_orders.form.'.$k) }}</option>@endforeach</select></div>
        <div class="col-span-2"><x-form.textarea name="notes" :label="__('laundry_orders.form.notes')" :value="$order?->notes" rows="2" maxlength="500" /></div>
    </div>
</details>
