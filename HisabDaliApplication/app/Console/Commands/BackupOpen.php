<?php

namespace App\Console\Commands;

use App\Modules\SystemHealth\Support\BackupCrypt;
use App\Modules\SystemHealth\Support\BackupException;
use Illuminate\Console\Command;

/**
 * M26.02 Opens a locked backup file for a restore by hand on a new server
 * (docs/backup-restore.md). Needs only the key in .env, no database.
 * Added by hand (batch 49).
 */
class BackupOpen extends Command
{
    protected $signature = 'hisab:backup-open {file : the locked file (.enc)} {to : where the opened file goes}';

    protected $description = 'Open a locked backup file with HISAB_BACKUP_KEY';

    public function handle(): int
    {
        try {
            BackupCrypt::unlock((string) $this->argument('file'), (string) $this->argument('to'));
        } catch (BackupException $e) {
            $this->error(BackupException::words($e->reason));

            return self::FAILURE;
        }

        $this->line(__('backup_jobs.console.opened', ['file' => $this->argument('to')]));

        return self::SUCCESS;
    }
}
