{{--
    M02.05 One event of the business's own audit log (Owner and Manager).
    Written by hand: who (an admin shows as the HisabDali team), what,
    when (and the phone's own time for an offline entry, FR-M02.05-03),
    the record, the reason and what changed. No IP or browser here.
--}}
@php
    use App\Support\Display;
    $tz = 'Asia/Dhaka';
@endphp

<x-layouts.panel :title="$log->label()">
    <a href="{{ route('panel.audit_log.index') }}" class="text-sm text-emerald-700 hover:underline">← {{ __('audit_log.title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2 mb-4">{{ $log->panelActorLabel() }} {{ $log->label() }}</h1>

    <div class="card">
        <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-[12rem_1fr] text-sm">
            <dt class="text-gray-500">{{ __('audit_log.time') }}</dt>
            <dd>{{ Display::digits($log->created_at->timezone($tz)->format('d-m-Y H:i')) }}</dd>
            @if ($log->deviceTime())
                <dt class="text-gray-500">{{ __('audit_log.device_time') }}</dt>
                <dd>{{ Display::digits((string) $log->deviceTime()) }}</dd>
            @endif
            <dt class="text-gray-500">{{ __('audit_log.fields.actor_name') }}</dt>
            <dd>{{ $log->panelActorLabel() }}</dd>
            <dt class="text-gray-500">{{ __('audit_log.what') }}</dt>
            <dd>{{ $log->label() }}</dd>
            @if ($log->subject_label)
                <dt class="text-gray-500">{{ __('audit_log.record') }}</dt>
                <dd>{{ $log->subject_label }}</dd>
            @endif
            @if ($log->summary && $log->summary !== $log->label())
                <dt class="text-gray-500">{{ __('audit_log.fields.summary') }}</dt>
                <dd>{{ $log->summary }}</dd>
            @endif
            @if ($log->reason())
                <dt class="text-gray-500">{{ __('audit_log.reason') }}</dt>
                <dd>{{ $log->reason() }}</dd>
            @endif
        </dl>

        <h2 class="font-semibold mt-6 mb-2">{{ __('audit_log.changes') }}</h2>
        @include('audit_log::audit_log.partials.changes', ['changes' => $log->changes])
    </div>
</x-layouts.panel>
