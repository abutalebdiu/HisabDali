<?php

namespace App\Modules\Agents\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M19.05 to M19.07 Everything the admin sets for delivery agents at
 * /admin/delivery_agents/settings, kept as the settings row "agents.settings"
 * over the starting values of config('hisabdali.agents'). The whole service
 * starts switched off. After how many days money in an agent's hand is late
 * is set with the other carriers (CodRemitSettings, late_agent). Added by
 * hand (batch 17).
 */
final class AgentSettings
{
    public const KEY = 'agents.settings';

    /** Starting values of what the admin changes. */
    public const EDITABLE = [
        'enabled' => 0,
        // Hours an agent has to answer, and to fetch the goods after taking the job.
        'offer_hours' => 3,
        'fetch_hours' => 24,
        // Where an approval starts: most cash of sellers in hand (taka), jobs at a time.
        'cash_limit' => 5000,
        'jobs_limit' => 5,
        // Fee in whole taka by zone, and for each started kg above free_kg.
        'fee_union' => 30,
        'fee_upazila' => 40,
        'fee_district' => 60,
        'free_kg' => 5,
        'per_kg' => 5,
        // Percent of the fee the agent gets when the goods come back unsold.
        'back_percent' => 0,
        // Days after which the other side is reminded to confirm money.
        'confirm_days' => 2,
        'min_age' => 18,
        'max_zones' => 5,
    ];

    /** Least and most of each. */
    public const RANGES = [
        'enabled' => [0, 1], 'offer_hours' => [1, 72], 'fetch_hours' => [1, 168], 'cash_limit' => [100, 1000000], 'jobs_limit' => [1, 100], 'fee_union' => [0, 10000], 'fee_upazila' => [0, 10000],
        'fee_district' => [0, 10000], 'free_kg' => [0, 1000], 'per_kg' => [0, 1000], 'back_percent' => [0, 100], 'confirm_days' => [1, 30], 'min_age' => [18, 60], 'max_zones' => [1, 20],
    ];

    /** The rules an agent agrees to; empty = the starting text (lang agents.rules_start). */
    public const TEXTS = ['rules_bn', 'rules_en'];

    /** Config only. */
    private const FIXED = [
        'number_prefix' => 'DA',
        'number_pad' => 5,
        'money_prefix' => 'AM',
        'money_pad' => 6,
        'per_page' => 25,
        // The heaviest parcel of each kind of transport, kg.
        'transports' => ['foot' => 5, 'bicycle' => 15, 'motorcycle' => 30, 'van' => 200, 'pickup' => 1000],
        'nid_lengths' => [10, 13, 17],
        'photo_kb' => 6144,
        'photo_side' => 1600,
        'photo_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        // Letters of a reason (least, most).
        'reason' => [3, 200],
        'rules_max' => 8000,
        'unions_max' => 30,
        'code_length' => 4,
        'code_tries' => 5,
        'send_per_minute' => 20,
        // Jobs in one settlement.
        'max_lines' => 200,
        'batch' => 500,
    ];

    /** @var array<string, mixed>|null */
    private static ?array $current = null;

    /** @return array<string, int> */
    public static function defaults(): array
    {
        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.agents'), self::EDITABLE));
    }

    /** @return array<string, mixed> the numbers, the two texts and rules_version */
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

        return self::$current = self::merge($saved);
    }

    public static function get(string $key): mixed
    {
        return array_key_exists($key, self::EDITABLE) ? self::all()[$key] : config('hisabdali.agents.'.$key, self::FIXED[$key] ?? null);
    }

    /** Is the whole service on? Off: no page to apply, no agents for sellers; work already begun is finished. */
    public static function on(): bool
    {
        return (bool) self::all()['enabled'];
    }

    public static function rules(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $text = trim((string) (self::all()['rules_'.($locale === 'en' ? 'en' : 'bn')] ?? ''));

        return $text !== '' ? $text : (string) __('agents.rules_start', [], $locale);
    }

    /** Which text somebody agreed to. */
    public static function rulesVersion(): string
    {
        return (string) (self::all()['rules_version'] ?? '1');
    }

    /** Use these values without the database (tests). Null goes back to the database. */
    public static function fake(?array $values = []): void
    {
        self::$current = $values === null ? null : self::merge($values);
    }

    /** @param array<string, mixed> $values */
    public static function save(array $values): void
    {
        DB::transaction(function () use ($values) {
            $old = self::all();
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE + array_flip(self::TEXTS)));
            $changes = [];

            foreach ($new as $key => $value) {
                if ((string) ($old[$key] ?? '') !== (string) $value) {
                    $changes[$key] = [$old[$key] ?? null, $value];
                }
            }

            if (array_intersect(self::TEXTS, array_keys($changes)) !== []) {
                $new['rules_version'] = Carbon::now('Asia/Dhaka')->format('Y-m-d H:i');
            }

            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);
            self::$current = $new;
            Audit::record('platform.agents.settings.updated', $setting,
                summary: __('agents.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: false);
        });
    }

    /** @return array<string, mixed> */
    private static function merge(array $saved): array
    {
        return array_replace(self::defaults(), array_intersect_key($saved, self::EDITABLE + array_flip([...self::TEXTS, 'rules_version'])));
    }
}
