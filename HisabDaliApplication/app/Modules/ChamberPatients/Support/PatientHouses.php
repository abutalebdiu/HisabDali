<?php

namespace App\Modules\ChamberPatients\Support;

use App\Models\Business;
use Illuminate\Support\Facades\Lang;

/**
 * M76.01, M77 Whose patients: those of a doctor's chamber, or those of a
 * diagnostic centre. Table, writer and pages are the same; module,
 * permissions, the names of the routes, the opinion of the lawyer and the
 * text of the consent are of the house. The house comes from the route
 * default "house" or from the modules of the business, never from what
 * somebody sends. The way of EduStudents\Support\Houses. Added by hand
 * (batch 45).
 */
final class PatientHouses
{
    public const CHAMBER = 'chamber';

    public const DIAGNOSTIC = 'diagnostic';

    /** house => module, area of permissions, start of the route names, own words, setting with the version of the consent */
    private const ALL = [
        self::CHAMBER => ['module' => 'M76', 'area' => 'health.chamber', 'route' => 'panel.chamber_', 'words' => 'chamber_patients', 'version' => 'consent_version'],
        self::DIAGNOSTIC => ['module' => 'M77', 'area' => 'health.diagnostic', 'route' => 'panel.diag_', 'words' => 'diag_patients', 'version' => 'diag_consent_version'],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::ALL);
    }

    /** @return array{module: string, area: string, route: string, words: string, version: string} */
    public static function get(string $house): array
    {
        return self::ALL[$house] ?? throw new \InvalidArgumentException('Unknown house: '.$house);
    }

    /** The house of the page that is open, if its module is on; else the first one that is on; null = this business keeps no patients. */
    public static function of(Business $b): ?string
    {
        $modules = $b->enabledModules();
        $on = array_values(array_filter(self::keys(), fn (string $h) => in_array(self::get($h)['module'], $modules, true)));
        $page = request()->route()?->parameter('house');

        return in_array($page, $on, true) ? $page : ($on[0] ?? null);
    }

    public static function has(Business $b, string $house): bool
    {
        return in_array(self::get($house)['module'], $b->enabledModules(), true);
    }

    /** "health.diagnostic.patient.view" */
    public static function key(string $house, string $ending): string
    {
        return self::get($house)['area'].'.'.$ending;
    }

    /** route('diagnostic', 'patients.index') = panel.diag_patients.index */
    public static function route(string $house, string $page, mixed $with = []): string
    {
        return route(self::get($house)['route'].$page, $with);
    }

    /** The words of a page: a centre has a few of its own (lang diag_patients), all others are those of a chamber (lang chamber_patients). @param array<string, mixed> $values */
    public static function say(string $house, string $key, array $values = [], ?string $locale = null): mixed
    {
        $common = 'chamber_patients.'.$key;
        $own = self::get($house)['words'].'.'.$key;

        if ($own === $common || ! Lang::has($own, $locale)) {
            return __($common, $values, $locale);
        }

        return is_array($words = __($own, $values, $locale)) ? array_replace_recursive((array) __($common, $values, $locale), $words) : $words;
    }

    /** The words of the page of the opinions (lang chamber_gates): a centre has a few of its own ("chamber_gates.diagnostic.title"). @param array<string, mixed> $values */
    public static function gate(string $house, string $key, array $values = [], ?string $locale = null): string
    {
        $own = 'chamber_gates.'.$house.'.'.$key;

        return (string) __(Lang::has($own, $locale) ? $own : 'chamber_gates.'.$key, $values, $locale);
    }

    /** The text of the consent that is shown now. */
    public static function version(string $house): string
    {
        return (string) ChamberSettings::get(self::get($house)['version']);
    }
}
