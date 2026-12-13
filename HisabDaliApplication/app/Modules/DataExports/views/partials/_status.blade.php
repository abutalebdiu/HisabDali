{{-- M26.07 Status pill of one export. Added by hand. $export --}}
@php
    $tone = match ($export->status) {
        'ready' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        'queued', 'running' => 'bg-amber-50 text-amber-800 ring-amber-200',
        'failed' => 'bg-red-50 text-red-700 ring-red-200',
        default => 'bg-gray-100 text-gray-600 ring-gray-200',
    };
@endphp
<span class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs ring-1 ring-inset {{ $tone }}">{{ __('data_exports.options.status.'.$export->status) }}</span>
