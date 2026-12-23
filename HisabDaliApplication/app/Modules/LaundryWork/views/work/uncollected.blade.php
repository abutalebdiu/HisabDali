{{-- M43.03 Ready for some days and still here, the oldest first. Needs $orders (paged), $days. Added by hand (batch 27). --}}
@php use App\Modules\LaundryWork\Support\WorkSteps; use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('service.laundry.work.manage'); @endphp
<x-layouts.panel :title="__('laundry_work.nav.uncollected')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('laundry_work.nav.uncollected') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('laundry_work.uncollected.help', ['days' => Display::number($days)]) }}</p>
    @include('laundry_work::partials.nav', ['at' => 'uncollected'])
    @if ($orders->isEmpty())
        <p class="card text-gray-600">{{ __('laundry_work.uncollected.none') }}</p>
    @else
        <ul class="card mb-4 divide-y divide-gray-100 !p-0">
            @foreach ($orders as $order)
                <li class="px-3 py-3 sm:px-4">
                    <a href="{{ route('panel.laundry_work.show', $order) }}" class="block hover:underline"><span class="text-lg font-semibold">{{ $order->number() }}</span> <span class="font-medium">{{ $order->customer_name }}</span><span class="block text-sm text-gray-600">{{ __('laundry_work.ready_since', ['day' => Display::date($order->ready_at->setTimezone('Asia/Dhaka'))]) }} · {{ __('laundry_work.days_ago', ['n' => Display::number((int) $order->ready_at->diffInDays(now()))]) }}</span></a>
                    @include('laundry_work::partials.progress')
                    <div class="mt-2 flex flex-wrap gap-2">
                        @if ($order->mobile)<a href="tel:{{ $order->mobile }}" class="btn-secondary">{{ __('laundry_work.call') }}<span class="sr-only">: {{ $order->customer_name }}</span></a>@endif
                        @if ($may)<a href="{{ route('panel.laundry_work.give', $order) }}" class="btn-secondary">{{ __('laundry_work.give.go') }}<span class="sr-only">: {{ $order->number() }}</span></a>@endif
                    </div>
                </li>
            @endforeach
        </ul>
        {{ $orders->links() }}
    @endif
</x-layouts.panel>
