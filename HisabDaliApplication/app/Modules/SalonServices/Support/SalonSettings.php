<?php

namespace App\Modules\SalonServices\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M42 What a salon sets for itself, kept as businesses.settings "salon" over
 * the starting values of config('hisabdali.salon.defaults'), and the fixed
 * limits that are config only (config('hisabdali.salon')).
 *
 * The parts of the salon (appointments, bills, packages, commission,
 * supplies, reminders) keep their own keys here too: put the starting value
 * into config salon.defaults, read of($business)['key'], write
 * save($business, ['key' => …]) after your own request has checked it. Keys
 * without a starting value are not kept.
 *
 * Added by hand (batch 26).
 */
final class SalonSettings
{
    /** Hours of the week that nobody has set yet, 0 = Sunday. */
    private const DAY = ['off' => false, 'from' => '10:00', 'to' => '20:00'];

    private const FIXED = [
        'kinds' => ['hair', 'beard', 'face', 'skin', 'nails', 'makeup', 'bridal', 'massage', 'henna', 'other'],
        'for_whom' => ['women', 'men', 'children', 'all'],
        // Minutes a service can take (least, most).
        'minutes' => [5, 720],
        // Services in one package (least, most).
        'package_parts' => [2, 20],
        'colours' => ['#2563EB', '#16A34A', '#D97706', '#DB2777', '#7C3AED', '#0891B2', '#DC2626', '#65A30D', '#9333EA', '#475569'],
        'per_page' => 50,
        // Least and most of what a salon sets.
        'slot_choices' => [5, 10, 15, 20, 30, 60],
        'ahead_range' => [1, 180],
        'grace_range' => [0, 120],
        'chairs_range' => [0, 100],
        'closed_max' => 60,
        // A day off of a staff member: at most this many days in one go, at most this far ahead.
        'off_days' => 90,
        'off_ahead' => 365,
        // Names and minutes to start from; no prices.
        'samples' => [],
    ];

    /** @return array<string, mixed> hours (7 rows: off, from, to), closed (days), slot_minutes, ahead_days, grace_minutes, chairs, and the keys of the other parts */
    public static function defaults(): array
    {
        return array_replace(
            ['hours' => array_fill(0, 7, self::DAY), 'closed' => [], 'slot_minutes' => 15, 'ahead_days' => 30, 'grace_minutes' => 15, 'chairs' => 0],
            (array) config('hisabdali.salon.defaults'),
        );
    }

    /** @return array<string, mixed> */
    public static function of(Business $business): array
    {
        $start = self::defaults();

        return array_replace($start, array_intersect_key((array) (($business->settings ?? [])['salon'] ?? []), $start));
    }

    /** A fixed limit or list. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.salon.'.$key, self::FIXED[$key] ?? null);
    }

    /** Has the salon looked at its hours yet? */
    public static function isSet(Business $business): bool
    {
        return isset((($business->settings ?? [])['salon'] ?? [])['hours']);
    }

    /**
     * Opening hours of a day ("2026-12-24"), or null when the salon is closed.
     *
     * @return array{from: string, to: string}|null
     */
    public static function open(Business $business, string $day): ?array
    {
        $set = self::of($business);
        $row = $set['hours'][CarbonImmutable::parse($day, 'Asia/Dhaka')->dayOfWeek] ?? self::DAY;

        return $row['off'] || in_array($day, (array) $set['closed'], true) ? null : ['from' => $row['from'], 'to' => $row['to']];
    }

    /** Only keys with a starting value are taken; the rest of the settings stays. @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $given = array_intersect_key($values, $old);
            $saved = array_replace((array) (($row->settings ?? [])['salon'] ?? []), $given);

            if ($given === []) {
                return;
            }

            $row->forceFill(['settings' => ['salon' => $saved] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $flat = fn (array $s) => array_map(fn ($v) => is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : $v, $s);
            $changes = Audit::compare($flat($old), $flat(self::of($row)));

            if ($changes !== []) {
                Audit::record('service.salon.settings.updated', $row, summary: __('salon_services.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
