<?php

namespace App\Modules\ServiceMembers\Support;

use App\Models\Setting;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceProviders\Models\Provider;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M81.16 The membership of services as the admin sets it at
 * /admin/service_members/settings, kept as the settings row
 * "services.membership" over config('hisabdali.service_members'). It starts
 * off, without a price. It is sold only while the switch is on, there is a
 * price, and at least one thing it gives really exists that day
 * (gives()). What was sold keeps its own terms. Added by hand (batch 48).
 */
final class MemberSettings
{
    public const KEY = 'services.membership';

    /** Starting values of what the admin changes. */
    public const EDITABLE = [
        'open' => 0,
        'price_paisa' => null,
        'months' => 12,
        // Members pay no fee of HisabDali on the bill (it exists while /admin/settings/services has one).
        'no_fee' => 0,
        // Providers may type a discount for members; each says so by themselves or not at all.
        'provider_off' => 0,
    ];

    /** Fixed values: days an order waits for its money, days before the end the reminder goes, the highest percent a provider can type, rows on a page, months that can be typed. */
    public const FIXED = ['order_days' => 7, 'remind_days' => 7, 'percent_max' => 50, 'price_max' => 1000000, 'months_max' => 36, 'per_page' => 25, 'job_time' => '09:10'];

    private static ?array $current = null;

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return array_replace(self::EDITABLE, array_filter(array_intersect_key((array) config('hisabdali.service_members'), self::EDITABLE), fn ($v) => $v !== null));
    }

    /** @return array<string, mixed> */
    public static function all(): array
    {
        if (self::$current !== null) {
            return self::$current;
        }

        $saved = [];
        try {
            $saved = (array) (Setting::query()->find(self::KEY)?->value ?? []);
        } catch (Throwable) {
            // No settings table yet: the starting values.
        }

        return self::$current = array_replace(self::defaults(), array_intersect_key($saved, self::EDITABLE));
    }

    public static function get(string $key): mixed
    {
        return array_key_exists($key, self::EDITABLE) ? self::all()[$key] : (config('hisabdali.service_members.'.$key) ?? self::FIXED[$key]);
    }

    /** Use these values without the database (tests). Null goes back to the database. */
    public static function fake(?array $values = []): void
    {
        self::$current = $values === null ? null : array_replace(self::defaults(), array_intersect_key($values, self::EDITABLE));
    }

    /** What a membership with these settings gives today and really exists. @param array<string, mixed>|null $values @return list<string> no_fee, provider_off */
    public static function gives(?array $values = null): array
    {
        $values ??= self::all();

        return array_values(array_filter([
            $values['no_fee'] && self::feePaisa() > 0 ? 'no_fee' : null,
            $values['provider_off'] && self::providers() > 0 ? 'provider_off' : null,
        ]));
    }

    /** Can one be bought now? */
    public static function selling(): bool
    {
        return self::get('open') && (int) self::get('price_paisa') > 0 && self::gives() !== [];
    }

    /** The fee of the buyer on each bill, as it stands now. */
    public static function feePaisa(): int
    {
        return ServiceSettings::get('buyer_fee_on') ? max(0, (int) ServiceSettings::get('buyer_fee_paisa')) : 0;
    }

    /** Providers a buyer can see that give members a discount. */
    public static function providers(): int
    {
        return Provider::query()->seen()->whereNotNull('service_providers.member_bp')->count();
    }

    /** @param array<string, mixed> $values */
    public static function save(array $values): void
    {
        DB::transaction(function () use ($values) {
            $old = self::all();
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));
            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);
            $changes = [];

            foreach ($new as $key => $value) {
                if ((string) ($old[$key] ?? '') !== (string) $value) {
                    $changes[$key] = [(string) ($old[$key] ?? ''), (string) $value];
                }
            }

            Audit::record('platform.service_member.settings', $setting, summary: __('service_members.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: false);
            self::$current = $new;
        });
    }
}
