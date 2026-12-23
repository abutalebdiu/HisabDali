{{-- M43.01 One order in a list. Needs $order (with pieces_count). Added by hand (batch 27). --}}
@php use App\Modules\LaundryPrices\Support\LaundryWords; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<li><a href="{{ route('panel.laundry_orders.show', $order) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
    <span class="min-w-0"><span class="block font-medium"><span class="tabular-nums">{{ $order->number() }}</span>@if (filled($order->customer_name)) · {{ $order->customer_name }}@endif</span>
        <span class="block text-sm text-gray-700">{{ __('laundry_orders.n_pieces', ['n' => Display::number($order->pieces_count)]) }} · {{ __('laundry_orders.due_short', ['day' => LaundryWords::day($order->due_on).($order->due_at ? ', '.LaundryWords::time($order->due_at) : '')]) }}</span></span>
    <span class="flex shrink-0 flex-col items-end gap-1"><span class="text-sm font-medium">{{ Money::show($order->total_paisa) }}</span>@include('laundry_orders::partials.state')</span>
</a></li>
