{{-- One past order on My account and My orders: number, date, seller, items, total, status and the next step. --}}
@php
    use App\Support\Display; use App\Support\Site\SampleCatalog as C;
    $tone = ['taken' => 'bg-sky-50 text-sky-700', 'packed' => 'bg-amber-50 text-amber-700', 'on_the_way' => 'bg-indigo-50 text-indigo-700', 'delivered' => 'bg-emerald-50 text-emerald-700', 'cancelled' => 'bg-gray-100 text-gray-600'][$order['status']];
    $count = array_sum(array_column($order['items'], 2));
@endphp
<li class="flex flex-col gap-3 py-4 sm:flex-row sm:items-center">
    <span class="flex shrink-0 -space-x-2" aria-hidden="true">
        @foreach (array_slice($order['items'], 0, 3) as $item)
            <span class="grid h-11 w-11 place-items-center rounded-xl bg-emerald-50 text-2xl ring-2 ring-white">{{ $item[0] }}</span>
        @endforeach
    </span>
    <div class="min-w-0 flex-1">
        <p class="font-semibold text-gray-900">{{ $order['number'] }} <span class="ml-1 rounded-full px-2 py-0.5 text-xs font-medium {{ $tone }}">{{ __('account.orders.statuses.'.$order['status']) }}</span></p>
        <p class="mt-0.5 truncate text-sm text-gray-600">{{ C::t($order['seller']) }} · {{ C::t($order['items'][0][1]) }}@if (count($order['items']) > 1) +{{ Display::number(count($order['items']) - 1) }}@endif</p>
        <p class="text-xs text-gray-500">{{ Display::date(new DateTimeImmutable($order['date'])) }} · {{ __('account.orders.items', ['count' => Display::number($count)]) }} · <span class="font-medium text-gray-900">৳{{ Display::number(number_format($order['total'])) }}</span></p>
    </div>
    <div class="flex shrink-0 gap-2">
        @if (in_array($order['status'], ['taken', 'packed', 'on_the_way'], true))
            <a href="{{ route('shop.track', ['number' => $order['number']]) }}" class="btn-primary h-9 justify-center px-4 text-sm">{{ __('account.orders.track') }}</a>
        @else
            <a href="{{ route('shop.products') }}" class="btn-secondary h-9 justify-center px-4 text-sm">{{ __('account.orders.reorder') }}</a>
        @endif
    </div>
</li>
