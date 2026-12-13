<?php

namespace App\Modules\AiDrafts\Support;

use App\Support\BanglaInput;
use Carbon\CarbonImmutable;

/**
 * BR-M36.02-08 Date words → a date in Asia/Dhaka, by server code (the R1
 * stand-in for the gateway's DateExpressionResolver). The model's guess is
 * only compared.
 *
 *   (none) → today, state default        আজ, আজকে → today, ok
 *   গতকাল → −1 day, ok                     কাল + past-tense verb → −1, ok; else choose (which day?)
 *   পরশু + past verb → −2, ok             গত শুক্রবার / শুক্রবার + past verb → the last Friday, ok
 *   ১০ তারিখে → the 10th of this month, or of last month when that is after today
 *   ১০ ডিসেম্বর, ১০/১২ → that day of this year (last year when after today)
 *   আগামীকাল → tomorrow: future, state check (cannot be accepted, only changed)
 *   unreadable or more than max_past_days ago → missing
 *
 * The lock date check (on or before → check) is done by the caller, which
 * knows the business.
 */
final class SpokenDates
{
    private const WEEKDAYS = [
        'শনিবার' => 6, 'শনি' => 6, 'রবিবার' => 0, 'রোববার' => 0, 'সোমবার' => 1, 'মঙ্গলবার' => 2,
        'বুধবার' => 3, 'বৃহস্পতিবার' => 4, 'বিষ্যুদবার' => 4, 'শুক্রবার' => 5,
    ];

    private const MONTHS = [
        'জানুয়ারি' => 1, 'জানুয়ারী' => 1, 'ফেব্রুয়ারি' => 2, 'মার্চ' => 3, 'এপ্রিল' => 4, 'মে' => 5, 'জুন' => 6,
        'জুলাই' => 7, 'আগস্ট' => 8, 'সেপ্টেম্বর' => 9, 'অক্টোবর' => 10, 'নভেম্বর' => 11, 'ডিসেম্বর' => 12,
    ];

    /**
     * @return array{date: ?string, state: string, words: ?string, reason: ?string, choices?: list<string>}
     *               state ok | default | choose | missing | check; reason date_future | unparsed | which_day
     */
    public static function resolve(?string $words, string $fullText, CarbonImmutable $today): array
    {
        $text = self::norm($fullText);
        $words = $words !== null && trim($words) !== '' ? self::norm($words) : self::find($text);

        if ($words === null) {
            return ['date' => $today->toDateString(), 'state' => 'default', 'words' => null, 'reason' => null];
        }

        // Past tense in the rest of the sentence (the date words themselves, like "কাল", are left out).
        $rest = str_replace($words, ' ', $text);
        $past = (bool) preg_match('/(লাম|লেন|লো|ল|ছি|ছে|ছিল|ছিলাম)(\s|$|[,।])/u', $rest);
        $out = fn (?CarbonImmutable $d, string $state = 'ok', ?string $reason = null) => [
            'date' => $d?->toDateString(), 'state' => $state, 'words' => $words, 'reason' => $reason,
        ];

        if (str_contains($words, 'আগামীকাল') || str_contains($words, 'আগামী কাল')) {
            return $out($today->addDay(), 'check', 'date_future');
        }
        if (str_contains($words, 'আজ')) {
            return $out($today);
        }
        if (str_contains($words, 'গতকাল') || str_contains($words, 'গত কাল')) {
            return $out($today->subDay());
        }
        if (str_contains($words, 'পরশু')) {
            return $past ? $out($today->subDays(2)) : ['date' => null, 'state' => 'choose', 'words' => $words, 'reason' => 'which_day', 'choices' => [$today->subDays(2)->toDateString()]];
        }
        if (preg_match('/(^|\s)কাল(কে)?(\s|$)/u', $words)) {
            return $past ? $out($today->subDay()) : ['date' => null, 'state' => 'choose', 'words' => $words, 'reason' => 'which_day', 'choices' => [$today->subDay()->toDateString()]];
        }

        foreach (self::table(self::WEEKDAYS) as $name => $dow) {
            if (str_contains($words, $name)) {
                $back = ($today->dayOfWeek - $dow + 7) % 7;
                $back = $back === 0 ? 7 : $back; // "গত শুক্রবার" said on a Friday is a week ago

                return $out($today->subDays($back));
            }
        }

        $digits = (string) BanglaInput::digits($words);

        if (preg_match('/(\d{1,2})\s*\/\s*(\d{1,2})(?:\s*\/\s*(\d{2,4}))?/', $digits, $m)) {
            return self::dayMonth((int) $m[1], (int) $m[2], isset($m[3]) ? (int) $m[3] : null, $today, $words);
        }

        foreach (self::table(self::MONTHS) as $name => $month) {
            if (preg_match('/(\d{1,2})\s*'.preg_quote($name, '/').'/u', $digits, $m)) {
                return self::dayMonth((int) $m[1], $month, null, $today, $words);
            }
        }

        if (preg_match('/(\d{1,2})\s*তারিখ/u', $digits, $m)) {
            $day = (int) $m[1];
            $date = self::safe($today->year, $today->month, $day);
            if ($date && $date->greaterThan($today)) {
                $prev = $today->startOfMonth()->subMonth();
                $date = self::safe($prev->year, $prev->month, $day);
            }

            return $date ? self::limit($date, $today, $words) : $out(null, 'missing', 'unparsed');
        }

        return $out(null, 'missing', 'unparsed');
    }

    /** The first date expression in a text, or null. */
    public static function find(string $text): ?string
    {
        $text = self::norm($text);
        $digits = (string) BanglaInput::digits($text);
        $patterns = [
            '/আগামী\s?কাল/u', '/গত\s?কাল/u', '/আজকে|আজ/u', '/পরশু/u', '/(^|\s)কাল(কে)?(?=\s|$)/u',
            '/(গত\s)?('.implode('|', array_map(fn ($w) => preg_quote($w, '/'), array_keys(self::table(self::WEEKDAYS)))).')/u',
            '/\d{1,2}\s*\/\s*\d{1,2}(\s*\/\s*\d{2,4})?/u',
            '/\d{1,2}\s*('.implode('|', array_map(fn ($w) => preg_quote($w, '/'), array_keys(self::table(self::MONTHS)))).')/u',
            '/\d{1,2}\s*তারিখ\p{L}*/u',
        ];

        foreach ($patterns as $p) {
            if (preg_match($p, $digits, $m)) {
                return trim($m[0]);
            }
        }

        return null;
    }

    private static function dayMonth(int $day, int $month, ?int $year, CarbonImmutable $today, string $words): array
    {
        if ($year !== null && $year < 100) {
            $year += 2000;
        }

        $date = self::safe($year ?? $today->year, $month, $day);

        if ($date && $year === null && $date->greaterThan($today)) {
            $date = self::safe($today->year - 1, $month, $day);
        }

        if (! $date) {
            return ['date' => null, 'state' => 'missing', 'words' => $words, 'reason' => 'unparsed'];
        }

        return self::limit($date, $today, $words);
    }

    private static function limit(CarbonImmutable $date, CarbonImmutable $today, string $words): array
    {
        if ($date->greaterThan($today)) {
            return ['date' => $date->toDateString(), 'state' => 'check', 'words' => $words, 'reason' => 'date_future'];
        }

        if ($date->lessThan($today->subDays((int) AiDraftSettings::get('max_past_days')))) {
            return ['date' => null, 'state' => 'missing', 'words' => $words, 'reason' => 'unparsed'];
        }

        return ['date' => $date->toDateString(), 'state' => 'ok', 'words' => $words, 'reason' => null];
    }

    private static function safe(int $y, int $m, int $d): ?CarbonImmutable
    {
        return checkdate($m, $d, $y) ? CarbonImmutable::create($y, $m, $d, 0, 0, 0, 'Asia/Dhaka') : null;
    }

    private static function norm(string $s): string
    {
        return trim(mb_strtolower((string) BanglaInput::text($s)));
    }

    /** @param array<string, int> $rows @return array<string, int> keys in NFC */
    private static function table(array $rows): array
    {
        $out = [];
        foreach ($rows as $k => $v) {
            $out[(string) BanglaInput::text($k)] = $v;
        }
        // Longest names first, so "বৃহস্পতিবার" wins over shorter look-alikes.
        uksort($out, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));

        return $out;
    }
}
