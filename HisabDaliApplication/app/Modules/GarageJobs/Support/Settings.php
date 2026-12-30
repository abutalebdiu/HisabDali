<?php

namespace App\Modules\GarageJobs\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M84.02 The rules of a garage for its job cards, kept as businesses.settings
 * "garage_jobs" over the starting values of config('hisabdali.garage_jobs.defaults'),
 * and the limits that are config only. Added by hand (batch 47).
 */
final class Settings
{
    private const START = [
        // No work before the customer has said yes, and a new yes when it gets more.
        'ask_yes' => 1,
        // How much more than agreed is fine without asking again: any (nothing), taka or percent, and the figure the owner types.
        'more_kind' => 'any',
        'more_value' => '0',
        // The words of the line for looking only, when the customer does not want the work; empty = the usual words.
        'look_words' => '',
        // More words on the slip, the owner's own.
        'slip_words' => '',
    ];

    public const MORE = ['any', 'taka', 'percent'];

    private const FIXED = [
        'problems_max' => 15,
        'lines_max' => 80,
        'works_max' => 200,
        'price_max_taka' => 9999999,
        'promise_days_max' => 365,
        // A card may be written so many days late.
        'back_days_max' => 60,
        'per_page' => 30,
        'board_max' => 60,
    ];

    /** @return array{ask_yes: int, more_kind: string, more_value: string, look_words: string, slip_words: string} */
    public static function of(Business $business): array
    {
        $start = array_replace(self::START, (array) config('hisabdali.garage_jobs.defaults'));

        return array_replace($start, array_intersect_key((array) (($business->settings ?? [])['garage_jobs'] ?? []), $start));
    }

    /** A fixed limit. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.garage_jobs.'.$key, self::FIXED[$key] ?? null);
    }

    /** The words of the fee for looking. */
    public static function lookWords(Business $business): string
    {
        $own = trim((string) self::of($business)['look_words']);

        return $own !== '' ? $own : (string) __('garage_jobs.look_line', [], 'bn');
    }

    /** Only keys with a starting value are taken; the rest of the settings stays. @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $given = array_intersect_key($values, $old);

            if ($given === []) {
                return;
            }

            $saved = array_replace((array) (($row->settings ?? [])['garage_jobs'] ?? []), $given);
            $row->forceFill(['settings' => ['garage_jobs' => $saved] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, self::of($row));

            if ($changes !== []) {
                Audit::record('service.garage.job.settings', $row, summary: __('garage_jobs.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
