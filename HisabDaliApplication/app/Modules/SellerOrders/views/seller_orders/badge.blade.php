{{-- The state of an online order in one colour. Needs $order. Added by hand (batch 12). --}}
<span @class(['shrink-0 rounded-full px-2 py-0.5 text-xs',
    'bg-amber-100 text-amber-900' => in_array($order->state, ['new', 'unpaid'], true),
    'bg-sky-100 text-sky-900' => in_array($order->state, ['accepted', 'packed'], true),
    'bg-emerald-100 text-emerald-800' => in_array($order->state, ['handed_over', 'delivered', 'picked_up'], true),
    'bg-gray-200 text-gray-700' => in_array($order->state, ['refused', 'cancelled', 'came_back'], true)])>{{ $order->stateLabel() }}</span>
