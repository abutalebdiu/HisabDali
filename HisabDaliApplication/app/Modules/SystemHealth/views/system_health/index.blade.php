{{--
    M26.03 PG-D23 "সিস্টেমের অবস্থা": tabs অবস্থা (status cards), চালু থাকার হার (monthly uptime) and পাইলট
    (pilot health). Added by hand (a read-only page, no hisab:crud definition). Counts, durations and ids only,
    never a business's amounts or a person's details (FR-M26.03-15). "No data yet" (MSG-M26.03-21) where a
    rule has no source.
--}}
@php
    use App\Support\Display;
    use App\Modules\SystemHealth\Models\BackupRun;
    use App\Modules\SystemHealth\Models\RestoreTest;
    use App\Modules\SystemHealth\Support\DateTimeInput;
    $noData = __('system_health.msg.no_data');
    $secs = fn ($s) => $s === null ? $noData : ($s >= 120 ? RestoreTest::duration((int) $s) : Display::digits(__('system_health.seconds', ['s' => (int) $s])));
    $tone = ['ok' => 'bg-emerald-50 text-emerald-800 ring-emerald-200', 'warn' => 'bg-amber-50 text-amber-800 ring-amber-200', 'down' => 'bg-red-50 text-red-800 ring-red-200', 'none' => 'bg-gray-50 text-gray-600 ring-gray-200'];
@endphp

<x-layouts.admin :title="__('system_health.title')">
    @include('system_health::system_health._tabs', ['current' => $tab])

    @if ($tab === 'status')
        @php
            $c = $status['ready']['checks'];
            $err = $status['errors_hour'];
            $queueMax = $c['queue_oldest_s'] === [] ? 0 : max($c['queue_oldest_s']);
            $evaluatorOk = $c['evaluator_heartbeat_s'] !== null && $c['evaluator_heartbeat_s'] <= (int) \App\Modules\SystemHealth\Support\HealthSettings::get('evaluator_stale_seconds');
            $cards = [
                ['key' => 'database', 'state' => $c['database']['ok'] ? 'ok' : 'down', 'value' => $c['database']['ok'] ? Display::digits(__('system_health.ms', ['ms' => $c['database']['ms']])) : __('system_health.state.down')],
                ['key' => 'cache', 'state' => $c['cache']['ok'] ? 'ok' : 'down', 'value' => $c['cache']['ok'] ? Display::digits(__('system_health.ms', ['ms' => $c['cache']['ms']])) : __('system_health.state.down')],
                ['key' => 'storage', 'state' => $c['storage']['ok'] ? 'ok' : 'down', 'value' => $c['storage']['ok'] ? __('system_health.state.ok') : __('system_health.state.down')],
                ['key' => 'queue', 'state' => $queueMax >= (int) \App\Modules\SystemHealth\Support\MonitorSettings::get('queue_oldest_age_warn') ? 'warn' : 'ok', 'value' => $queueMax === 0 ? __('system_health.queue_empty') : $secs($queueMax)],
                ['key' => 'evaluator', 'state' => $c['evaluator_heartbeat_s'] === null ? 'none' : ($evaluatorOk ? 'ok' : 'down'), 'value' => $c['evaluator_heartbeat_s'] === null ? __('system_health.never_ran') : __('system_health.ago', ['time' => $secs($c['evaluator_heartbeat_s'])])],
                ['key' => 'backup_check', 'state' => $c['backup_check_heartbeat_s'] === null ? 'none' : ($c['backup_check_heartbeat_s'] <= 900 ? 'ok' : 'warn'), 'value' => $c['backup_check_heartbeat_s'] === null ? __('system_health.never_ran') : __('system_health.ago', ['time' => $secs($c['backup_check_heartbeat_s'])])],
            ];
        @endphp

        <div @class(['mb-4 flex items-center gap-3 rounded-2xl px-4 py-3 text-sm ring-1 ring-inset', $tone[$status['ready']['status'] === 'ok' ? 'ok' : 'down']]) role="status">
            @include('site.partials.icon', ['name' => $status['ready']['status'] === 'ok' ? 'check' : 'shield', 'class' => 'h-5 w-5 shrink-0'])
            <span class="flex-1 font-medium">{{ __('system_health.ready.'.$status['ready']['status']) }}</span>
            <span class="text-xs">{{ __('system_health.checked_at', ['time' => Display::digits(now('Asia/Dhaka')->format('H:i'))]) }}</span>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-3 gap-3 mb-4">
            @foreach ($cards as $card)
                <div class="card !p-4">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-sm text-gray-600">{{ __('system_health.cards.'.$card['key']) }}</p>
                        <span @class(['rounded-full px-2 py-0.5 text-xs ring-1 ring-inset', $tone[$card['state']]])>{{ __('system_health.state.'.$card['state']) }}</span>
                    </div>
                    <p class="mt-1 text-lg font-semibold text-gray-900">{{ $card['value'] }}</p>
                </div>
            @endforeach
        </div>

        <div class="grid gap-3 md:grid-cols-2 mb-4">
            <section class="card" aria-labelledby="errors-title">
                <h2 id="errors-title" class="font-semibold">{{ __('system_health.errors.title') }}</h2>
                @if ($err['requests'] === 0)
                    <p class="mt-2 text-sm text-gray-600">{{ $noData }}</p>
                @else
                    <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                        <dt class="text-gray-600">{{ __('system_health.errors.requests') }}</dt><dd class="text-right font-medium">{{ Display::number($err['requests']) }}</dd>
                        <dt class="text-gray-600">{{ __('system_health.errors.e5xx') }}</dt><dd class="text-right font-medium">{{ Display::number($err['errors_5xx']) }} @if ($err['error_rate_pct'] !== null)<span class="text-xs text-gray-500">({{ Display::number($err['error_rate_pct']) }}%)</span>@endif</dd>
                        <dt class="text-gray-600">{{ __('system_health.errors.e4xx') }}</dt><dd class="text-right font-medium">{{ Display::number($err['errors_4xx']) }}</dd>
                        <dt class="text-gray-600">{{ __('system_health.errors.slow') }}</dt><dd class="text-right font-medium">{{ Display::number($err['slow']) }}</dd>
                        <dt class="text-gray-600">{{ __('system_health.errors.p95') }}</dt><dd class="text-right font-medium">{{ $err['p95_ms'] === null ? $noData : Display::digits(__('system_health.ms', ['ms' => $err['p95_ms']])) }}</dd>
                    </dl>
                @endif
            </section>

            <section class="card" aria-labelledby="alerts-title">
                <div class="flex items-center justify-between gap-2">
                    <h2 id="alerts-title" class="font-semibold">{{ __('system_health.open_alerts') }}</h2>
                    <a href="{{ route('admin.system_alerts.index') }}" class="btn-link !text-indigo-700 text-sm">{{ __('system_health.see_all') }}</a>
                </div>
                <div class="mt-3 grid grid-cols-2 gap-3">
                    <div @class(['rounded-xl px-3 py-2 ring-1 ring-inset', $tone[$status['alerts']['critical'] > 0 ? 'down' : 'ok']])>
                        <p class="text-xs">{{ __('system_alerts.options.severity.critical') }}</p>
                        <p class="text-xl font-semibold">{{ Display::number($status['alerts']['critical']) }}</p>
                    </div>
                    <div @class(['rounded-xl px-3 py-2 ring-1 ring-inset', $tone[$status['alerts']['warning'] > 0 ? 'warn' : 'ok']])>
                        <p class="text-xs">{{ __('system_alerts.options.severity.warning') }}</p>
                        <p class="text-xl font-semibold">{{ Display::number($status['alerts']['warning']) }}</p>
                    </div>
                </div>
                <p class="mt-3 text-sm text-gray-600">{{ __('system_health.failed_jobs', ['n' => $status['failed_jobs'] === null ? $noData : Display::number($status['failed_jobs'])]) }}</p>
            </section>

            <section class="card" aria-labelledby="disk-title">
                <h2 id="disk-title" class="font-semibold">{{ __('system_health.cards.disk') }}</h2>
                <ul class="mt-3 space-y-2 text-sm">
                    @foreach ($c['disk_used_pct'] as $label => $pct)
                        <li>
                            <div class="flex justify-between"><span>{{ $label }}</span><span class="font-medium">{{ $pct === null ? $noData : Display::number($pct).'%' }}</span></div>
                            @if ($pct !== null)
                                <div class="mt-1 h-2 rounded-full bg-gray-100"><div @class(['h-2 rounded-full', 'bg-red-500' => $pct >= 90, 'bg-amber-500' => $pct >= 80 && $pct < 90, 'bg-emerald-500' => $pct < 80]) style="width: {{ min(100, $pct) }}%"></div></div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>

            <section class="card" aria-labelledby="backup-title">
                <div class="flex items-center justify-between gap-2">
                    <h2 id="backup-title" class="font-semibold">{{ __('system_health.tabs.backup') }}</h2>
                    @allowed(\App\Modules\SystemHealth\Support\HealthAdminKeys::BACKUP_VIEW)
                    <a href="{{ route('admin.backup_runs.index') }}" class="btn-link !text-indigo-700 text-sm">{{ __('system_health.see_all') }}</a>
                    @endallowed
                </div>
                <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                    <dt class="text-gray-600">{{ __('backup_runs.last_base') }}</dt>
                    <dd class="text-right font-medium">{{ $backup['base_age_s'] === null ? $noData : __('system_health.ago', ['time' => $secs($backup['base_age_s'])]) }}</dd>
                    <dt class="text-gray-600">{{ __('backup_runs.last_wal') }}</dt>
                    <dd class="text-right font-medium">{{ $backup['wal_age_s'] === null ? $noData : __('system_health.ago', ['time' => $secs($backup['wal_age_s'])]) }}</dd>
                </dl>
            </section>
        </div>

        <section class="card p-0 overflow-x-auto" aria-labelledby="jobs-title">
            <h2 id="jobs-title" class="font-semibold px-4 pt-4">{{ __('system_health.jobs.title') }}</h2>
            @if ($c['last_jobs'] === [])
                <p class="px-4 pb-4 pt-2 text-sm text-gray-600">{{ $noData }}</p>
            @else
                <table class="table">
                    <thead><tr><th>{{ __('system_health.jobs.job') }}</th><th>{{ __('system_health.jobs.status') }}</th><th>{{ __('system_health.jobs.finished') }}</th></tr></thead>
                    <tbody>
                        @foreach ($c['last_jobs'] as $job)
                            <tr>
                                <td class="font-mono text-xs">{{ $job['job'] }}</td>
                                <td><span @class(['rounded-full px-2 py-0.5 text-xs ring-1 ring-inset', $tone[$job['status'] === 'failed' ? 'down' : ($job['status'] === 'running' ? 'warn' : 'ok')]])>{{ __('system_health.jobs.states.'.(in_array($job['status'], ['done', 'failed', 'running', 'skipped'], true) ? $job['status'] : 'other')) }}</span></td>
                                <td class="whitespace-nowrap text-sm">{{ $job['finished_at'] ? DateTimeInput::display(\Carbon\CarbonImmutable::parse($job['finished_at'])) : '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    @elseif ($tab === 'uptime')
        <form method="GET" action="{{ route('admin.system_health.index') }}" class="flex flex-wrap gap-2 mb-4">
            <input type="hidden" name="tab" value="uptime">
            <input type="month" name="month" value="{{ $uptime['month'] }}" class="input w-full sm:w-48" aria-label="{{ __('system_health.uptime.month') }}">
            <button type="submit" class="btn-secondary">{{ __('system_health.uptime.show') }}</button>
        </form>

        <section class="card">
            @if (! $uptime['has_data'])
                <p class="text-gray-700">{{ __('system_health.msg.no_data') }}</p>
                <p class="mt-1 text-sm text-gray-500">{{ __('system_health.uptime.no_source') }}</p>
            @else
                @php $ok = $uptime['pct'] >= $uptime['target']; @endphp
                <p @class(['text-3xl font-semibold', 'text-emerald-700' => $ok, 'text-red-700' => ! $ok])>{{ Display::number(number_format($uptime['pct'], 2, '.', '')) }}%</p>
                <p class="mt-1 text-sm text-gray-700">{{ __('system_health.msg.uptime_month', ['value' => Display::number(number_format($uptime['pct'], 2, '.', '')), 'target' => Display::number($uptime['target'])]) }}</p>
                @php $counted = $uptime['minutes'] - $uptime['maintenance_minutes']; @endphp
                <dl class="mt-4 grid grid-cols-2 sm:grid-cols-4 gap-3 text-sm">
                    <div><dt class="text-gray-600">{{ __('system_health.uptime.minutes') }}</dt><dd class="font-medium">{{ Display::number($uptime['minutes']) }}</dd></div>
                    <div><dt class="text-gray-600">{{ __('system_health.uptime.maintenance') }}</dt><dd class="font-medium">{{ Display::number($uptime['maintenance_minutes']) }}</dd></div>
                    <div><dt class="text-gray-600">{{ __('system_health.uptime.down') }}</dt><dd class="font-medium">{{ Display::number($uptime['down_minutes']) }}</dd></div>
                    <div><dt class="text-gray-600">{{ __('system_health.uptime.allowed') }}</dt><dd class="font-medium">{{ Display::number(\App\Modules\SystemHealth\Support\Uptime::allowedDownMinutes($counted)) }}</dd></div>
                </dl>
                <p class="mt-3 text-xs text-gray-500">{{ __('system_health.uptime.source_alerts') }}</p>
            @endif
        </section>
    @else
        <div class="grid gap-3 md:grid-cols-2 mb-4">
            <section class="card">
                <p class="text-sm text-gray-600">{{ __('system_health.pilot.active') }}</p>
                <p class="mt-1 text-2xl font-semibold">{{ $pilot['active_24h'] === null ? __('system_health.msg.no_data') : Display::number($pilot['active_24h']) }}</p>
            </section>
            <section class="card p-0 overflow-x-auto">
                <h2 class="font-semibold px-4 pt-4">{{ __('system_health.pilot.builds') }}</h2>
                @if ($pilot['builds'] === [])
                    <p class="px-4 pb-4 pt-2 text-sm text-gray-600">{{ __('system_health.msg.no_data') }}</p>
                @else
                    <table class="table">
                        <thead><tr><th>{{ __('system_health.pilot.build') }}</th><th class="text-right">{{ __('system_health.pilot.phones') }}</th></tr></thead>
                        <tbody>
                            @foreach ($pilot['builds'] as $build => $n)
                                <tr><td>{{ Display::number($build) }}</td><td class="text-right">{{ Display::number($n) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>
        </div>

        <section class="card p-0 overflow-x-auto">
            <h2 class="font-semibold px-4 pt-4">{{ __('system_health.pilot.stale', ['days' => Display::number(\App\Modules\SystemHealth\Support\MonitorSettings::get('stale_device_days'))]) }}</h2>
            @if ($pilot['stale'] === null)
                <p class="px-4 pb-4 pt-2 text-sm text-gray-600">{{ __('system_health.msg.no_data') }} {{ __('system_health.pilot.stale_waiting') }}</p>
            @elseif ($pilot['stale'] === [])
                <p class="px-4 pb-4 pt-2 text-sm text-gray-600">{{ __('system_health.pilot.stale_none') }}</p>
            @else
                <table class="table">
                    <thead><tr><th>{{ __('system_health.pilot.device') }}</th><th>{{ __('system_health.pilot.user') }}</th><th class="text-right">{{ __('system_health.pilot.pending') }}</th><th>{{ __('system_health.pilot.oldest') }}</th></tr></thead>
                    <tbody>
                        @foreach ($pilot['stale'] as $row)
                            <tr>
                                <td class="font-mono">{{ $row['device_code'] }}</td>
                                <td class="font-mono text-xs">{{ $row['user_id'] }}</td>
                                <td class="text-right">{{ Display::number($row['pending_ops']) }}</td>
                                <td class="whitespace-nowrap">{{ DateTimeInput::display(\Carbon\CarbonImmutable::parse($row['oldest_pending_at'])) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    @endif
</x-layouts.admin>
