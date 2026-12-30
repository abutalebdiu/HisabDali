<?php

namespace App\Console\Commands;

use App\Modules\SystemHealth\Support\BackupException;
use App\Modules\SystemHealth\Support\RestoreRun;
use Illuminate\Console\Command;

/**
 * M26.02 Brings the newest backup back into a new database, looks at it and
 * drops that database again. The real database is only read. Added by hand
 * (batch 49).
 */
class BackupRestoreTest extends Command
{
    protected $signature = 'hisab:backup-restore-test {--run= : name or id of a backup; the newest one when left out}';

    protected $description = 'Bring a backup back into a throw-away database and check it';

    public function handle(): int
    {
        $result = RestoreRun::run($this->option('run') ?: null);

        if ($result['status'] === 'busy') {
            $this->line(__('backup_jobs.console.busy'));

            return self::SUCCESS;
        }

        foreach ((array) ($result['test']->checks ?? []) as $key => $check) {
            $this->line(sprintf('%-9s %s%s', $check['result'], __('system_health.checks.'.$key), isset($check['note']) ? ': '.$check['note'] : ''));
        }

        isset($result['error_code']) && $this->error(BackupException::words($result['error_code']));
        ($result['detail'] ?? '') !== '' && $this->line($result['detail']);
        isset($result['left']) && $this->warn(__('backup_jobs.console.left', ['name' => $result['left']]));
        $this->line(__('backup_jobs.console.test_'.($result['status'] === 'passed' ? 'passed' : 'failed')));

        return $result['status'] === 'passed' ? self::SUCCESS : self::FAILURE;
    }
}
