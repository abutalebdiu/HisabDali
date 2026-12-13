{{--
    M26.08 The report for the authority (FR-M26.08-13). Added by hand. A standalone printable page
    in Bangla and English (print it to PDF), stored by BreachReport. Counts and categories only:
    no names, numbers or IDs of subjects.
--}}
@php
    use App\Support\Display;
    $i = $incident;
    $t = fn ($v, $l) => $v ? $v->copy()->timezone('Asia/Dhaka')->format('d/m/Y H:i') : '—';
    $list = fn ($keys, $group, $l) => collect($keys)->map(fn ($k) => __('breaches.options.'.$group.'.'.$k, [], $l))->implode(', ') ?: '—';
@endphp
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $i->ref }}</title>
    <style>
        body { font-family: "Noto Sans Bengali", "Hind Siliguri", system-ui, sans-serif; color: #111; margin: 2rem auto; max-width: 52rem; padding: 0 1rem; line-height: 1.5; }
        h1 { font-size: 1.4rem; margin: 0 0 .25rem; } h2 { font-size: 1.05rem; margin: 1.5rem 0 .5rem; border-bottom: 1px solid #ccc; }
        table { border-collapse: collapse; width: 100%; } th, td { text-align: left; vertical-align: top; padding: .3rem .5rem; border: 1px solid #ddd; font-size: .9rem; }
        th { width: 16rem; background: #f6f6f6; } .lang { page-break-after: always; } .muted { color: #555; font-size: .85rem; }
        @media print { body { margin: 0; } }
    </style>
</head>
<body>
@foreach (['bn', 'en'] as $l)
    <section class="lang" lang="{{ $l }}">
        <h1>{{ __('breaches.report.title', ['ref' => $i->ref], $l) }}</h1>
        <p class="muted">{{ __('breaches.report.generated', ['date' => $t($generatedAt, $l)], $l) }}</p>

        <h2>{{ __('breaches.report.summary', [], $l) }}</h2>
        <table>
            <tr><th>{{ __('breaches.fields.ref', [], $l) }}</th><td>{{ $i->ref }}</td></tr>
            <tr><th>{{ __('breaches.fields.summary', [], $l) }}</th><td>{{ $i->summary }}</td></tr>
            <tr><th>{{ __('breaches.fields.status', [], $l) }}</th><td>{{ __('breaches.options.status.'.$i->status, [], $l) }}</td></tr>
            <tr><th>{{ __('breaches.fields.severity', [], $l) }}</th><td>{{ $i->severity ? __('breaches.options.severity.'.$i->severity, [], $l) : '—' }}</td></tr>
            <tr><th>{{ __('breaches.fields.exposure', [], $l) }}</th><td>{{ __('breaches.options.exposure.'.$i->exposure, [], $l) }}</td></tr>
        </table>

        <h2>{{ __('breaches.report.times', [], $l) }}</h2>
        <table>
            <tr><th>{{ __('breaches.fields.started_at', [], $l) }}</th><td>{{ $t($i->started_at, $l) }}</td></tr>
            <tr><th>{{ __('breaches.fields.detected_at', [], $l) }}</th><td>{{ $t($i->detected_at, $l) }}</td></tr>
            <tr><th>{{ __('breaches.report.contained_at', [], $l) }}</th><td>{{ $t($i->contained_at, $l) }}</td></tr>
            <tr><th>{{ __('breaches.report.notified_at', [], $l) }}</th><td>{{ $t($i->users_notified_at, $l) }}</td></tr>
        </table>

        <h2>{{ __('breaches.report.scope', [], $l) }}</h2>
        <table>
            <tr><th>{{ __('breaches.fields.data_categories', [], $l) }}</th><td>{{ $list($i->data_categories, 'data_categories', $l) }}</td></tr>
            <tr><th>{{ __('breaches.fields.systems', [], $l) }}</th><td>{{ $list($i->systems, 'systems', $l) }}</td></tr>
            <tr><th>{{ __('breaches.fields.estimated_subjects', [], $l) }}</th><td>{{ $i->estimated_subjects ?? '—' }}</td></tr>
            @foreach (['user', 'business', 'party'] as $type)
                <tr><th>{{ __('breaches.report.count_'.$type, [], $l) }}</th><td>{{ $subjects[$type] ?? 0 }}</td></tr>
            @endforeach
            <tr><th>{{ __('breaches.fields.affected_scope', [], $l) }}</th><td>{{ $i->affected_scope ?: '—' }}</td></tr>
        </table>

        <h2>{{ __('breaches.report.containment', [], $l) }}</h2>
        <table>
            @forelse ($actions as $event)
                <tr><th>{{ $t($event->created_at, $l) }}</th><td>{{ __('breaches.events.'.$event->kind, [], $l) }}@if ($event->meta['action'] ?? null) · {{ __('breaches.actions.'.$event->meta['action'], [], $l) }}@endif</td></tr>
            @empty
                <tr><td colspan="2">—</td></tr>
            @endforelse
        </table>

        <h2>{{ __('breaches.report.notice', [], $l) }}</h2>
        <table>
            <tr><th>{{ __('breaches.fields.notify_needed', [], $l) }}</th><td>{{ __('breaches.options.yes_no.'.$i->notify_needed, [], $l) }}</td></tr>
            @foreach (['sent', 'failed', 'not_contactable', 'not_required', 'pending'] as $state)
                <tr><th>{{ __('breaches.options.notice_status.'.$state, [], $l) }}</th><td>{{ $notices[$state] ?? 0 }}</td></tr>
            @endforeach
            @if ((array) $i->notice_vars !== [])
                <tr><th>{{ __('breaches.notice.what_happened', [], $l) }}</th><td>{{ $i->notice_vars['what_happened_'.$l] ?? '' }}</td></tr>
                <tr><th>{{ __('breaches.notice.what_we_did', [], $l) }}</th><td>{{ $i->notice_vars['what_we_did_'.$l] ?? '' }}</td></tr>
            @endif
        </table>

        <h2>{{ __('breaches.report.contact', [], $l) }}</h2>
        <p>{{ __('breaches.app_name', [], $l) }}@if ($support) · {{ $support }}@endif</p>
    </section>
@endforeach
</body>
</html>
