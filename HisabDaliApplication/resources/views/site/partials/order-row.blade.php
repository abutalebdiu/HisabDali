{{-- One order on My account and My orders (M17.03): number, date, sellers, goods, total and state. Needs $order (ShopOrder with parts.lines and parts.business). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $lines = $order->parts->flatMap->lines;
    $sellers = $order->parts->map(fn ($p) => $p->business?->name)->filter()->unique();
@endphp
<li>
    <a href="{{ route('shop.order', $order->number) }}" class="-mx-2 flex items-center gap-3 rounded-xl px-2 py-4 hover:bg-gray-50">
        <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-emerald-50 text-emerald-700">@include('site.partials.icon', ['name' => 'box', 'class' => 'h-6 w-6'])</span>
        <span class="min-w-0 flex-1">
            <span class="flex flex-wrap items-center gap-2 font-semibold text-gray-900"><span class="font-mono">{{ $order->number }}</span> @include('shop_orders::partials.status', ['status' => $order->status()])</span>
            <span class="mt-0.5 block truncate text-sm text-gray-600">{{ $sellers->first() }}@if ($sellers->count() > 1) +{{ Display::number($sellers->count() - 1) }}@endif · {{ $lines->first()?->title() }}@if ($lines->count() > 1) +{{ Display::number($lines->count() - 1) }}@endif</span>
            <span class="block text-xs text-gray-500">{{ Display::date($order->placed_at->copy()->timezone('Asia/Dhaka')) }} · {{ __('account.orders.items', ['count' => Display::number($lines->count())]) }} · <span class="font-medium text-gray-900">{{ Money::show($order->total_paisa) }}</span></span>
        </span>
        <span class="shrink-0 text-gray-400">@include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</span>
    </a>
</li>
