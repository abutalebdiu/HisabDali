{{-- M36.01 A call's status chip (and its error code). Added by hand. --}}
<span @class([
    'inline-flex rounded-full px-2 py-0.5 text-xs font-medium',
    'bg-emerald-100 text-emerald-800' => $call->status === 'ok',
    'bg-red-100 text-red-800' => $call->status === 'failed',
    'bg-amber-100 text-amber-800' => $call->status === 'blocked_limit',
])>{{ __('ai_calls.options.status.'.$call->status) }}</span>
@if ($call->error)
    <span class="block text-xs text-gray-500">{{ __('ai_calls.options.error.'.$call->error) }}</span>
@endif
