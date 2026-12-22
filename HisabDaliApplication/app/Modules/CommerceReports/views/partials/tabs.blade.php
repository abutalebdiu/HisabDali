{{-- M23.05 From one report of online selling to another, the time kept: @include('commerce_reports::partials.tabs', ['key', 'period']). Only those the reader may open. Added by hand (batch 16). --}}
@php
    $tabs = array_filter([
        'commerce.seller.orders' => ['orders', 'panel.reports.online_orders', 'commerce.seller.order.view'],
        'commerce.seller.commission' => ['commission', 'panel.reports.online_commission', 'commerce.seller.dues.view'],
        'commerce.seller.settlement' => ['settlement', 'panel.reports.online_settlement', 'commerce.seller.dues.view'],
        'commerce.seller.door_money' => ['door_money', 'panel.reports.online_door_money', 'commerce.seller.order.view'],
    ], fn (array $t) => \App\Support\Access\Access::allows($t[2]));
@endphp
<nav class="flex gap-1 overflow-x-auto mb-4 -mx-1 px-1" aria-label="{{ __('commerce_reports.tabs.label') }}">
    @foreach ($tabs as $k => [$word, $route])
        <a href="{{ route($route, $period->query()) }}"
           @class(['whitespace-nowrap rounded-lg px-3 py-1.5 text-sm', 'bg-emerald-50 text-emerald-700 font-medium' => $key === $k, 'text-gray-600 hover:bg-gray-100' => $key !== $k])
           @if ($key === $k) aria-current="page" @endif>{{ __('commerce_reports.tabs.'.$word) }}</a>
    @endforeach
</nav>
