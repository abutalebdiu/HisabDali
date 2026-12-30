<?php

namespace App\Console\Commands;

use App\Modules\SystemHealth\Support\BackupException;
use App\Modules\SystemHealth\Support\Backups;
use Illuminate\Console\Command;

/**
 * M26.02 One backup now: the database, the uploaded files, the second place,
 * and old copies that go. The scheduler calls it at night with --scheduled,
 * and with --wanted when an admin asked for one. Added by hand (batch 49).
 */
class BackupNow extends Command
{
    protected $signature = 'hisab:backup {--only= : base (database) or files} {--scheduled : the nightly one, only where it is on} {--wanted : only when an admin asked for one}';

    protected $description = 'Make a backup of the database and the uploaded files now';

    public function handle(): int
    {
        $only = $this->option('only');
        if ($only !== null && ! in_array($only, ['base', 'files'], true)) {
            $this->error('--only=base | files');

            return self::INVALID;
        }

        $wish = null;
        if ($this->option('wanted') && ($wish = Backups::takeWish()) === null) {
            return self::SUCCESS;
        }

        $result = Backups::run(! $this->option('scheduled'), $only, $wish['by'] ?? null);
        $wish !== null && $result['status'] === 'busy' && Backups::wishAgain($wish);

        foreach ($result['runs'] as $run) {
            $ok = $run['status'] === 'ok';
            $this->line(__('backup_runs.options.kind.'.$run['kind']).': '.($ok ? __('backup_runs.options.status.ok') : BackupException::words($run['error_code'] ?? null)));
            $ok || ($run['detail'] ?? '') === '' || $this->line($run['detail']);
        }

        if (in_array($result['status'], ['disabled', 'busy'], true)) {
            $this->line(__('backup_jobs.console.'.$result['status']));
        }
        $far = Backups::state()['far'];
        $result['status'] === 'ok' && $far['problem'] !== null && $this->warn(BackupException::words($far['problem']));

        return $result['status'] === 'failed' ? self::FAILURE : self::SUCCESS;
    }
}
