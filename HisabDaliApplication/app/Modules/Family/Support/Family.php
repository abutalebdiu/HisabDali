<?php

namespace App\Modules\Family\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Family\Models\FamilyMember;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use App\Support\Fields\CustomFields;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M53 Small things every page of a family asks: is it one, what day is it,
 * and what the head set (businesses.settings "family": shares = tell who gave
 * more or less than the own part of the common costs; off at the start; batch
 * 33: remit_tick = "from the money from abroad" is ticked by itself, off;
 * summary_news = tell on the 1st that last month's summary is there, on).
 *
 * Added by hand (batch 32).
 */
final class Family
{
    /** The kinds of entries written on the pages of a family. */
    public const TYPES = ['expense', 'family_cost', 'family_give'];

    public static function on(?Business $business): bool
    {
        return $business !== null && in_array('M53', CustomFields::modulesOn($business), true);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    public static function shares(Business $business): bool
    {
        return (bool) (((array) (($business->settings ?? [])['family'] ?? []))['shares'] ?? false);
    }

    /** One of the head's switches (batch 33): remit_tick, summary_news. */
    public static function setting(Business $business, string $key, bool $else): bool
    {
        return (bool) (((array) (($business->settings ?? [])['family'] ?? []))[$key] ?? $else);
    }

    public static function saveSetting(Business $business, string $key, bool $on): void
    {
        DB::transaction(function () use ($business, $key, $on) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $all = (array) ($row->settings ?? []);
            $row->forceFill(['settings' => ['family' => [$key => $on] + (array) ($all['family'] ?? [])] + $all])->save();
            Audit::record('home.family.setting', $row, summary: __('family.audit.setting', ['what' => __('family.settings.'.$key, [], 'bn'), 'state' => __('family.settings.'.($on ? 'on' : 'off'), [], 'bn')], 'bn'), business: $row);
            CurrentBusiness::id() === (string) $row->getKey() && CurrentBusiness::get()->setAttribute('settings', $row->settings);
        });
    }

    /** Whether the parts are told, and how many parts each member carries. @param array<string, int> $parts member => parts */
    public static function saveShares(Business $business, bool $on, array $parts): void
    {
        DB::transaction(function () use ($business, $on, $parts) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $row->forceFill(['settings' => ['family' => ['shares' => $on] + (array) (((array) ($row->settings ?? []))['family'] ?? [])] + (array) ($row->settings ?? [])])->save();

            foreach (FamilyMember::query()->withoutGlobalScope('business')->where('business_id', $row->getKey())->get() as $member) {
                $new = max(0, min(100, (int) ($parts[(string) $member->getKey()] ?? 0)));
                $member->parts === $new || $member->forceFill(['parts' => $new])->save();
            }

            Audit::record('home.family.shares', $row, summary: __('family.audit.shares_'.($on ? 'on' : 'off'), [], 'bn'), business: $row);
            CurrentBusiness::id() === (string) $row->getKey() && CurrentBusiness::get()->setAttribute('settings', $row->settings);
        });
    }

    /** Was this written today (Dhaka) by this person? */
    public static function ownToday(Voucher $voucher, string $userId): bool
    {
        return (string) $voucher->created_by === $userId && $voucher->created_at?->copy()->timezone('Asia/Dhaka')->toDateString() === self::today();
    }
}
