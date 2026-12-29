<?php

namespace App\Modules\EduStudents\Support;

use App\Models\Business;
use Illuminate\Support\Facades\Lang;

/**
 * M73, M74 Which house a page or a row belongs to: a school or madrasa, or a
 * coaching centre. Students, guardians, fees, SMS and reports are the same
 * tables and the same code; module, permissions, voucher and the names of
 * the routes are of the house. The house comes from the route defaults
 * ("house"), never from what somebody sends. Added by hand (batch 43).
 */
final class Houses
{
    public const SCHOOL = 'school';

    public const COACHING = 'coaching';

    /** Batch 44 (M75): a private tutor. What he teaches at one place is a batch (EduBatches), so everything said of batches holds for him too. */
    public const TUTOR = 'tutor';

    /** house => module, area of permissions, voucher of a receipt, start of the route names */
    private const ALL = [
        self::SCHOOL => ['module' => 'M73', 'area' => 'education.school', 'fee' => 'school_fee', 'route' => 'panel.school_'],
        self::COACHING => ['module' => 'M74', 'area' => 'education.coaching', 'fee' => 'coaching_fee', 'route' => 'panel.coaching_'],
        self::TUTOR => ['module' => 'M75', 'area' => 'education.tutor', 'fee' => 'tutor_fee', 'route' => 'panel.tutor_'],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::ALL);
    }

    /** Several groups for one student, each with its own fee: the batches of a coaching centre or of a tutor. A school has one class. */
    public static function batches(string $house): bool
    {
        return $house !== self::SCHOOL;
    }

    /** @return array{module: string, area: string, fee: string, route: string} */
    public static function get(string $house): array
    {
        return self::ALL[$house] ?? throw new \InvalidArgumentException('Unknown house: '.$house);
    }

    /** "education.school.fee.take" */
    public static function key(string $house, string $ending): string
    {
        return self::get($house)['area'].'.'.$ending;
    }

    /** The address of a page of this house: route($house, 'fees.index') = panel.school_fees.index. */
    public static function route(string $house, string $page, mixed $with = []): string
    {
        return route(self::get($house)['route'].$page, $with);
    }

    /** The words of a page: a tutor and a coaching centre have a few of their own ("edu_fees.tutor.title" goes before "edu_fees.title"). @param array<string, mixed> $values */
    public static function say(string $house, string $key, array $values = [], ?string $locale = null): mixed
    {
        [$file, $rest] = explode('.', $key, 2);
        $own = $file.'.'.$house.'.'.$rest;

        if ($house === self::SCHOOL || ! Lang::has($own, $locale)) {
            return __($key, $values, $locale);
        }

        // Of a list only the words that are other than the common ones stand there.
        return is_array($words = __($own, $values, $locale)) ? array_replace_recursive((array) __($key, $values, $locale), $words) : $words;
    }

    /** The houses whose module is on in a business. @return list<string> */
    public static function on(Business $business): array
    {
        $on = $business->enabledModules();

        return array_values(array_filter(self::keys(), fn (string $h) => in_array(self::ALL[$h]['module'], $on, true)));
    }

    /** The house whose receipts this voucher type writes; null for every other type. */
    public static function ofVoucher(string $type): ?string
    {
        foreach (self::ALL as $house => $h) {
            if ($type === $h['fee']) {
                return $house;
            }
        }

        return null;
    }
}
