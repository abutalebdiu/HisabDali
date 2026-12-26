{{-- M63.03 What was taken in, for the page of the ticket and that of the work. Needs $ticket. Added by hand (batch 38). --}}
@php
    $look = [...array_map(fn ($m) => __('repairs.marks.'.$m), (array) ($ticket->look['marks'] ?? [])), ...(isset($ticket->look['on']) ? [__('repairs.on.'.$ticket->look['on'])] : []), ...(filled($ticket->look_words) ? [$ticket->look_words] : [])];
    $came = [...collect((array) $ticket->came)->map(fn ($how, $what) => __('repairs.came.'.$what).' ('.__('repairs.came_how.'.$how).')')->values()->all(), ...(filled($ticket->came_words) ? [$ticket->came_words] : [])];
@endphp
<p class="font-medium">{{ $ticket->thing() }}@if ($ticket->parent_id) · <span class="text-amber-900">{{ __('repairs.again_mark') }}</span>@endif</p>
<p>{{ __('repairs.slip.fault') }}: {{ $ticket->wrong() }}</p>
@if ($look !== [])<p class="text-sm text-gray-700">{{ __('repairs.slip.look') }}: {{ implode(', ', $look) }}</p>@endif
@if ($came !== [])<p class="text-sm text-gray-700">{{ __('repairs.fields.came') }}: {{ implode(', ', $came) }}</p>@endif
@if ($ticket->found)<p class="mt-1 whitespace-pre-line text-sm">{{ __('repairs.fields.found') }}: {{ $ticket->found }}</p>@endif
@if ($ticket->fail_reason)<p class="mt-1 text-sm text-amber-900">{{ __('repairs.states.failed') }}. {{ __('repairs.show.why', ['reason' => $ticket->fail_reason]) }}</p>@endif
