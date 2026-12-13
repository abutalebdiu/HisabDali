{{--
    M13.06 Stock still held from a crop cycle (MSG-M13.06-03): never part of
    the profit. Variable: $items (list of item_id, name, qty, value). Added by hand.
--}}
@php use App\Support\Display; use App\Modules\Stock\Support\Num; use App\Modules\Stock\Support\StockQty; $biz = \App\Support\Access\CurrentBusiness::get(); @endphp
@foreach ($items as $s)
    @php $item = \App\Modules\Items\Models\Item::query()->find($s['item_id']); @endphp
    <p class="text-xs text-amber-900 bg-amber-50 rounded-lg px-2 py-1 mt-1">{{ __('profit_loss.msg.stock_note', [
        'qty' => $s['name'].' '.($item ? StockQty::text($item, Num::format($s['qty'], 3), $biz) : Display::quantity(Num::format($s['qty'], 3))),
        'value' => \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) ($s['value'])),
    ]) }}</p>
@endforeach
