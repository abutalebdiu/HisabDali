<?php

namespace App\Modules\DataRetention\Support;

use App\Models\Setting;
use App\Modules\DataRetention\Models\DataClassChange;
use App\Modules\DataRetention\Models\RetentionRun;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M26.06 Does the job of the night really delete? The settings row
 * "data_retention.mode". Every installation starts with "rehearsal": the
 * job counts and deletes nothing. Only a super admin switches it on, after
 * a rehearsal of the last days that no period was changed after, with a fresh authenticator code and a
 * reason (the controller asks for the code); back to counting only is
 * always possible. No row, a row that cannot be read or any other value
 * means: nothing is deleted. Added by hand (batch 49).
 */
final class RetentionMode
{
    public const KEY = 'data_retention.mode';

    public const REHEARSAL = 'rehearsal';

    public const REAL = 'real';

    public static function isReal(): bool
    {
        return self::row()['mode'] === self::REAL;
    }

    /** @return array{mode: string, at: ?string, by: ?string, by_name: ?string, reason: ?string} */
    public static function row(): array
    {
        try {
            $value = (array) (Setting::query()->find(self::KEY)?->value ?? []);
        } catch (Throwable) {
            $value = [];
        }

        return ['mode' => ($value['mode'] ?? null) === self::REAL ? self::REAL : self::REHEARSAL, 'at' => $value['at'] ?? null, 'by' => $value['by'] ?? null, 'by_name' => $value['by_name'] ?? null, 'reason' => $value['reason'] ?? null];
    }

    /**
     * @param  ?string  $runId  the list the admin looked at; needed to switch it on
     *
     * @throws RetentionException same_mode, no_list, old_list
     */
    public static function set(string $mode, string $reason, string $userId, string $userName, ?string $runId = null): void
    {
        DB::transaction(function () use ($mode, $reason, $userId, $userName, $runId) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [self::KEY]);
            $old = self::row()['mode'];
            $mode = $mode === self::REAL ? self::REAL : self::REHEARSAL;

            if ($old === $mode) {
                throw new RetentionException('same_mode');
            }

            if ($mode === self::REAL) {
                $last = RetentionRun::last();

                if ($last === null || $last->state !== RetentionRun::DONE || $last->started_at->lt(now()->subDays((int) RetentionSettings::get('list_days')))) {
                    throw new RetentionException('no_list');
                }

                if ((string) $last->getKey() !== $runId) {
                    throw new RetentionException('old_list');
                }

                // A period or a list of tables was changed since: the numbers looked at are not what would go.
                if (DataClassChange::query()->where('created_at', '>', $last->started_at)->exists()) {
                    throw new RetentionException('no_list');
                }
            }

            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => ['mode' => $mode, 'at' => now()->toIso8601String(), 'by' => $userId, 'by_name' => mb_substr($userName, 0, 100), 'reason' => $reason]]);
            Audit::record('admin.retention.mode', $setting, summary: __('retention_plan.audit.'.$mode, [], 'bn'), changes: ['mode' => [$old, $mode]], meta: array_filter(['reason' => $reason, 'run' => $runId]), business: false);
        });
    }
}
