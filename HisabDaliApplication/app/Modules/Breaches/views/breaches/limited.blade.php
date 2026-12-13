{{--
    M26.08 What a Support admin sees of an incident they opened (FR-M26.08-16): the reference, the
    status and the times. No summary details beyond their own text, no subjects, no actions.
--}}
@php
    use App\Support\Display;
    $at = fn ($t) => $t ? Display::date($t->copy()->timezone('Asia/Dhaka')).' '.Display::digits($t->copy()->timezone('Asia/Dhaka')->format('H:i')) : '—';
@endphp
<x-layouts.admin :title="$incident->ref">
    <h1 class="text-xl sm:text-2xl font-semibold mb-2 font-mono">{{ $incident->ref }}</h1>
    <div class="card max-w-2xl">
        <p class="flex gap-1">@include('breaches::breaches._status', ['incident' => $incident, 'statusOnly' => true])</p>
        <dl class="mt-3 grid grid-cols-[9rem_1fr] gap-x-3 gap-y-2 text-sm">
            <dt class="text-gray-500">{{ __('breaches.fields.summary') }}</dt><dd>{{ $incident->summary }}</dd>
            <dt class="text-gray-500">{{ __('breaches.fields.detected_at') }}</dt><dd>{{ $at($incident->detected_at) }}</dd>
            <dt class="text-gray-500">{{ __('breaches.opened_at') }}</dt><dd>{{ $at($incident->created_at) }}</dd>
            @if ($incident->closed_at)<dt class="text-gray-500">{{ __('breaches.closed_at') }}</dt><dd>{{ $at($incident->closed_at) }}</dd>@endif
        </dl>
        <p class="mt-4 text-xs text-gray-500">{{ __('breaches.limited_note') }}</p>
    </div>
</x-layouts.admin>
