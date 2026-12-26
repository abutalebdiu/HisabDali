{{-- M60.01 One lot in a list. Needs $lot, $good; $named = say the name of the goods too. Added by hand (batch 36). --}}
@php
    use App\Modules\Lots\Support\LotView; use App\Support\Access\Access; use App\Support\Display;
    $days = $lot->daysLeft(); $over = $days !== null && $days < 0;
    $url = Access::allows('core.purchase.purchase.view') || $lot->source_type !== 'purchase' ? LotView::sourceUrl($lot) : null;
@endphp
<li class="flex items-start justify-between gap-3 py-2.5">
    <span class="min-w-0">
        @if ($named ?? false)<a href="{{ route('panel.feed_goods.show', $good->item_id) }}" class="block font-medium underline decoration-gray-300">{{ $good->item->name }}</a>@endif
        <span class="block">@allowed('core.inventory.lot.view')<a href="{{ route('panel.lots.show', $lot) }}" class="underline decoration-gray-300">{{ __('feed_goods.lots.lot', ['no' => $lot->lot_no]) }}</a>@else{{ __('feed_goods.lots.lot', ['no' => $lot->lot_no]) }}@endallowed</span>
        <span class="block text-xs text-gray-600">{{ implode(' · ', array_filter([$lot->party?->name ?? $good->companyLabel(), LotView::source($lot)])) }} @if ($url)<a href="{{ $url }}" class="btn-link !p-0 !text-xs">{{ __('ui.view') }}</a>@endif</span>
    </span>
    <span class="shrink-0 text-right"><span class="block font-medium">{{ \App\Modules\Stock\Support\StockQty::text($good->item, $lot->qty_balance) }}</span>
        <span @class(['block text-xs', 'text-rose-700' => $over, 'text-gray-600' => ! $over])>{{ $lot->expires_on ? Display::date($lot->expires_on) : __('feed_goods.no_expiry') }}@if ($days !== null && ! $over) · {{ __('feed_goods.lots.days_left', ['n' => Display::number($days)]) }}@endif</span></span>
</li>
