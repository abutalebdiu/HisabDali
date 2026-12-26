{{-- M61.04 One paper in words: what, from whom, until when, who opened and shut it. Needs $permit, $today. Added by hand (batch 37). --}}
@php
    use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('sack_advance_permits.'.$k, $v); $time = fn ($at) => Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i'));
@endphp
<p class="font-medium">{{ $permit->lender ? $permit->lender->name.' ('.$permit->kindLabel().')' : $permit->kindLabel() }}, {{ $permit->number }} @include('sack_advances::admin.mark', ['state' => $permit->state($today)])</p>
<p class="text-gray-700">{{ $permit->given_by }}, {{ $w('row.issued', ['day' => Display::date($permit->issued_on)]) }}, {{ $permit->valid_until ? $w('row.until', ['day' => Display::date($permit->valid_until)]) : $w('row.no_end') }}</p>
<p class="whitespace-pre-line break-words text-gray-700">{{ $permit->words }}</p>
<p class="text-xs text-gray-600">{{ $w('row.checked', ['who' => $permit->checked_by]) }}. {{ $w('row.opened', ['time' => $time($permit->created_at), 'who' => $permit->opener?->name ?? $w('row.somebody')]) }}.</p>
@if ($permit->shut_at)<p class="break-words text-xs text-gray-600">{{ $w('row.was_shut', ['time' => $time($permit->shut_at), 'who' => $permit->shutter?->name ?? $w('row.somebody'), 'why' => $permit->shut_reason]) }}</p>@endif
