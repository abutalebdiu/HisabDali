<?php

namespace App\Modules\RentalHandovers\Support;

use App\Models\Asset;
use App\Modules\RentalHandovers\Models\RentalHandover;
use App\Modules\Vehicles\Support\Vehicles;

/** M39.02 Words that several pages of a handover show; $locale for the paper of a business in its own language. Added by hand (batch 24). */
final class HandoverWords
{
    /** The name of a thing of the list. @param array{key: string, label?: ?string} $thing */
    public static function thing(array $thing, ?string $locale = null): string
    {
        return ($thing['label'] ?? null) !== null ? (string) $thing['label'] : (string) __('rental_handovers.things.'.$thing['key'], [], $locale);
    }

    /** What the tank of a vehicle is called: fuel, charge (battery), or null when it takes neither. */
    public static function tank(Asset $vehicle): ?string
    {
        return match (Vehicles::detail($vehicle)->fuel) {
            'none' => null,
            'battery' => 'charge',
            default => 'fuel',
        };
    }

    /** "অর্ধেক", "৩/৮". */
    public static function level(?int $eighths, ?string $locale = null): string
    {
        return (string) __('rental_handovers.levels.'.($eighths ?? 'none'), [], $locale);
    }

    /** Things that are worse than when the vehicle was given. @return list<array{key: string, label: ?string, state: string, note: ?string}> as they came back */
    public static function worse(RentalHandover $out, RentalHandover $back): array
    {
        $before = collect((array) $out->things)->keyBy('key');

        return array_values(array_filter((array) $back->things, fn (array $t) => $t['state'] !== RentalHandover::OK && ($before[$t['key']]['state'] ?? null) !== $t['state'] && ($before[$t['key']]['state'] ?? null) !== 'missing'));
    }
}
