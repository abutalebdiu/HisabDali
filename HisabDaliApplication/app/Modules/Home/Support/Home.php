<?php

namespace App\Modules\Home\Support;

use App\Models\Business;
use App\Support\Access\CurrentBusiness;

/**
 * M52, M53 A business that is a home: the own book of a person ("personal")
 * or of a family. Its words are kept encrypted (HomeWords), AI reads nothing
 * of it until the owner says yes (HomeAi), and its menu leaves out what only
 * a shop needs. Which types these are: config hisabdali.home.types.
 *
 * Batch 33: a mess (M54) and a landlord (M55) stand in the same part of the
 * plan, with the same promise about private words and AI (isPrivate), but
 * they keep menus and pages of their own (is() says no).
 *
 * Added by hand (batch 32).
 */
final class Home
{
    public const PERSONAL = 'personal';

    public const FAMILY = 'family';

    /** Container key of the types already looked up in this request. */
    private const KNOWN = 'hisab.home.known';

    /** Types whose words are encrypted, whose log names no sum or person, and which AI reads only after the owner's yes (batch 33). @return list<string> */
    public static function privateTypes(): array
    {
        return array_values((array) config('hisabdali.home.private_types', [self::PERSONAL, self::FAMILY]));
    }

    public static function isPrivate(Business|string|null $business): bool
    {
        return self::isOf($business, self::privateTypes());
    }

    /** @return list<string> */
    public static function types(): array
    {
        return array_values((array) config('hisabdali.home.types', [self::PERSONAL, self::FAMILY]));
    }

    public static function is(Business|string|null $business): bool
    {
        return self::isOf($business, self::types());
    }

    /** @param list<string> $types */
    private static function isOf(Business|string|null $business, array $types): bool
    {
        if ($business instanceof Business) {
            return in_array((string) $business->type, $types, true);
        }
        if ($business === null || $business === '') {
            return false;
        }
        if (($open = CurrentBusiness::get()) !== null && (string) $open->getKey() === $business) {
            return self::isOf($open, $types);
        }

        $known = app()->bound(self::KNOWN) ? app(self::KNOWN) : [];
        $known[$business] ??= (string) Business::query()->whereKey($business)->value('type');
        app()->instance(self::KNOWN, $known);

        return in_array($known[$business], $types, true);
    }

    public static function isFamily(Business $business): bool
    {
        return (string) $business->type === self::FAMILY;
    }
}
