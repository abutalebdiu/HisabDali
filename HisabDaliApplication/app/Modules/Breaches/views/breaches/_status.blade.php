{{-- M26.08 Status and severity pills of one incident. Added by hand. $incident --}}
@php
    $tone = match ($incident->status) {
        'open' => 'bg-red-50 text-red-700 ring-red-200',
        'contained' => 'bg-amber-50 text-amber-800 ring-amber-200',
        'reported' => 'bg-indigo-50 text-indigo-700 ring-indigo-200',
        default => 'bg-gray-100 text-gray-600 ring-gray-200',
    };
    $sev = match ($incident->severity) {
        'critical' => 'bg-red-600 text-white ring-red-600',
        'high' => 'bg-red-50 text-red-700 ring-red-200',
        'medium' => 'bg-amber-50 text-amber-800 ring-amber-200',
        'low' => 'bg-gray-100 text-gray-700 ring-gray-200',
        default => 'bg-white text-gray-500 ring-gray-200',
    };
@endphp
<span class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs ring-1 ring-inset {{ $tone }}">{{ __('breaches.options.status.'.$incident->status) }}</span>
@if (! ($statusOnly ?? false))
    <span class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs ring-1 ring-inset {{ $sev }}">{{ $incident->severity ? __('breaches.options.severity.'.$incident->severity) : __('breaches.not_set') }}</span>
@endif
