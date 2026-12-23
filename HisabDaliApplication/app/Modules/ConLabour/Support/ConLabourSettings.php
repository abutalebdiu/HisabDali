<?php

namespace App\Modules\ConLabour\Support;

/** M45.03 Limits and lists of the labour of a contractor: config hisabdali.con_labour over these. No wage and no hour is proposed anywhere. Added by hand (batch 28). */
final class ConLabourSettings
{
    private const DEFAULTS = [
        // Kept in labour_workers.skill with the farm's skills; words in lang con_labour.trades.
        'trades' => ['mason', 'helper', 'rod', 'carpenter', 'painter', 'electrician', 'plumber', 'tiles', 'welder', 'earthwork', 'sardar', 'general'],
        // Who was on the site in these days is ticked beforehand.
        'look_back_days' => 7,
        'gang_lines' => 4, 'max_gang_lines' => 30, 'max_headcount' => 200, 'max_overtime_hours' => 16,
        'per_page' => 30, 'pay_max' => 200,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.con_labour.'.$key, self::DEFAULTS[$key] ?? null);
    }

    /** @return list<string> */
    public static function trades(): array
    {
        return array_values((array) self::get('trades'));
    }

    /** @return array<string, string> */
    public static function tradeOptions(): array
    {
        return collect(self::trades())->mapWithKeys(fn (string $t) => [$t => self::tradeLabel($t)])->all();
    }

    /** Also a skill of the farm's list (M07), when a business has both; the farm's words first on the pages of the farm. */
    public static function tradeLabel(?string $trade, ?string $locale = null, bool $farm = false): string
    {
        foreach ($farm ? ['workers.options.skill.', 'con_labour.trades.'] : ['con_labour.trades.', 'workers.options.skill.'] as $list) {
            if ($trade !== null && trans()->has($list.$trade, $locale)) {
                return (string) __($list.$trade, [], $locale);
            }
        }

        return (string) __('con_labour.trades.general', [], $locale);
    }
}
