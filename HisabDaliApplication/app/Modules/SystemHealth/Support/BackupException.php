<?php

namespace App\Modules\SystemHealth\Support;

use RuntimeException;

/**
 * M26.02 A backup or a restore test that cannot go on. $reason is a key of
 * backup_jobs.errors and is what backup_runs.error_code keeps; $detail is
 * the program's own words, shown on the console of the server only (it may
 * name hosts), never kept. Added by hand (batch 49).
 */
final class BackupException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly string $detail = '')
    {
        parent::__construct('backup: '.$reason);
    }

    /** The words for a code of a run, or the code itself when it is one of a hosting's report. */
    public static function words(?string $code): string
    {
        $key = 'backup_jobs.errors.'.$code;

        return $code === null ? '' : (trans()->has($key) ? (string) __($key) : (str_starts_with($code, 'exit_') ? (string) __('backup_jobs.errors.exit', ['code' => substr($code, 5)]) : $code));
    }
}
