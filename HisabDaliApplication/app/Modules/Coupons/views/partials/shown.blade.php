{{-- M21.01 Codes the shop shows to everybody. Needs $business (or its id) and maybe $listing: only those for this product. Added by hand (batch 18). --}}
@php use App\Modules\Coupons\Support\Coupons; use App\Modules\Ledger\Support\Money; use App\Support\Display; $shown = Coupons::shown($business, $listing ?? null); @endphp
@if ($shown->isNotEmpty())
    <ul class="mt-4 space-y-2">
        @foreach ($shown as $c)
            <li class="rounded-xl border border-dashed border-red-300 bg-red-50 px-4 py-2 text-sm text-red-900">{{ __('coupon.public', ['code' => $c->code, 'off' => $c->offLabel()]) }}@if ($c->min_items_paisa > 0) {{ __('coupon.min', ['min' => Money::show($c->min_items_paisa)]) }}.@endif @if ($c->first_order){{ __('coupon.first') }}. @endif<span class="block text-xs text-red-800">{{ $c->isPlatform() ? __('coupon.from_hisabdali').' · ' : '' }}{{ __('shop_offer.until', ['date' => Display::date($c->ends_on)]) }}</span></li>
        @endforeach
    </ul>
@endif
