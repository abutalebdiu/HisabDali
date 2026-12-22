<?php

namespace App\Modules\AccountSecurity\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M01.01 Limits of the codes by SMS that the admin changes at
 * /admin/code_sms (settings row "account.codes" over the starting values of
 * config('hisabdali.account_security.otp')). How long a code lives, the wrong
 * tries and the wait before the next one are config only. Added by hand
 * (batch 19).
 */
final class CodeSettings
{
    public const KEY = 'account.codes';

    /** What the admin changes: least and most. */
    public const RANGES = ['daily_cap' => [10, 1000000], 'per_number_hour' => [1, 20], 'per_number_day' => [1, 50], 'per_ip_hour' => [1, 1000]];

    private const START = ['daily_cap' => 1000, 'per_number_hour' => 3, 'per_number_day' => 5, 'per_ip_hour' => 20];

    public static function get(string $key, mixed $default = null): mixed
    {
        return isset(self::RANGES[$key]) ? self::all()[$key] : config('hisabdali.account_security.otp.'.$key, $default);
    }

    /** @return array<string, int> */
    public static function all(): array
    {
        $saved = [];

        try {
            // In a savepoint of its own: without the table yet, whoever asks can go on.
            $saved = (array) (DB::transaction(fn () => Setting::query()->find(self::KEY))?->value ?? []);
        } catch (Throwable) {
            // The starting values.
        }

        $out = [];

        foreach (self::START as $key => $start) {
            $out[$key] = (int) ($saved[$key] ?? config('hisabdali.account_security.otp.'.$key) ?? $start);
        }

        return $out;
    }

    /** @param array<string, int> $values */
    public static function save(array $values, string $reason): void
    {
        DB::transaction(function () use ($values, $reason) {
            $old = self::all();
            $new = array_map(intval(...), array_replace($old, array_intersect_key($values, self::RANGES)));
            $row = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);
            $changes = Audit::compare($old, $new);

            if ($changes !== []) {
                Audit::record('platform.code_sms.updated', $row, summary: __('code_sms.audit', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, meta: ['reason' => $reason], business: false);
            }
        });
    }
}
