<?php

namespace App\Modules\Hatchery\Support;

use App\Models\Business;
use App\Modules\Hatchery\Models\HatchCost;
use App\Modules\LivestockBooks\Support\LivestockBooksSettings;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M85.05 Values of the hatchery; config('hisabdali.hatchery.…') wins over
 * these. Nothing about how much to give, how many live or what it costs is
 * proposed. Whether a fish farm has a hatchery at all is
 * businesses.settings.hatchery.on, or that a round or brood fish were written.
 * Added by hand (batch 47).
 */
final class HatchSettings
{
    /** Spawn and fry are fish sold: the income of animals, poultry and fish (to confirm with the accountant). */
    public const SOLD = LivestockBooksSettings::SOLD;

    private const DEFAULTS = [
        // Rows on one form of sale: shown at once, and at most.
        'sale_rows' => 3,
        'sale_rows_max' => 12,
        // Above it is a slip of the finger.
        'brood_max' => 100000,
        'gram_max' => 100000000,
        'piece_max' => 2000000000,
        'per_kg_max' => 1000000,
        'hours_max' => 2000,
        'per_page' => 25,
        'list_max' => 300,
        // Heading of what was bought or used, by kind. To confirm with the accountant.
        'headings' => ['hormone' => '5982', 'medicine' => '5982', 'feed' => '5981', 'brood' => '5980', 'labour' => '5140', 'carriage' => '5200', 'oxygen' => '5290', 'electricity' => '5290', 'other' => '5290'],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.hatchery.'.$key) ?? self::DEFAULTS[$key];
    }

    /** Code of the heading a kind of cost stands on. */
    public static function heading(string $kind): string
    {
        in_array($kind, HatchCost::KINDS, true) || throw new \InvalidArgumentException("No such cost: {$kind}");

        return (string) (((array) self::get('headings'))[$kind] ?? '5290');
    }

    /** Does this fish farm have a hatchery? His own tick, or something was written of one. */
    public static function has(Business $business): bool
    {
        return ModuleSwitch::on($business, 'M85') && ((bool) data_get($business->settings, 'hatchery.on', false)
            || DB::table('hatch_runs')->where('business_id', $business->getKey())->exists() || DB::table('hatch_broods')->where('business_id', $business->getKey())->exists());
    }

    /** His own tick, for the list of papers (Licences). */
    public static function say(Business $business, bool $on): void
    {
        DB::transaction(function () use ($business, $on) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $settings = is_array($row->settings) ? $row->settings : [];
            $settings['hatchery'] = ['on' => $on] + (array) ($settings['hatchery'] ?? []);
            $row->forceFill(['settings' => $settings])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            Audit::record('agri.fishery.hatchery.said', $business, summary: (string) __('hatchery.audit.'.($on ? 'has' : 'has_not'), [], 'bn'), business: $business);
        });
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** @throws HatchException day_ahead, day_before */
    public static function day(string $day, ?string $first = null, string $field = 'day'): string
    {
        $day > self::today() && throw new HatchException('day_ahead', [], $field);
        $first !== null && $day < $first && throw new HatchException('day_before', ['day' => Display::date(CarbonImmutable::parse($first))], $field);

        return $day;
    }
}
