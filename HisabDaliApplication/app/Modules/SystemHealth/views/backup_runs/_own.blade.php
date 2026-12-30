{{--
    M26.02 How this server's own nightly backup stands (Backups::state): when it runs, the last copies of the database
    and of the files, the lock, the second place, how long copies stay, the monthly restore test, and in plain words
    what is still missing and which line of .env mends it. Added by hand (batch 49).
--}}
@php
    use App\Modules\SystemHealth\Models\BackupRun;
    use App\Modules\SystemHealth\Support\BackupException;
    use App\Modules\SystemHealth\Support\DateTimeInput;
    use App\Support\Display;
    $far = $state['far'];
    $lines = array_filter([
        $far['problem'] !== null ? BackupException::words($far['problem']) : null,
        $state['key'] === 'none' ? __('backup_jobs.page.no_key') : ($state['key'] === 'bad' ? __('backup_jobs.errors.bad_key') : null),
        ! $state['restore_on'] ? __('backup_jobs.page.restore_off') : null,
        $state['own_command'] ? __('backup_jobs.page.own_command') : null,
    ]);
    $one = fn ($run) => $run === null ? __('system_health.msg.no_data') : DateTimeInput::display($run->finished_at).', '.Display::digits(BackupRun::size($run->size_bytes));
    $keep = $state['keep'];
@endphp
<section class="card lg:col-span-2" aria-labelledby="own-title">
    <h2 id="own-title" class="font-semibold">{{ __('backup_jobs.page.title') }}</h2>
    <p class="mt-1 text-sm text-gray-600">{{ __('backup_jobs.page.what') }}</p>

    @if ($lines !== [])
        <ul class="mt-3 list-disc space-y-1 rounded-lg bg-amber-50 py-2 pl-8 pr-3 text-sm text-amber-900">
            @foreach ($lines as $line)<li>{{ $line }}</li>@endforeach
        </ul>
    @endif

    <dl class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[14rem_1fr]">
        <dt class="text-gray-500">{{ __('backup_jobs.page.time') }}</dt><dd>{{ Display::digits($state['time']) }} ({{ __('backup_runs.dhaka') }})</dd>
        <dt class="text-gray-500">{{ __('backup_jobs.page.base') }}</dt><dd>{{ $one($state['base']) }}</dd>
        <dt class="text-gray-500">{{ __('backup_jobs.page.files') }}</dt><dd>{{ $state['files_on'] ? $one($state['files']) : __('backup_jobs.page.off') }}</dd>
        <dt class="text-gray-500">{{ __('backup_jobs.page.lock') }}</dt><dd>{{ __('backup_jobs.page.'.($state['key'] === 'ok' ? 'on' : 'off')) }}</dd>
        <dt class="text-gray-500">{{ __('backup_jobs.page.far') }}</dt><dd>{{ $far['problem'] === null ? __('backup_jobs.page.on').' ('.$far['disk'].')' : __('backup_jobs.page.off') }}@if ($far['problem'] === null && $state['base']?->far_error) · <span class="text-red-700">{{ BackupException::words($state['base']->far_error) }}</span>@endif</dd>
        <dt class="text-gray-500">{{ __('backup_jobs.page.keep') }}</dt><dd>{{ __('backup_jobs.page.keep_words', ['d' => Display::number($keep['daily'] ?? 0), 'm' => Display::number($keep['monthly'] ?? 0), 'f' => Display::number($keep['files'])]) }}@if (($keep['weekly'] ?? 0) > 0) {{ __('backup_jobs.page.keep_weeks', ['w' => Display::number($keep['weekly'])]) }}@endif</dd>
        <dt class="text-gray-500">{{ __('backup_jobs.page.restore') }}</dt><dd>{{ __('backup_jobs.page.'.($state['restore_on'] ? 'restore_monthly' : 'off')) }}</dd>
    </dl>
</section>
