{{--
    How a buyer gets a seller's product (M16.03, M15.06): sent home with the real charge for their place, or picked up
    where and when the seller says; and why it is not sent, when it is not. Needs $ways (DeliveryOptions::for),
    $whyNoDelivery, $district, $product. Added by hand (batch 13).
--}}
@php
    use App\Modules\Settings\ShopRules; use App\Modules\Storefront\Support\BuyerArea; use App\Support\Display; use App\Support\Site\ShopCatalog;
    $send = $ways['delivery'] ?? null;
    $pickup = $ways['pickup'] ?? null;
    $ready = fn (int $hours) => $hours < 24 || $hours % 24 !== 0 ? __('storefront.ways.ready_hours', ['count' => Display::number($hours)]) : __('storefront.ways.ready_days', ['count' => Display::number(intdiv($hours, 24))]);
@endphp
<div class="mt-6 rounded-xl bg-gray-50 p-4">
    <p class="text-sm font-semibold text-gray-900">{{ __('storefront.ways.title') }}</p>
    <ul class="mt-3 space-y-3 text-sm text-gray-700">
        <li class="flex gap-3">
            <span @class(['shrink-0', 'text-emerald-700' => $send, 'text-gray-400' => ! $send])>@include('site.partials.icon', ['name' => 'truck', 'class' => 'h-5 w-5'])</span>
            <div class="min-w-0 flex-1">
                @if ($send === null)
                    <p>{{ $product['scope'] === 'pickup' ? __('storefront.ways.not_sent') : __('seller_order.no_delivery.'.$whyNoDelivery) }}</p>
                @elseif ($send['needs_place'])
                    <p class="font-medium text-gray-900">{{ __('storefront.ways.send') }}: {{ ShopCatalog::scopeLabel($product) }}</p>
                    <p class="mt-0.5 text-xs text-gray-500">{{ __('site.shop.pick_for_charge') }}</p>
                @else
                    <p class="font-medium text-gray-900">{{ __('storefront.ways.send_to', ['place' => BuyerArea::label()]) }}:
                        <span class="font-semibold text-emerald-700">{{ $send['charge_paisa'] === 0 ? __('site.shop.free') : ShopCatalog::taka($send['charge_paisa']) }}</span>
                        @if ($send['charge_paisa'] < $send['full_paisa'])<span class="text-xs text-gray-400 line-through">{{ ShopCatalog::taka($send['full_paisa']) }}</span>@endif
                    </p>
                @endif
                @if ($send !== null)
                    @if ($send['heavy_paisa'] > 0)<p class="mt-0.5 text-xs text-gray-500">{{ __('seller_order.heavy_included', ['amount' => ShopCatalog::taka($send['heavy_paisa'])]) }}</p>@endif
                    @if (($send['charge_paisa'] ?? 1) > 0 && $send['free_from_paisa'] !== null)
                        <p class="mt-0.5 font-medium text-emerald-800">{{ __('storefront.ways.free_from', ['amount' => ShopCatalog::taka($send['free_from_paisa'])]) }}</p>
                    @endif
                    @if (ShopRules::get('basis') === 'item')<p class="mt-0.5 text-xs text-gray-500">{{ __('site.shop.rule_per_item') }}</p>@endif
                    <p class="mt-0.5 text-xs text-gray-500">{{ $ready($send['ready_hours']) }}</p>
                @endif
            </div>
        </li>
        @if ($pickup !== null)
            <li class="flex gap-3 border-t border-gray-200 pt-3">
                <span class="shrink-0 text-emerald-700">@include('site.partials.icon', ['name' => 'pin', 'class' => 'h-5 w-5'])</span>
                <div class="min-w-0 flex-1">
                    <p class="font-medium text-gray-900">{{ __('storefront.ways.pickup') }}: <span class="font-semibold text-emerald-700">{{ __('storefront.ways.no_charge') }}</span></p>
                    @if ($pickup['place'])<p class="mt-0.5 break-words">{{ $pickup['place'] }}</p>@endif
                    @if ($pickup['days'] !== [] || $pickup['opens'])
                        <p class="mt-0.5 text-xs text-gray-500">{{ collect([
                            $pickup['days'] === [] ? null : (count($pickup['days']) === 7 ? __('seller_store.public.every_day') : collect($pickup['days'])->map(fn ($d) => __('seller_store.days.'.$d))->join(', ')),
                            $pickup['opens'] && $pickup['closes'] ? Display::digits($pickup['opens'].' – '.$pickup['closes']) : null,
                        ])->filter()->join(', ') }}</p>
                    @endif
                    @if ($pickup['note'])<p class="mt-0.5 break-words text-xs text-gray-500">{{ $pickup['note'] }}</p>@endif
                    @if ($send === null)<p class="mt-0.5 text-xs text-gray-500">{{ $ready($pickup['ready_hours']) }}</p>@endif
                </div>
            </li>
        @endif
    </ul>
</div>
