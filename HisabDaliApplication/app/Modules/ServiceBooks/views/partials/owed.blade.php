{{-- M81.11 Bills buyers have not paid yet, with a button to the booking. Needs $owed (ServiceMoney::owed), $links. Added by hand (batch 23). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Support\Display; @endphp
<ul class="divide-y divide-gray-100 text-sm">
    @foreach ($owed['bills'] as $bill)
        <li class="flex items-center justify-between gap-3 py-2">
            <span class="min-w-0"><span class="block font-medium">{{ $bill->booking->buyer_name }}</span><span class="block text-gray-600 break-words">{{ $bill->booking->words() }} · {{ W::time($bill->issued_at) }}</span><span class="font-mono text-xs text-gray-500">{{ $bill->booking->number }}</span></span>
            <span class="text-right"><span class="block whitespace-nowrap font-semibold text-amber-800">{{ Money::show($bill->left()) }}</span>@if ($links)<a href="{{ route('panel.service_bookings.show', $bill->booking->number) }}#bill" class="btn-secondary mt-1">{{ __('service_books.money.open') }}</a>@endif</span>
        </li>
    @endforeach
</ul>
@if ($owed['count'] > $owed['bills']->count())<p class="mt-2 text-xs text-gray-600">{{ __('service_books.money.more', ['count' => Display::number($owed['count'] - $owed['bills']->count())]) }}</p>@endif
