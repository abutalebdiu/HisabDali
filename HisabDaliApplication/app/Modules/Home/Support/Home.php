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
 * Added by hand (batch 32).
 */
final class Home
{
    public const PERSONAL = 'personal';

    public const FAMILY = 'family';

    /** Container key of the types already looked up in this request. */
    private const KNOWN = 'hisab.home.known';

    /** @return list<string> */
    public static function types(): array
    {
        return array_values((array) config('hisabdali.home.types', [self::PERSONAL, self::FAMILY]));
    }

    public static function is(Business|string|null $business): bool
    {
        if ($business instanceof Business) {
            return in_array((string) $business->type, self::types(), true);
        }
        if ($business === null || $business === '') {
            return false;
        }
        if (($open = CurrentBusiness::get()) !== null && (string) $open->getKey() === $business) {
            return self::is($open);
        }

        $known = app()->bound(self::KNOWN) ? app(self::KNOWN) : [];
        $known[$business] ??= (string) Business::query()->whereKey($business)->value('type');
        app()->instance(self::KNOWN, $known);

        return in_array($known[$business], self::types(), true);
    }

    public static function isFamily(Business $business): bool
    {
        return (string) $business->type === self::FAMILY;
    }
}
