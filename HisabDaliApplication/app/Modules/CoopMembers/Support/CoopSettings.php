<?php

namespace App\Modules\CoopMembers\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M49 What an association sets for itself, kept as businesses.settings
 * "association" over the starting values of
 * config('hisabdali.association.defaults'); fixed limits and lists are config
 * only (config('hisabdali.association')). A key without a starting value is
 * not kept, so every part writes its keys there (null = not set yet).
 * Everything that costs a member money starts empty. Added by hand (batch 30).
 */
final class CoopSettings
{
    /** What kind of society it is; null = not asked yet. */
    public const REGISTERED = 'registered';

    public const UNREGISTERED = 'unregistered';

    public const LICENCE = 'licence';

    public const KINDS = [self::REGISTERED, self::UNREGISTERED, self::LICENCE];

    private const START = [
        'kind' => null, 'reg_number' => null, 'reg_on' => null, 'licence_words' => null,
        // Paisa; share_prices: list of {from: day, paisa: int}, the oldest first.
        'fee_paisa' => null, 'share_prices' => [], 'shares_least' => null, 'shares_most' => null, 'share_parts' => false,
        // M49.04: the account of every member who agreed, by SMS, once a month.
        'sms_monthly' => false,
        // M49.03 (CoopLoans): most as times of the savings, most a member may owe (paisa), one loan at a time, how many who stand surety; null = no check.
        'loan_times' => null, 'loan_most_paisa' => null, 'loan_one' => false, 'loan_guarantors' => null,
    ];

    private const FIXED = [
        'per_page' => 50,
        'sheet_max' => 300,
        'groups_max' => 60,
        'shares_max' => 100000,
        'money_max' => 10000000,
        // Section 15 of the Cooperative Societies Act 2001: nobody holds more than a fifth of all shares. A warning only.
        'fifth' => 5,
        'sms_max' => 500,
        'sms_day' => 1,
        'sms_hours' => [9, 20],
    ];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return array_replace(self::START, (array) config('hisabdali.association.defaults'));
    }

    /** @return array<string, mixed> */
    public static function of(Business $business): array
    {
        $start = self::defaults();

        return array_replace($start, array_intersect_key((array) (($business->settings ?? [])['association'] ?? []), $start));
    }

    /** A fixed limit or list. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.association.'.$key, self::FIXED[$key] ?? null);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    public static function registered(Business $business): bool
    {
        return self::of($business)['kind'] === self::REGISTERED;
    }

    /** The price of one share on a day, in paisa; null = none was set for it. */
    public static function sharePrice(Business $business, string $day): ?int
    {
        $price = null;

        foreach (collect((array) self::of($business)['share_prices'])->sortBy('from') as $row) {
            $row['from'] <= $day && $price = (int) $row['paisa'];
        }

        return $price;
    }

    /** Only keys with a starting value are taken; the rest of the settings stays. @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $given = array_intersect_key($values, $old);

            if ($given === []) {
                return;
            }

            $saved = array_replace((array) (($row->settings ?? [])['association'] ?? []), $given);
            $row->forceFill(['settings' => ['association' => $saved] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, self::of($row));

            if ($changes !== []) {
                Audit::record('community.association.settings.updated', $row, summary: __('coop_members.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
