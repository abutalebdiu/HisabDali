{{--
    M02.05 The business's own audit log (web PG-W21 → অডিট লগ; Owner and
    Manager). Written by hand next to the generated admin page: newest
    first, time, who, what, the record and what changed (old → new);
    filters for dates (last 7 days by default, at most 366), kind, action,
    who did it and a search. Only this business's events (FR-M02.05-05);
    an admin's action shows as the HisabDali team.
--}}
@php
    use App\Support\Display;
    $tz = 'Asia/Dhaka';
    $fieldName = fn (string $field) => \Illuminate\Support\Facades\Lang::has('audit_log.field_names.'.$field) ? __('audit_log.field_names.'.$field) : $field;
    $value = fn ($v) => $v === null || $v === '' ? '—' : (is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (is_bool($v) ? ($v ? __('ui.yes') : __('ui.no')) : Display::digits((string) $v)));
@endphp

<x-layouts.panel :title="__('audit_log.title')">
    <h1 class="text-xl sm:text-2xl font-semibold mb-1">{{ __('audit_log.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('audit_log.panel_intro') }}</p>

    @include('audit_log::audit_log.partials.filters', [
        'action' => route('panel.audit_log.index'),
        'accent' => 'emerald',
        'events' => \App\Modules\AuditLog\Support\AuditFilters::eventOptions(),
        'extra' => ['name' => 'actor', 'label' => __('audit_log.actor_filter'), 'empty' => __('audit_log.any_actor'), 'options' => $members, 'value' => (string) $actor],
    ])

    @if ($logs->isEmpty())
        <p class="card text-gray-600">{{ __('audit_log.empty') }}</p>
    @else
        <div class="space-y-2">
            @foreach ($logs as $log)
                <a href="{{ route('panel.audit_log.show', $log) }}" class="card !p-4 block hover:ring-emerald-200">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-medium text-gray-900">
                                {{ $log->panelActorLabel() }}
                                <span class="font-normal text-gray-700">{{ $log->label() }}</span>
                            </p>
                            @if ($log->subject_label)
                                <p class="text-sm text-gray-600">{{ $log->subject_label }}</p>
                            @endif
                        </div>
                        <span class="shrink-0 text-right text-xs text-gray-500">
                            {{ Display::digits($log->created_at->timezone($tz)->format('d-m-Y H:i')) }}
                            @if ($log->deviceTime())
                                <span class="block">{{ __('audit_log.device_time') }}: {{ Display::digits((string) $log->deviceTime()) }}</span>
                            @endif
                        </span>
                    </div>
                    @if (! empty($log->changes))
                        <ul class="mt-2 space-y-0.5 text-xs text-gray-600">
                            @foreach (array_slice($log->changes, 0, 3, true) as $field => $pair)
                                @php [$old, $new] = is_array($pair) && array_is_list($pair) && count($pair) === 2 ? $pair : [null, $pair]; @endphp
                                <li><span class="font-medium">{{ $fieldName((string) $field) }}</span>: {{ $value($old) }} → {{ $value($new) }}</li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($log->reason())
                        <p class="mt-1 text-xs text-gray-500">{{ __('audit_log.reason') }}: {{ $log->reason() }}</p>
                    @endif
                </a>
            @endforeach
        </div>

        <div class="mt-4">{{ $logs->links() }}</div>
    @endif
</x-layouts.panel>
