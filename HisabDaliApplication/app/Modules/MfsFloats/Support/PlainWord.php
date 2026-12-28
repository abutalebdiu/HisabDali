<?php

namespace App\Modules\MfsFloats\Support;

use App\Support\BanglaInput;
use App\Support\FieldRules;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M65 The few words an agent can write (a name of a float, a note on a day, why
 * something was taken back). Nothing of a customer belongs there: six or more
 * digits in a row are refused, Bangla digits too, spaces and dashes taken off.
 * Added by hand (batch 39).
 */
final class PlainWord
{
    /** @return list<mixed> */
    public static function rules(int $max): array
    {
        return [...FieldRules::shortText($max), function (string $attribute, mixed $value, Closure $fail): void {
            self::hasNumber((string) $value) && $fail(__('mfs_floats.errors.number_in_words'));
        }];
    }

    /** The same for the words of a common transfer, when one of its places is a float. @param list<mixed> $accountIds @return list<Closure> */
    public static function forMove(array $accountIds): array
    {
        $ids = array_filter($accountIds, fn ($id) => is_string($id) && Str::isUuid($id));

        return $ids === [] || ! DB::table('mfs_floats')->whereIn('account_id', $ids)->exists() ? [] : [function (string $attribute, mixed $value, Closure $fail): void {
            self::hasNumber((string) $value) && $fail(__('mfs_floats.errors.number_in_words'));
        }];
    }

    public static function hasNumber(string $words): bool
    {
        return preg_match('/\d{6,}/', (string) preg_replace('/[\s\p{Pd}\p{Cf}._,\/()+*]+/u', '', (string) BanglaInput::digits($words))) === 1;
    }
}
