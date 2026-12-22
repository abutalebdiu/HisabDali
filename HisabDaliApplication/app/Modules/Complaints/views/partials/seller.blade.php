{{-- M20.01 On the seller's order page: complaints about it. Needs $order. Added by hand (batch 15). --}}
@php $made = App\Modules\Complaints\Support\Complaints::of($order); @endphp
@if ($made->isNotEmpty())
    <section @class(['card text-sm', 'border-amber-300 bg-amber-50' => $made->first()->isOpen()])>
        <h2 class="font-semibold">{{ __('complaint.panel.on_order') }}</h2>
        <ul class="mt-2 space-y-1">
            @foreach ($made as $row)
                <li class="flex flex-wrap items-center gap-2"><a href="{{ route('panel.complaints.show', $row->number) }}" class="btn-link !px-0 font-mono">{{ $row->number }}</a> {{ $row->kindLabel() }} @include('complaints::partials.state', ['complaint' => $row])</li>
            @endforeach
        </ul>
        @if ($made->first()->isOpen() && $order->payment_method !== 'cod')<p class="mt-2 text-xs text-gray-600">{{ __('complaint.panel.money_waits') }}</p>@endif
    </section>
@endif
