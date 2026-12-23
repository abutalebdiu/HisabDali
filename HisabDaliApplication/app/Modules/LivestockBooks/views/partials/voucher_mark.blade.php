{{-- M30.02 On the page of a voucher: the purchase or sale of animals it belongs to. Needs $voucher. Added by hand (batch 25). --}}
@php $livestockTrade = \App\Modules\LivestockBooks\Support\TradeKeeper::tradeOf($voucher); @endphp
@if ($livestockTrade)<p class="mb-4 text-sm"><a href="{{ route('panel.livestock_books.trades.show', $livestockTrade) }}" class="btn-link !px-0">{{ __('livestock_books.trade.of_voucher') }}</a></p>@endif
