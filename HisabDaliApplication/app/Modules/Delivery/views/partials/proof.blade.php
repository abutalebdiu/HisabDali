{{--
    M19.02, M19.03 The buyer's code, inside the form that finishes an order
    (delivered or picked up); shows nothing when no code is asked for. Needs
    $order. Added by hand (batch 14).
--}}
@php
    use App\Modules\Delivery\Support\DeliverySettings; use App\Modules\Delivery\Support\DoorCodes;
    $needed = DoorCodes::needed($order);
    $locked = $needed && DoorCodes::isLocked(DoorCodes::of($order));
    $uid = 'proof_'.$order->getKey();
@endphp
@if ($needed)
    <div class="space-y-2 sm:col-span-2">
        @if ($locked)
            <p class="rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-900" role="alert">{{ __('seller_order.errors.code_locked') }}</p>
        @else
            <div class="max-w-xs">
                <x-form.text name="proof_code" :id="$uid.'_code'" :label="__('delivery.proof.code')" :help="__('delivery.proof.code_help')" inputmode="numeric" autocomplete="off" :maxlength="DeliverySettings::get('code_length')" />
            </div>
        @endif
        <details @if ($locked || $errors->has('proof_why') || filled(old('proof_why'))) open @endif>
            <summary class="btn-link !px-0 cursor-pointer text-sm">{{ __('delivery.proof.no_code') }}</summary>
            <div class="mt-2 max-w-xl"><x-form.text name="proof_why" :id="$uid.'_why'" :label="__('delivery.proof.why')" :help="__('delivery.proof.why_help')" :minlength="DeliverySettings::why()[0]" :maxlength="DeliverySettings::why()[1]" /></div>
        </details>
    </div>
@endif
