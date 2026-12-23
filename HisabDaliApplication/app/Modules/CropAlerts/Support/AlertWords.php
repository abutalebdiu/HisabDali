<?php

namespace App\Modules\CropAlerts\Support;

use App\Modules\CropAlerts\Models\CropAlert;
use App\Modules\Weather\Support\DayForecast;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;

/**
 * M28.02 The words of an alert, made when they are read: one whole sentence
 * for the page and the notice, a short one for an SMS. Days near today are
 * "কাল" and "পরশু", others the weekday and the date. No medicine is ever
 * named here. Added by hand (batch 25).
 */
final class AlertWords
{
    /** Does it in this language and comes back to the one before. */
    public static function in(string $locale, Closure $do): mixed
    {
        $now = app()->getLocale();

        try {
            app()->setLocale($locale);

            return $do();
        } finally {
            app()->setLocale($now);
        }
    }

    public static function line(CropAlert $alert, string $today): string
    {
        $d = (array) $alert->data;
        $for = $alert->for_day->toDateString();

        // Weather made up on a local copy says so.
        return (($d['sample'] ?? false) ? __('crop_alerts.sample').' ' : '').match ($alert->kind) {
            CropAlert::TASK => implode(' ', array_filter([
                __('crop_alerts.line.task', ['when' => self::day($for, $today), 'title' => $d['title'] ?? '', 'where' => self::where($d)]),
                $d['reason_'.app()->getLocale()] ?? null,
                isset($d['better']) ? __('crop_alerts.line.better', ['when' => self::day($d['better'], $today)]) : null,
            ])),
            CropAlert::LATE => __('crop_alerts.line.late', ['title' => $d['title'] ?? '', 'where' => self::where($d), 'date' => self::day($for, $today)]),
            CropAlert::NO_LIST => __('crop_alerts.line.'.$alert->rule, ['where' => self::where($d)]),
            default => implode(' ', [
                __('crop_alerts.warning.'.($d['warning'] ?? 'other'), ['when' => self::range($for, $alert->until_day->toDateString(), $today)] + self::figures($d)),
                __('crop_alerts.danger.'.$alert->rule, ['crops' => self::crops((array) ($d['crops'] ?? []))]),
            ]),
        };
    }

    /** As few letters as can be: every one of them costs. */
    public static function short(CropAlert $alert, string $today): string
    {
        $d = (array) $alert->data;
        $when = self::day($alert->for_day->toDateString(), $today, true);

        return match ($alert->kind) {
            CropAlert::TASK => __('crop_alerts.short.'.($alert->severity > 0 ? 'against' : 'task'), ['when' => $when, 'title' => mb_substr((string) ($d['title'] ?? ''), 0, 30), 'crop' => self::crop($d)])
                .(isset($d['better']) ? ' '.__('crop_alerts.short.better', ['when' => self::day($d['better'], $today, true)]) : ''),
            CropAlert::LATE => __('crop_alerts.short.late', ['title' => mb_substr((string) ($d['title'] ?? ''), 0, 30), 'crop' => self::crop($d)]),
            CropAlert::NO_LIST => __('crop_alerts.short.no_list', ['crop' => self::crop($d)]),
            default => __('crop_alerts.short.'.$alert->rule, ['when' => $when, 'warning' => __('crop_alerts.short.warning.'.($d['warning'] ?? 'other')), 'crop' => self::crop((array) ($d['crops'][0] ?? []))]),
        };
    }

    /**
     * The one notice of a round.
     *
     * @param  Collection<int, CropAlert>  $alerts  the worst first
     * @return array{title: string, body: string}
     */
    public static function notice(Collection $alerts, string $today): array
    {
        $most = (int) AlertSettings::get('notice_lines');
        $lines = $alerts->take($most)->map(fn (CropAlert $a) => self::line($a, $today))->all();
        $more = $alerts->count() - count($lines);
        // The box of a notice holds 500 letters: whole sentences only.
        while (count($lines) > 1 && mb_strlen(implode("\n", $lines)) > 440) {
            array_pop($lines);
            $more++;
        }

        if ($more > 0) {
            $lines[] = trans_choice('crop_alerts.notice.more', $more, ['count' => Display::number($more)]);
        }

        $dangers = $alerts->where('kind', CropAlert::DANGER)->count();

        return ['title' => __('crop_alerts.notice.'.($dangers === 0 ? 'title' : ($dangers === $alerts->count() ? 'title_danger' : 'title_both'))), 'body' => implode("\n", $lines)];
    }

    /** One SMS for everything, inside the parts that are allowed; what does not fit is counted. @param Collection<int, CropAlert> $alerts */
    public static function sms(string $business, Collection $alerts, string $today, Closure $segments): string
    {
        $most = (int) AlertSettings::get('sms_segments');
        $parts = $alerts->map(fn (CropAlert $a) => self::short($a, $today))->values()->all();
        $text = '';

        for ($n = count($parts); $n > 0; $n--) {
            $left = count($parts) - $n;
            $text = __('crop_alerts.sms.text', ['business' => mb_substr($business, 0, 20), 'lines' => implode(' ', array_slice($parts, 0, $n)).($left > 0 ? ' '.trans_choice('crop_alerts.sms.more', $left, ['count' => Display::number($left)]) : '')]);

            if ($segments($text) <= $most) {
                return $text;
            }
        }

        // Only an uncommonly long name can bring it here.
        while ($segments($text) > $most) {
            $text = mb_substr($text, 0, -5);
        }

        return $text;
    }

    /** "কাল", "পরশু", "বৃহস্পতিবার ২৪-১২". */
    public static function day(string $day, string $today, bool $short = false): string
    {
        $away = (int) CarbonImmutable::parse($today)->diffInDays(CarbonImmutable::parse($day), false);
        $date = CarbonImmutable::parse($day);

        return match (true) {
            $away >= 0 && $away <= 2 => __('crop_alerts.days.'.$away),
            $short => Display::digits($date->format('d/m')),
            default => __('crop_alerts.week.'.strtolower($date->format('D'))).' '.Display::digits($date->format('d-m')),
        };
    }

    /** "আলু, উত্তরের জমি". @param array<string, mixed> $d */
    public static function where(array $d): string
    {
        return implode(', ', array_filter([self::crop($d), $d['plot'] ?? null])) ?: __('crop_alerts.some_crop');
    }

    private static function crop(array $d): string
    {
        return (string) (($d['crop_'.app()->getLocale()] ?? null) ?: ($d['crop_bn'] ?? null) ?: __('crop_alerts.some_crop'));
    }

    /** "আলু (উত্তরের জমি), ধান (বিলের জমি) ও আরও ২টি". */
    private static function crops(array $crops): string
    {
        $names = array_map(fn ($d) => self::crop((array) $d).(filled($d['plot'] ?? null) ? ' ('.$d['plot'].')' : ''), array_slice($crops, 0, 3));
        $more = count($crops) - count($names);

        return implode(', ', $names).($more > 0 ? ' '.trans_choice('crop_alerts.more_crops', $more, ['count' => Display::number($more)]) : '');
    }

    private static function range(string $from, string $until, string $today): string
    {
        return $from === $until ? self::day($from, $today) : __('crop_alerts.range', ['from' => self::day($from, $today), 'until' => self::day($until, $today)]);
    }

    /** @return array<string, string> */
    private static function figures(array $d): array
    {
        return ['rain' => DayForecast::show($d['rain'] ?? null), 'chance' => DayForecast::show($d['chance'] ?? null), 'wind' => DayForecast::show($d['wind'] ?? null), 'min' => DayForecast::show($d['min'] ?? null), 'max' => DayForecast::show($d['max'] ?? null)];
    }
}
