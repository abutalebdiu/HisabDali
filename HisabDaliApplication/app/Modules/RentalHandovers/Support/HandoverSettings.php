<?php

namespace App\Modules\RentalHandovers\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M39.02 What a business sets about handing over vehicles
 * (/panel/rental_handovers/settings), kept as businesses.settings
 * "rental_handovers" over the starting values of
 * config('hisabdali.rental_handovers'), and the fixed limits that are config
 * only. Added by hand (batch 24).
 */
final class HandoverSettings
{
    /** Things that come with a vehicle; the names are in the language files. */
    public const THINGS = ['spare_wheel', 'jack', 'tools', 'papers', 'first_aid', 'mats', 'ac', 'horn', 'lights'];

    public const EDITABLE = [
        // Things asked for on both sides, and names the business added itself.
        'things' => self::THINGS,
        'own_things' => [],
        // Coming back so many minutes late costs nothing.
        'grace_minutes' => 30,
        // What an eighth of a tank costs, in paisa; empty = typed each time.
        'fuel_eighth_paisa' => null,
    ];

    /** Config only. */
    private const FIXED = [
        'grace_max' => 720,
        'own_max' => 12,
        'own_letters' => 60,
        // Days back a handover can still be written; a clock that is some minutes ahead is fine.
        'back_days' => 31,
        'ahead_minutes' => 5,
        'km_max' => 9999999,
        'photos_max' => 12,
        'photo_kb' => 8192,
        'photo_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'photo_side' => 1600,
        'thumb_side' => 400,
        // Months after the vehicle came back (or the booking was cancelled) when the pictures go; while money is still open they stay up to the second number.
        'photo_months' => 6,
        'photo_months_open' => 18,
        'job_time' => '03:40',
    ];

    /** @return array{things: list<string>, own_things: list<string>, grace_minutes: int, fuel_eighth_paisa: ?int} */
    public static function of(Business $business): array
    {
        $saved = (array) (($business->settings ?? [])['rental_handovers'] ?? []);

        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.rental_handovers'), self::EDITABLE), array_intersect_key($saved, self::EDITABLE));
    }

    public static function get(string $key): mixed
    {
        return config('hisabdali.rental_handovers.'.$key, self::FIXED[$key] ?? null);
    }

    /**
     * The list of a business as it is now, for giving a vehicle.
     *
     * @return list<array{key: string, label: ?string}> label only of an own thing
     */
    public static function list(Business $business): array
    {
        $rules = self::of($business);
        $out = array_map(fn (string $key) => ['key' => $key, 'label' => null], array_values(array_intersect(self::THINGS, (array) $rules['things'])));

        foreach ((array) $rules['own_things'] as $name) {
            // By its name, so that a list changed while a form was open does not mix two things up.
            $out[] = ['key' => 'own_'.substr(sha1((string) $name), 0, 10), 'label' => (string) $name];
        }

        return $out;
    }

    /** @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));
            $row->forceFill(['settings' => ['rental_handovers' => $new] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $flat = fn (array $s) => ['things' => implode(', ', $s['things']), 'own_things' => implode(', ', $s['own_things'])] + $s;
            $changes = Audit::compare($flat($old), $flat($new));

            if ($changes !== []) {
                Audit::record('transport.rental.handover.settings', $row, summary: __('rental_handovers.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
