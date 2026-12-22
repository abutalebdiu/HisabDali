{{-- M20.02 On the seller's order and return pages: disputes about the order. Needs $order. Added by hand (batch 16). --}}
@php $rows = App\Modules\Disputes\Support\Disputes::of($order); @endphp
@if ($rows->isNotEmpty())
    <section @class(['card text-sm', 'border-amber-300 bg-amber-50' => ! $rows->first()->isOver()])>
        <h2 class="font-semibold">{{ __('dispute.panel.on_order') }}</h2>
        <ul class="mt-2 space-y-1">
            @foreach ($rows as $row)
                <li class="flex flex-wrap items-center gap-2"><a href="{{ route('panel.disputes.show', $row->number) }}" class="btn-link !px-0 font-mono">{{ $row->number }}</a> {{ $row->wantsLabel() }} @include('disputes::partials.state', ['dispute' => $row])</li>
            @endforeach
        </ul>
        @if ($rows->first()->isUndecided() && $order->isOnline())<p class="mt-2 text-xs text-gray-600">{{ __('dispute.panel.money_waits') }}</p>@endif
    </section>
@endif
