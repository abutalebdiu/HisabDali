<?php

namespace App\Modules\MyVoice\Support;

use App\Models\Account;
use App\Models\Business;

/** M56.05 Which heading of a cost or an income a word means: the lists of config hisabdali.my_voice.headings, then the person's own headings by their names. Added by hand (batch 34). */
final class Headings
{
    /** @param list<string> $keys @return ?array{0: string} code of the account */
    public static function expense(array $keys): ?array
    {
        $code = self::best($keys, (array) config('hisabdali.my_voice.headings.expense', []));

        return $code === null ? null : [$code];
    }

    /** @param list<string> $keys @return ?array{0: string, 1: bool} code, and whether the word alone says that money came in ("বোনাস"; "বেতন" does not) */
    public static function income(array $keys): ?array
    {
        $code = self::best($keys, (array) config('hisabdali.my_voice.headings.income_only', []));

        if ($code !== null) {
            return [$code, true];
        }

        $code = self::best($keys, (array) config('hisabdali.my_voice.headings.income', []));

        return $code === null ? null : [$code, false];
    }

    /** id of the account of an item: by its code, else by a heading of the business whose name was said. @param array<string, string> $names id => name */
    public static function account(Business $business, ?string $code, string $words, array $names): ?string
    {
        if ($code !== null) {
            $id = Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', $code)->value('id');

            if ($id !== null && isset($names[(string) $id])) {
                return (string) $id;
            }
        }

        $said = array_column(Words::cut($words), 'k');

        foreach ($names as $id => $name) {
            $parts = array_filter(array_column(Words::cut($name), 'k'), fn (string $k) => mb_strlen($k) > 2);

            if ($said !== [] && $parts !== [] && array_filter($parts, fn (string $p) => array_filter($said, fn (string $k) => Words::says($k, $p)) === []) === []) {
                return (string) $id;
            }
        }

        return null;
    }

    /** The longest phrase wins, then the one that was said last. @param array<int|string, list<string>> $lists */
    private static function best(array $keys, array $lists): ?string
    {
        $best = null;
        $score = [0, -1];

        foreach ($lists as $code => $phrases) {
            foreach ($phrases as $phrase) {
                $parts = explode(' ', $phrase);

                for ($i = 0; $i + count($parts) <= count($keys); $i++) {
                    foreach ($parts as $n => $part) {
                        if (! Words::says($keys[$i + $n], $part)) {
                            continue 2;
                        }
                    }

                    if ([count($parts), $i] > $score) {
                        [$best, $score] = [(string) $code, [count($parts), $i]];
                    }
                }
            }
        }

        return $best;
    }
}
