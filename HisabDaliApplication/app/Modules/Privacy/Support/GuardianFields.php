<?php

namespace App\Modules\Privacy\Support;

use App\Modules\AccountSecurity\Support\Mobile;
use App\Modules\Privacy\Models\Consent;
use App\Support\FieldRules;

/**
 * M26.04 What is asked about the guardian of somebody under 18, the same on
 * sign-up and on the page before the account (batch 49): name, relation, a
 * mobile that is not the person's own, and the code that went there. Added by hand.
 */
final class GuardianFields
{
    public const ALL = ['guardian_name', 'guardian_mobile', 'guardian_relation'];

    /** @param list<string> $first rules before each, such as "required" @return array<string, array<int, mixed>> */
    public static function rules(array $first): array
    {
        return [
            'guardian_name' => [...$first, ...FieldRules::personName()],
            'guardian_mobile' => [...$first, ...FieldRules::mobile()],
            'guardian_relation' => [...$first, ...FieldRules::oneOf(Consent::RELATIONS)],
        ];
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        return array_intersect_key((array) __('consents.fields'), array_flip([...self::ALL, 'guardian_otp', 'is_minor']));
    }

    /** @param array<string, mixed> $data @return array{name: string, mobile: string, relation: string} */
    public static function of(array $data): array
    {
        return ['name' => (string) $data['guardian_name'], 'mobile' => (string) $data['guardian_mobile'], 'relation' => (string) $data['guardian_relation']];
    }

    /** The second answer of the question about the age ("in:0,1"), however it was sent. */
    public static function saysMinor(mixed $answer): bool
    {
        return is_scalar($answer) && is_numeric((string) $answer) && (int) $answer === 1;
    }

    /** MSG-M26.04-06: nobody is their own guardian. */
    public static function sameNumber(mixed $own, mixed $guardian): bool
    {
        $guardian = is_string($guardian) ? Mobile::normalize($guardian) : null;

        return $guardian !== null && is_string($own) && $guardian === Mobile::normalize($own);
    }
}
