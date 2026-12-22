{{-- M22.05 The state as a chip. @include('area_messages::partials.state', ['message' => $message]) Added by hand (batch 18). --}}
<span @class([
    'whitespace-nowrap rounded-full px-2 py-0.5 text-xs',
    'bg-gray-100 text-gray-700' => in_array($message->state, ['draft', 'cancelled'], true),
    'bg-amber-50 text-amber-800' => $message->state === 'asked',
    'bg-sky-50 text-sky-700' => in_array($message->state, ['approved', 'sending'], true),
    'bg-rose-50 text-rose-700' => $message->state === 'stopped',
    'bg-emerald-50 text-emerald-700' => $message->state === 'done',
])>{{ __('area_messages.states.'.$message->state) }}</span>
