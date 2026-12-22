{{-- M21.01 Coupons of one side with their figures. Needs $coupons, $state, $figures, $area (panel, admin), $may. Added by hand (batch 18). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
@if ($coupons->isEmpty())
    <p class="card text-gray-600">{{ __('coupon.empty') }}</p>
@else
    <ul class="space-y-3">
        @foreach ($coupons as $coupon)
            @php $f = $figures[(string) $coupon->id] ?? null; @endphp
            <li class="card flex flex-wrap items-start gap-3 text-sm">
                <div class="min-w-0 flex-1">
                    <p class="font-medium"><span class="font-mono text-base">{{ $coupon->code }}</span> · {{ $coupon->name }} <span class="ml-1 rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700">{{ $coupon->offLabel() }}</span></p>
                    <p class="text-gray-600">{{ Display::date($coupon->starts_on) }} – {{ Display::date($coupon->ends_on) }} · {{ __('coupon.shown.'.($coupon->is_public ? 'yes' : 'no')) }}</p>
                    <p class="text-gray-600">{{ collect([
                        $coupon->min_items_paisa > 0 ? __('coupon.min', ['min' => Money::show($coupon->min_items_paisa)]) : null,
                        $coupon->category ? $coupon->category->label() : null,
                        $coupon->scope === 'listings' ? __('shop_offer.products', ['count' => Display::number($coupon->listings_count)]) : null,
                        $coupon->first_order ? __('coupon.first') : null,
                        $coupon->max_uses ? __('coupon.of_uses', ['max' => Display::number($coupon->max_uses)]) : null,
                        $coupon->budget_paisa ? __('coupon.of_budget', ['max' => Money::show($coupon->budget_paisa)]) : null,
                    ])->filter()->join(' · ') }}</p>
                    <p class="text-gray-600">{{ __('shop_offer.figures', ['orders' => Display::number($f['orders'] ?? 0), 'sold' => Money::show($f['sold_paisa'] ?? 0), 'off' => Money::show($f['off_paisa'] ?? 0)]) }}@if (($f['open'] ?? 0) > 0) · {{ __('coupon.open', ['count' => Display::number($f['open'])]) }}@endif</p>
                    @if ($coupon->stopped_side === 'admin' && $coupon->stop_reason)<p class="text-red-700">{{ __('shop_offer.stopped_by_admin', ['reason' => $coupon->stop_reason]) }}</p>@endif
                </div>
                @if ($may && in_array($state, ['running', 'waiting'], true))
                    <a href="{{ route($area.'.coupons.edit', $coupon) }}" class="btn-link">{{ __('ui.edit') }}</a>
                    <form method="POST" action="{{ route($area.'.coupons.stop', $coupon) }}" onsubmit="return confirm(@js(__('shop_offer.stop_sure')))">@csrf<button type="submit" class="btn-link text-red-700">{{ __('shop_offer.stop') }}</button></form>
                @endif
            </li>
        @endforeach
    </ul>
    <div class="mt-4">{{ $coupons->links() }}</div>
@endif
