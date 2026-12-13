{{-- M07.01 A worker's balance: "বাকি ৳…" (the farm owes the worker) or "অগ্রিম ৳…" (paid more than the wages). --}}
@php $balance = (int) $balance; @endphp
@if ($balance > 0)
    <span class="shrink-0 whitespace-nowrap rounded-full bg-rose-50 text-rose-700 px-2 py-0.5 text-xs font-medium">{{ __('workers.owed', ['amount' => \App\Modules\Ledger\Support\Money::show($balance)]) }}</span>
@elseif ($balance < 0)
    <span class="shrink-0 whitespace-nowrap rounded-full bg-emerald-50 text-emerald-700 px-2 py-0.5 text-xs font-medium">{{ __('workers.advance', ['amount' => \App\Modules\Ledger\Support\Money::show($balance)]) }}</span>
@else
    <span class="shrink-0 whitespace-nowrap rounded-full bg-gray-100 text-gray-600 px-2 py-0.5 text-xs">{{ __('workers.settled') }}</span>
@endif
