<?php

namespace App\Modules\MessMoney\Support;

use App\Models\Business;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\MessException;
use App\Modules\Mess\Support\MessSettings;

/**
 * M54.05 How each heading of costs is shared among the members:
 *
 *   meal   by meals (bazar at the start)
 *   equal  alike among those who were here
 *   seat   by seats held
 *   rent   in the proportion of the rents of the seats held (rent of the house
 *          at the start); alike while a rent is missing, or one seat would pay all
 *
 * by_days: only for the days somebody was here. out: who has no part in it.
 * Kept in the settings of the mess ("ways"); a finished month keeps its own.
 *
 * Added by hand (batch 33).
 */
final class Ways
{
    public const ALL = ['meal', 'equal', 'seat', 'rent'];

    public const BAZAR = '5130';

    public const RENT = '5100';

    /** @return array{way: string, by_days: bool, out: list<string>, said: bool} said = somebody chose it */
    public static function of(Business $business, string $accountId, string $code): array
    {
        $said = MessSettings::of($business)['ways'][$accountId] ?? null;

        if (is_array($said) && in_array($said['way'] ?? null, self::ALL, true)) {
            return ['way' => $said['way'], 'by_days' => (bool) ($said['by_days'] ?? false), 'out' => array_values(array_filter((array) ($said['out'] ?? []), 'is_string')), 'said' => true];
        }

        $way = match ($code) {
            self::BAZAR => 'meal', self::RENT => 'rent', default => 'equal'
        };

        return ['way' => $way, 'by_days' => self::usualDays($way), 'out' => [], 'said' => false];
    }

    /** The persons (party ids) behind the members of "out": who left and came back is still the same one. @param list<string> $out @return list<string> */
    public static function persons(Business $business, array $out): array
    {
        return $out === [] ? [] : MessMember::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', $out)->pluck('party_id')->map(strval(...))->unique()->values()->all();
    }

    public static function usualDays(string $way): bool
    {
        return in_array($way, ['seat', 'rent'], true);
    }

    /** @param array<string, array{way: string, by_days: bool, out: list<string>}> $ways by account id; the others stay as they are */
    public static function save(Business $business, array $ways): void
    {
        foreach ($ways as $w) {
            in_array($w['way'], self::ALL, true) || throw new MessException('mess_money.errors.way');
        }

        MessSettings::save($business, ['ways' => $ways + MessSettings::of($business)['ways']]);
    }
}
