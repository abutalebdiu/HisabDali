<?php

namespace App\Modules\TravelPackages\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M44 What a travel agency sets for itself, kept as businesses.settings
 * "travel" over the starting values of config('hisabdali.travel.defaults'),
 * and the fixed limits that are config only (config('hisabdali.travel')).
 *
 * Bookings (T2) and air tickets (T3) keep their keys here too: put the
 * starting value into config travel.defaults, read of($business)['key'],
 * write save($business, ['key' => …]) after your own request has checked it.
 * Keys without a starting value are not kept.
 *
 * Added by hand (batch 27).
 */
final class TravelSettings
{
    /** The four registrations of an agency: <key>_no and <key>_until in the settings. */
    public const LICENCES = ['agency', 'tour', 'hajj', 'umrah'];

    /**
     * agency_no, agency_until, tour_no, tour_until, hajj_no, hajj_until, umrah_no, umrah_until (null = not written),
     * passport_months, vaccine_days, vaccine_years, vaccine_years_other, keep_months, and the keys of the other parts.
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return array_replace([
            'agency_no' => null, 'agency_until' => null, 'tour_no' => null, 'tour_until' => null, 'hajj_no' => null, 'hajj_until' => null, 'umrah_no' => null, 'umrah_until' => null,
            'passport_months' => 6, 'vaccine_days' => 10, 'vaccine_years' => 5, 'vaccine_years_other' => 3, 'keep_months' => 12,
        ], (array) config('hisabdali.travel.defaults'));
    }

    /** @return array<string, mixed> */
    public static function of(Business $business): array
    {
        $start = self::defaults();

        return array_replace($start, array_intersect_key((array) (($business->settings ?? [])['travel'] ?? []), $start));
    }

    /** A fixed limit or list. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.travel.'.$key);
    }

    /**
     * One registration of the agency, as papers and warnings need it.
     *
     * @param  string  $key  agency, tour, hajj or umrah
     * @return array{key: string, label: string, number: ?string, until: ?string, missing: bool, over: bool}
     */
    public static function licence(Business $business, string $key): array
    {
        $set = self::of($business);
        [$number, $until] = [$set[$key.'_no'] ?? null, $set[$key.'_until'] ?? null];

        return ['key' => $key, 'label' => (string) __('travel_packages.licences.'.$key), 'number' => $number, 'until' => $until,
            'missing' => blank($number) || blank($until), 'over' => filled($until) && $until < self::today()];
    }

    /** "ট্রাভেল এজেন্সি নিবন্ধন নম্বর ১২৩৪, মেয়াদ ১ জানুয়ারি ২০২৯" for a paper given to a customer; null when no number is written. */
    public static function licenceText(Business $business, string $key, ?string $locale = null): ?string
    {
        $row = self::licence($business, $key);

        if (blank($row['number'])) {
            return null;
        }

        return (string) __('travel_packages.licence_text'.(filled($row['until']) ? '' : '_no_date'), ['name' => __('travel_packages.licences.'.$key, [], $locale), 'number' => $row['number'], 'date' => filled($row['until']) ? Display::date(CarbonImmutable::parse($row['until'])) : ''], $locale);
    }

    /** Which registrations a package of a kind has to carry. @return list<string> */
    public static function neededFor(string $kind): array
    {
        return match ($kind) {
            'hajj' => ['agency', 'hajj'],
            'umrah' => ['agency', 'umrah'],
            'tour' => ['agency', 'tour'],
            default => ['agency'],
        };
    }

    /** Warnings for the agency's own pages: not written, or over. @param list<string>|null $keys @return list<string> */
    public static function warnings(Business $business, ?array $keys = null): array
    {
        $out = [];

        foreach ($keys ?? ['agency'] as $key) {
            $row = self::licence($business, $key);

            if ($row['over']) {
                $out[] = (string) __('travel_packages.licence_over', ['name' => $row['label'], 'date' => Display::date(CarbonImmutable::parse($row['until']))]);
            } elseif ($row['missing']) {
                $out[] = (string) __('travel_packages.licence_missing', ['name' => $row['label']]);
            }
        }

        return $out;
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

            $saved = array_replace((array) (($row->settings ?? [])['travel'] ?? []), $given);
            $row->forceFill(['settings' => ['travel' => $saved] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $flat = fn (array $s) => array_map(fn ($v) => is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : $v, $s);
            $changes = Audit::compare($flat($old), $flat(self::of($row)));

            if ($changes !== []) {
                Audit::record('service.travel.settings.updated', $row, summary: __('travel_packages.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
