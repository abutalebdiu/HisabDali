{{-- M16.05 What lies on the table now. Needs $offer; $facts (line id => now, stock, lowest) for the seller. Added by hand (batch 17). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; $total = 0; $all = true; @endphp
<ul class="divide-y divide-gray-100 text-sm">
    @foreach ($offer->lines as $line)
        @php $on = $line->can_give && (! in_array($offer->state, ['agreed', 'done'], true) || $line->agreed); $amount = $line->amountPaisa(); $total += $on ? (int) $amount : 0; $all = $all && (! $on || $amount !== null); $fact = ($facts ?? [])[(string) $line->id] ?? null; @endphp
        <li @class(['flex items-start justify-between gap-3 py-3', 'text-gray-400' => ! $on])>
            <span class="min-w-0"><span class="block break-words font-medium">{{ $line->name }}</span>
                @if ($line->words && $line->words !== $line->name)<span class="block break-words text-xs">{{ __('price_offer.in_words') }}: {{ $line->words }}</span>@endif
                @if ($line->qty !== null)<span class="block text-gray-600">{{ $line->qtyText() }}@if ($line->rate_paisa !== null) × {{ Money::show($line->rate_paisa) }}@endif</span>@endif
                @if ($line->shop_rate_paisa !== null && $line->rate_paisa !== $line->shop_rate_paisa)<span class="block text-xs text-gray-500">{{ __('price_offer.shop_price', ['price' => Money::show($line->shop_rate_paisa)]) }}</span>@endif
                @if (! $line->can_give)<span class="block text-xs">{{ __('price_offer.not_given') }}</span>@endif
                @if ($line->used_at && $line->order)<span class="block text-xs text-emerald-700">{{ __('price_offer.ordered_as', ['number' => $line->order->number]) }}</span>@endif
                @if ($fact)
                    <span class="block text-xs text-gray-500">{{ __('price_offer.panel.stock', ['qty' => $fact['stock']]) }}</span>
                    @if ($fact['lowest'] !== null && Access::allows('commerce.seller.offer.update'))<span @class(['block text-xs', 'font-medium text-amber-800' => $line->rate_paisa !== null && $line->rate_paisa < $fact['lowest'], 'text-gray-500' => $line->rate_paisa === null || $line->rate_paisa >= $fact['lowest']])>{{ __('price_offer.panel.lowest', ['price' => Money::show($fact['lowest'])]) }}</span>@endif
                @endif</span>
            <span class="shrink-0 font-medium">{{ $amount === null ? '—' : Money::show($amount) }}</span>
        </li>
    @endforeach
</ul>
@if ($all && $total > 0)<p class="flex justify-between border-t border-gray-200 pt-3 text-sm font-semibold"><span>{{ __('price_offer.total') }}</span><span>{{ Money::show($total) }}</span></p>@endif
<p class="mt-1 text-xs text-gray-500">{{ __('price_offer.no_delivery') }}</p>
