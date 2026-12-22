{{-- M21.01 The code field of the bag and the checkout, with the codes already in. $inside: it stands in the checkout's own form, so its buttons send that form elsewhere. Needs $cart (ShopBag::make). Added by hand (batch 18). --}}
@php use App\Modules\Coupons\Support\Coupons; $inside ??= false; @endphp
@if (Coupons::on(false) || Coupons::on(true) || $cart['codes'] !== [])
    <div class="mt-4 border-t border-gray-100 pt-4 text-sm">
        @foreach ($cart['codes'] as $code => $said)
            <div class="mb-2 flex items-start justify-between gap-3">
                <p class="min-w-0"><span class="font-mono font-medium">{{ $code }}</span> <span @class(['block text-xs', 'text-emerald-700' => $said['ok'], 'text-red-700' => ! $said['ok']])>{{ $said['text'] }}</span></p>
                @if ($inside)
                    <button type="submit" name="remove_code" value="{{ $code }}" formaction="{{ route('shop.coupon.remove') }}" formnovalidate class="shrink-0 text-xs font-medium text-red-700 hover:underline">{{ __('coupon.bag.remove') }}</button>
                @else
                    <form method="POST" action="{{ route('shop.coupon.remove') }}">@csrf<input type="hidden" name="remove_code" value="{{ $code }}"><button type="submit" class="shrink-0 text-xs font-medium text-red-700 hover:underline">{{ __('coupon.bag.remove') }}</button></form>
                @endif
            </div>
        @endforeach
        @unless ($inside)<form method="POST" action="{{ route('shop.coupon.add') }}">@csrf @endunless
            @if ($inside)<input type="hidden" name="at_checkout" value="1">@endif
            <label for="coupon_code" class="font-medium text-gray-700">{{ __('coupon.bag.label') }}</label>
            <div class="mt-1 flex gap-2">
                <input id="coupon_code" type="text" name="coupon_code" maxlength="30" autocomplete="off" autocapitalize="characters" class="input h-10 min-w-0 flex-1 uppercase" @error('coupon_code') aria-invalid="true" @enderror>
                <button type="submit" data-coupon-add @if ($inside) formaction="{{ route('shop.coupon.add') }}" formnovalidate @endif class="btn-secondary h-10 shrink-0 justify-center px-4">{{ __('coupon.bag.add') }}</button>
            </div>
            @error('coupon_code')<p class="error">{{ $message }}</p>@enderror
        @unless ($inside)</form>@endunless
    </div>
@endif
