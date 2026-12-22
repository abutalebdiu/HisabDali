{{--
    M09.05 Under an item's quantity on the stock pages: what is kept for
    orders, given to online, on the way, and short. Nothing when all are
    zero. Needs: $item, $online (a row of OnlineStock::numbers), $business.
    Written by hand (batch 11).
--}}
@php
    use App\Modules\Stock\Support\Num;
    use App\Modules\Stock\Support\StockQty;
    $say = fn (int $qty) => StockQty::text($item, Num::format($qty, 3), $business);
    $parts = array_filter([
        $online['reserved'] > 0 ? __('online_stock.on_stock_page.reserved', ['qty' => $say($online['reserved'])]) : null,
        $online['given'] > 0 ? __('online_stock.on_stock_page.given', ['qty' => $say($online['given'])]) : null,
        $online['on_way'] > 0 ? __('online_stock.on_stock_page.on_way', ['qty' => $say($online['on_way'])]) : null,
    ]);
@endphp
@if ($parts !== [])
    <span class="block text-xs text-gray-500">{{ implode(' · ', $parts) }}@if ($online['short'] > 0) <span class="text-rose-700 font-medium">· {{ __('online_stock.on_stock_page.short', ['qty' => $say($online['short'])]) }}</span>@endif</span>
@endif
