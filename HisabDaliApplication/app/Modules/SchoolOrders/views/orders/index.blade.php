{{-- M66.03 Orders of schools: to deliver (needed first on top), to bill, done. Needs $orders, $figures, $tab, $counts, $any, $mayManage, $formats. Written by hand (batch 39). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('school_orders.title')">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('school_orders.title') }}</h1>@if ($mayManage)<a href="{{ route($any ? 'panel.school_orders.create' : 'panel.schools.create') }}" class="btn-primary">+ {{ __($any ? 'school_orders.order.add' : 'school_orders.school.add') }}</a>@endif</div>
    @include('school_orders::partials.nav', ['at' => 'orders'])
    @if (! $any)
        <p class="card max-w-2xl text-gray-600">{{ __('school_orders.index.start') }}</p>
    @else
        <div class="mb-3 flex flex-wrap gap-2 text-sm print:hidden" role="group">@foreach (\App\Modules\SchoolOrders\Support\OrderBook::TABS as $t)<a href="{{ route('panel.school_orders.index', ['tab' => $t]) }}" @if ($t === $tab) aria-current="true" @endif @class(['rounded-lg border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $t === $tab, 'border-gray-200 bg-white text-gray-600' => $t !== $tab])>{{ __('school_orders.tabs.'.$t) }}@isset ($counts[$t]) ({{ Display::number($counts[$t]) }})@endisset</a>@endforeach</div>
        @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.school_orders.index', ['tab' => $tab, 'export' => $f])])
        @if ($orders->isEmpty())<p class="card text-gray-600">{{ __('school_orders.index.none') }}</p>@else
            <ul class="card divide-y divide-gray-100 !py-1">@foreach ($orders as $order)<li class="py-3">@include('school_orders::partials.order', ['of' => $figures[$order->id]])</li>@endforeach</ul>
            <div class="mt-4">{{ $orders->links() }}</div>
        @endif
    @endif
</x-layouts.panel>
