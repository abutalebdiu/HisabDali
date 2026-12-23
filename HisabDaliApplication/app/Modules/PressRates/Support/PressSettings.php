<?php

namespace App\Modules\PressRates\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M46 What a printing press sets for itself, kept as businesses.settings
 * "press" over the starting values of config('hisabdali.press.defaults'),
 * and the fixed limits that are config only (config('hisabdali.press')).
 * What the press earns and pays starts empty (null = not written).
 *
 * The parts to come (steps of the work, stock of paper, outside work: M46.03
 * to M46.05) keep their keys here too. Keys without a starting value are not
 * kept. Added by hand (batch 28).
 */
final class PressSettings
{
    private const START = [
        // Profit on top of the cost, in 1/100 of a percent of the cost.
        'profit_bp' => null,
        // The price of a job goes up to the next whole step, in paisa.
        'round_paisa' => 100,
        // Wages the press reckons for each job, and for an hour of handwork.
        'labour_job_paisa' => null,
        'labour_hour_paisa' => null,
        // Room between two pieces for the cutter, in inches.
        'gap' => '0.125',
        // A part of a thousand impressions costs as much as a whole thousand.
        'full_thousand' => false,
        // One line in the morning: jobs to hand over today and late ones.
        'day_notice' => true,
        // The row of the product list the quotations use (PressItems).
        'item_id' => null,
    ];

    private const FIXED = [
        'papers_max' => 200,
        'machines_max' => 30,
        'finishes_max' => 60,
        // Sheets in a ream.
        'ream' => 500,
        // Largest side of a sheet or a piece, in inches.
        'side_max' => 120,
        'gap_max' => 2,
        'round_steps' => [1, 100, 500, 1000, 5000, 10000],
        // Into how many printing sheets a whole sheet is cut at most, each way.
        'cuts_max' => 6,
        'quantities' => 3,
        'quantity_max' => 10000000,
        'pages_max' => 3000,
        'leaves_max' => 1000,
        'copies_max' => 10,
        'colours_max' => 8,
        'finish_rows' => 8,
        'own_rows' => 6,
        'due_days_max' => 365,
        'per_page' => 30,
        // From and before which hour of the morning the notice goes.
        'news_hours' => [7, 12],
        'presets' => [],
        'samples' => ['papers' => [], 'machines' => [], 'finishes' => []],
    ];

    /** Kept, but no choice of a person: not in the change log. */
    private const QUIET = ['item_id'];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return array_replace(self::START, (array) config('hisabdali.press.defaults'));
    }

    /** @return array<string, mixed> */
    public static function of(Business $business): array
    {
        $start = self::defaults();

        return array_replace($start, array_intersect_key((array) (($business->settings ?? [])['press'] ?? []), $start));
    }

    /** A fixed limit or list. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.press.'.$key, self::FIXED[$key] ?? null);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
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

            $saved = array_replace((array) (($row->settings ?? [])['press'] ?? []), $given);
            $row->forceFill(['settings' => ['press' => $saved] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare(array_diff_key($old, array_flip(self::QUIET)), array_diff_key(self::of($row), array_flip(self::QUIET)));

            if ($changes !== []) {
                Audit::record('service.press.settings.updated', $row, summary: __('press_rates.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
