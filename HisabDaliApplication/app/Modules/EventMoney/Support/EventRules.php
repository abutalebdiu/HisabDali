<?php

namespace App\Modules\EventMoney\Support;

use App\Models\Business;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventBookings\Support\EventSettings;
use App\Modules\Stock\Support\Num;
use App\Support\Display;
use Carbon\CarbonImmutable;

/**
 * M68.03 The rules of a business on money: what is asked at booking, when the
 * rest is due, and what is kept of the money when an event is called off so
 * many days before it. All of it is typed by the business; nothing is
 * proposed. A booking keeps a copy of the day it was booked
 * (event_bookings.rules), so that a later change does not touch it.
 *
 *     ['advance_type' => percent|amount|null, 'advance_value' => '30', 'rest' => before|day|after|null, 'rest_days' => 7,
 *      'cancel' => [['days' => 30, 'percent' => '10', 'words' => ''], ...most days first], 'move' => 'words', 'words' => 'words']
 *
 * Added by hand (batch 40).
 */
final class EventRules
{
    public const NONE = ['advance_type' => null, 'advance_value' => null, 'rest' => null, 'rest_days' => null, 'cancel' => [], 'move' => null];

    /** @return array<string, mixed> */
    public static function of(Business $business): array
    {
        return array_replace(self::NONE, array_intersect_key((array) EventSettings::of($business)['rules'], self::NONE));
    }

    /** The rules a booking was made with; those of the business for a date that is only held. @return array<string, mixed> */
    public static function ofBooking(EventBooking $booking, ?Business $business = null): array
    {
        return $booking->rules !== null ? array_replace(self::NONE, (array) $booking->rules) : self::of($business ?? Business::query()->findOrFail($booking->business_id));
    }

    /** @param array<string, mixed> $values as described above */
    public static function save(Business $business, array $values): void
    {
        $rows = array_values((array) ($values['cancel'] ?? []));
        usort($rows, fn (array $a, array $b) => $b['days'] <=> $a['days']);
        EventSettings::save($business, ['rules' => ['cancel' => $rows] + array_intersect_key($values, self::NONE) + self::NONE]);
    }

    /** The advance that was asked, in paisa; 0 = none. @param array<string, mixed> $rules */
    public static function advance(array $rules, int $total): int
    {
        if ($rules['advance_type'] === null || $rules['advance_value'] === null) {
            return 0;
        }

        return min($total, $rules['advance_type'] === 'percent' ? Num::mulDiv($total, (int) round((float) $rules['advance_value'] * 100), 10000) : (int) round((float) $rules['advance_value'] * 100));
    }

    /** Day the rest is due, or null when the business has no rule. @param array<string, mixed> $rules */
    public static function restDay(array $rules, string $eventOn): ?string
    {
        $day = CarbonImmutable::parse($eventOn);

        return match ($rules['rest']) {
            'before' => $day->subDays((int) $rules['rest_days'])->toDateString(),
            'day' => $eventOn,
            'after' => $day->addDays((int) $rules['rest_days'])->toDateString(),
            default => null,
        };
    }

    /** The row that counts when an event is called off on $today: the most days that are still left. Null = no rule for it. @param array<string, mixed> $rules @return array{days: int, percent: string, words: ?string}|null */
    public static function cancelRow(array $rules, string $eventOn, string $today): ?array
    {
        $left = (int) CarbonImmutable::parse($today)->diffInDays(CarbonImmutable::parse($eventOn), false);

        foreach ((array) $rules['cancel'] as $row) {
            if ($left >= (int) $row['days']) {
                return ['days' => (int) $row['days'], 'percent' => (string) $row['percent'], 'words' => $row['words'] ?? null];
            }
        }

        return null;
    }

    /** What stays with the business of the money that was paid, by the rules; null = no rule. @param array<string, mixed> $rules */
    public static function kept(array $rules, string $eventOn, string $today, int $paid): ?int
    {
        $row = self::cancelRow($rules, $eventOn, $today);

        return $row === null ? null : min($paid, Num::mulDiv($paid, (int) round((float) $row['percent'] * 100), 10000));
    }

    /** The rules in words, one a line, for a page or the sheet. @param array<string, mixed> $rules @return list<string> */
    public static function words(array $rules): array
    {
        $n = fn (mixed $v) => Display::number(rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'));
        $out = [];
        $rules['advance_type'] !== null && $rules['advance_value'] !== null && $out[] = (string) __('event_money.rules.says.advance_'.$rules['advance_type'], ['n' => $rules['advance_type'] === 'percent' ? $n($rules['advance_value']) : Display::money($rules['advance_value'])]);
        $rules['rest'] !== null && $out[] = (string) __('event_money.rules.says.rest_'.$rules['rest'], ['n' => $n($rules['rest_days'] ?? 0)]);

        foreach ((array) $rules['cancel'] as $row) {
            $out[] = trim(__('event_money.rules.says.'.((int) $row['days'] === 0 ? 'cancel_rest' : 'cancel'), ['days' => $n($row['days']), 'n' => $n($row['percent'])]).' '.(string) ($row['words'] ?? ''));
        }

        filled($rules['move']) && $out[] = (string) $rules['move'];

        return $out;
    }

    /** Nothing at all is written yet. @param array<string, mixed> $rules */
    public static function isEmpty(array $rules): bool
    {
        return $rules['advance_type'] === null && $rules['rest'] === null && $rules['cancel'] === [] && blank($rules['move']);
    }
}
