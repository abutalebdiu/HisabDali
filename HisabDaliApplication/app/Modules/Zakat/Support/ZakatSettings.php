<?php

namespace App\Modules\Zakat\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M13.19 What the admin sets for zakat at /admin/zakat/settings, kept as the
 * settings row "zakat.settings": which scholar looked at the method and when
 * (while that is empty every sheet says that nobody has), some words of the
 * admin, and with which choices a new sheet starts. The figures of the
 * method (nisab, percent) are in config('hisabdali.zakat') with their
 * source. Added by hand (batch 26).
 */
final class ZakatSettings
{
    public const KEY = 'zakat.settings';

    /** Every choice of a sheet and what can be chosen; the first is where a sheet starts. */
    public const CHOICES = [
        'nisab' => ['silver', 'gold'],
        'rate' => ['lunar', 'solar'],
        'stock' => ['sell', 'cost'],
        'dues' => ['good', 'all', 'none'],
        'debts' => ['now', 'all', 'none'],
    ];

    /** The scholar's name and day and the admin's words, empty at the start. */
    private const PAPER = ['scholar' => null, 'checked_on' => null, 'words' => null];

    /**
     * The method, config only. Source: Prothom Alo, 15 March 2024, Shaykh
     * Muhammad Usman Gani; muslimbangla.com article 1136, looked up on 23
     * December 2026. [To be confirmed by a scholar, Plan G10.]
     */
    private const FIXED = [
        // Hundredths of a bhori: 7.5 bhori of gold, 52.5 bhori of silver.
        'nisab' => ['gold' => 750, 'silver' => 5250],
        // Hundredths of a percent: 2.5% after a lunar year, 2.58% by a solar one.
        'rates' => ['lunar' => 250, 'solar' => 258],
        // Days of a lunar year, for the next reminder.
        'year_days' => 354,
        // How far back a sheet can be dated.
        'back_days' => 730,
        'gold_rows' => 3,
        'own_lines' => 40,
        'blank_lines' => 2,
        'job_time' => '09:15',
        'per_page' => 15,
    ];

    /** @var array<string, mixed>|null */
    private static ?array $current = null;

    public static function get(string $key): mixed
    {
        return config('hisabdali.zakat.'.$key) ?? data_get(self::FIXED, $key);
    }

    /** @return array{scholar: ?string, checked_on: ?string, words: ?string, nisab: string, rate: string, stock: string, dues: string, debts: string} */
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

        return self::$current = array_replace(self::PAPER, array_intersect_key($saved, self::PAPER), self::choices($saved));
    }

    /** What a new sheet starts with when nobody has chosen before. @return array<string, string> */
    public static function start(): array
    {
        return array_intersect_key(self::all(), self::CHOICES);
    }

    /** Only choices that exist; what is missing or strange becomes the first one. @param array<string, mixed> $values @return array<string, string> */
    public static function choices(array $values, ?array $else = null): array
    {
        $out = [];

        foreach (self::CHOICES as $key => $allowed) {
            $out[$key] = in_array($values[$key] ?? null, $allowed, true) ? $values[$key] : ($else[$key] ?? $allowed[0]);
        }

        return $out;
    }

    /** Which scholar confirmed the method and when, or null while nobody has. @return array{name: string, day: string}|null */
    public static function checked(): ?array
    {
        $all = self::all();

        return filled($all['scholar']) && filled($all['checked_on']) ? ['name' => (string) $all['scholar'], 'day' => (string) $all['checked_on']] : null;
    }

    /** Read the database again (tests, another request). */
    public static function flush(): void
    {
        self::$current = null;
    }

    /** @param array<string, ?string> $values */
    public static function save(array $values): void
    {
        DB::transaction(function () use ($values) {
            self::flush();
            $old = self::all();
            $new = array_replace($old, array_intersect_key($values, $old));
            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);
            Audit::record('platform.zakat.settings.updated', $setting, summary: __('zakat.audit.settings', [], 'bn'), changes: Audit::compare($old, $new), business: false);
        });

        self::flush();
    }

    public static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }
}
