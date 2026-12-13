{{-- Status badge for one staff row: owner, active, invited, invite expired or stopped. --}}
@php
    $key = $membership->isOwner() ? 'owner' : $membership->badge();
    $tone = [
        'owner' => 'bg-indigo-50 text-indigo-700 ring-indigo-200',
        'active' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        'invited' => 'bg-amber-50 text-amber-800 ring-amber-200',
        'expired' => 'bg-red-50 text-red-700 ring-red-200',
        'removed' => 'bg-gray-100 text-gray-600 ring-gray-200',
    ][$key] ?? 'bg-gray-100 text-gray-600 ring-gray-200';
    $label = in_array($key, ['owner', 'expired'], true) ? __('staff.badge.'.$key) : __('staff.options.status.'.$key);
@endphp
<span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $tone }}">{{ $label }}</span>
