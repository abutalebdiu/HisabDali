<?php

namespace App\Modules\HotelBills\Support;

use App\Models\Business;
use App\Modules\EventMoney\Support\EventRules;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\Stock\Support\Num;
use App\Support\Display;

/**
 * M69.04 The rules of a hotel: hours of check-in and check-out in words, the
 * advance that is asked, and what is kept of the money when a booking is
 * called off so many days before the arrival or the guest does not come. All
 * of it is typed by the business; nothing is proposed. A booking keeps a copy
 * of the day it was made (hotel_stays.rules), so that a later change does not
 * touch it. The sums are reckoned as for events (EventRules).
 *
 *     ['check_in' => 'দুপুর ২টা', 'check_out' => 'সকাল ১১টা', 'advance_type' => percent|amount|null, 'advance_value' => '30',
 *      'cancel' => [['days' => 7, 'percent' => '10', 'words' => ''], ...most days first], 'no_show' => '100', 'words' => 'words']
 *
 * Added by hand (batch 41).
 */
final class StayRules
{
    public const NONE = ['check_in' => null, 'check_out' => null, 'advance_type' => null, 'advance_value' => null, 'cancel' => [], 'no_show' => null, 'words' => null];

    /** @return array<string, mixed> */
    public static function of(Business $business): array
    {
        return array_replace(self::NONE, array_intersect_key((array) BillSettings::of($business)['rules'], self::NONE));
    }

    /** The rules as they stand now, to be kept with a new booking. @return array<string, mixed> */
    public static function copy(Business $business): array
    {
        return self::of($business);
    }

    /** The rules a booking was made with. @return array<string, mixed> */
    public static function ofStay(HotelStay $stay, ?Business $business = null): array
    {
        return $stay->rules !== null ? array_replace(self::NONE, array_intersect_key((array) $stay->rules, self::NONE)) : self::of($business ?? Business::query()->findOrFail($stay->business_id));
    }

    /** @param array<string, mixed> $values as described above */
    public static function save(Business $business, array $values): void
    {
        $rows = array_values((array) ($values['cancel'] ?? []));
        usort($rows, fn (array $a, array $b) => $b['days'] <=> $a['days']);
        BillSettings::save($business, ['rules' => ['cancel' => $rows] + array_intersect_key($values, self::NONE) + self::NONE]);
    }

    /** The advance that was asked, in paisa; 0 = none. @param array<string, mixed> $rules */
    public static function advance(array $rules, int $total): int
    {
        return EventRules::advance($rules, $total);
    }

    /** The row that counts when a booking is called off on $today; null = no rule for it. @param array<string, mixed> $rules @return array{days: int, percent: string, words: ?string}|null */
    public static function cancelRow(array $rules, string $arriveOn, string $today): ?array
    {
        return EventRules::cancelRow($rules, $arriveOn, $today);
    }

    /** What stays with the hotel of the money that was paid, by the rules; null = no rule. @param array<string, mixed> $rules @param string $state cancelled or no_show */
    public static function kept(array $rules, string $state, string $arriveOn, string $today, int $paid): ?int
    {
        if ($state === HotelStay::NO_SHOW) {
            return blank($rules['no_show']) ? null : min($paid, Num::mulDiv($paid, (int) round((float) $rules['no_show'] * 100), 10000));
        }

        return EventRules::kept($rules, $arriveOn, $today, $paid);
    }

    /** The rules in words, one a line, for a page or a paper. @param array<string, mixed>|null $rules @return list<string> */
    public static function words(?array $rules): array
    {
        $rules = array_replace(self::NONE, (array) $rules);
        $n = fn (mixed $v) => Display::number(self::plain($v));
        $out = [];

        foreach (['check_in', 'check_out'] as $hour) {
            filled($rules[$hour]) && $out[] = (string) __('hotel_bills.rules.says.'.$hour, ['words' => $rules[$hour]]);
        }

        $rules['advance_type'] !== null && $rules['advance_value'] !== null && $out[] = (string) __('hotel_bills.rules.says.advance_'.$rules['advance_type'], ['n' => $rules['advance_type'] === 'percent' ? $n($rules['advance_value']) : Display::money($rules['advance_value'])]);

        foreach ((array) $rules['cancel'] as $row) {
            $out[] = trim(__('hotel_bills.rules.says.'.((int) $row['days'] === 0 ? 'cancel_rest' : 'cancel'), ['days' => $n($row['days']), 'n' => $n($row['percent'])]).' '.(string) ($row['words'] ?? ''));
        }

        filled($rules['no_show']) && $out[] = (string) __('hotel_bills.rules.says.no_show', ['n' => $n($rules['no_show'])]);
        filled($rules['words']) && $out[] = (string) $rules['words'];

        return $out;
    }

    /** "12.50" as 12.5. */
    public static function plain(mixed $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }
}
