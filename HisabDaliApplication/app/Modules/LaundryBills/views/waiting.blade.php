{{-- M43.05 Orders that are ready or handed over and have no bill (/panel/laundry_bills/waiting). Needs $orders, $figures. Added by hand (batch 27). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; $can = Access::allows('service.laundry.bill.create'); @endphp
<x-layouts.panel :title="__('laundry_bills.nav.waiting')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('laundry_bills.nav.waiting') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('laundry_bills.waiting.intro') }}</p>
    @include('laundry_bills::partials.nav', ['at' => 'waiting'])
    @if ($orders->isEmpty())<p class="card text-gray-600">{{ __('laundry_bills.waiting.none') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 p-0">
            @foreach ($orders as $order)
                @php $f = $figures[(string) $order->getKey()]; @endphp
                <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                    <span class="min-w-0"><span class="font-medium">{{ __('laundry_bills.order', ['n' => $order->number()]) }}</span> · {{ $order->name() }}<span class="block text-sm text-gray-600">{{ Money::show($f['total']) }}@if ($f['advance'] > 0) · {{ __('laundry_bills.figures.advance') }} {{ Money::show($f['advance']) }}@endif</span></span>
                    @if ($can && ! $f['billed'])<a href="{{ route('panel.laundry_bills.create', ['order' => $order]) }}" class="btn-primary">{{ __('laundry_bills.waiting.make') }}</a>@endif
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $orders->links() }}</div>
    @endif
</x-layouts.panel>
