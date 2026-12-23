{{-- M43.03 One order on the board. Needs $order, $steps, $may. Added by hand (batch 27). --}}
<li id="o-{{ $order->getKey() }}" class="px-3 py-3 sm:px-4">
    <a href="{{ route('panel.laundry_work.show', $order) }}" class="block hover:underline">
        <span class="flex flex-wrap items-baseline justify-between gap-x-3">
            <span class="font-medium"><span class="text-lg font-semibold">{{ $order->number() }}</span> {{ $order->customer_name }}@if ($order->express) <span class="rounded-full bg-violet-100 px-2 text-xs font-medium text-violet-800">{{ __('laundry_work.express') }}</span>@endif</span>
            <span @class(['text-sm', 'font-medium text-rose-700' => $order->isLate(), 'text-gray-600' => ! $order->isLate()])>{{ $order->state === 'ready' && $order->ready_at ? __('laundry_work.ready_since', ['day' => \App\Support\Display::date($order->ready_at->setTimezone('Asia/Dhaka'))]) : $order->dueText() }}</span>
        </span>
        <span class="block text-sm text-gray-600">{{ $order->lines->map(fn ($l) => $l->label().' '.$l->qtyText())->implode(', ') }}</span>
    </a>
    @include('laundry_work::partials.progress')
    @if ($order->notes)<span class="block text-xs text-gray-600">{{ $order->notes }}</span>@endif
    @if ($may)<div class="mt-2">@include('laundry_work::partials.buttons', ['to' => 'board'])</div>@endif
</li>
