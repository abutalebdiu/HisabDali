{{-- M80.11 One order in a list of the poster's own. Needs $order with its payments; $title = true shows the ad's title as well. Added by hand (batch 20). --}}
<li class="py-2.5">
    <a href="{{ route('account.ad_orders.show', $order) }}" class="flex flex-wrap items-center justify-between gap-2 hover:text-emerald-700">
        <span class="min-w-0"><span class="font-medium">{{ $order->what() }}</span> · {{ $order->totalText() }}@if ($title ?? false)<span class="block truncate text-gray-600">{{ $order->ad_title }}</span>@endif<span class="block text-xs text-gray-500"><span class="font-mono">{{ $order->number }}</span> · {{ App\Modules\AdBoosts\Models\AdOrder::day($order->created_at) }}</span></span>
        @include('ad_boosts::partials.stage')
    </a>
</li>
