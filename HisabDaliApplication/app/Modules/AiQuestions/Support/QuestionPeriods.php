<?php

namespace App\Modules\AiQuestions\Support;

use App\Modules\AiDrafts\Support\SpokenDates;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;

/**
 * M36.04 The days a question is about, in Dhaka. The server reads the words
 * itself ("গত মাসে", "শেষ ৭ দিন", "নভেম্বরে", "last week"); the AI's own word
 * for the time counts only when the question names none, or more than one.
 * Every time ends today at the latest. Added by hand (batch 16).
 */
final class QuestionPeriods
{
    /** What the AI may name. */
    public const KEYS = ['today', 'yesterday', 'this_week', 'last_week', 'this_month', 'last_month', 'this_year', 'last_year', 'this_fy', 'last_fy'];

    private const MONTHS = [
        1 => ['জানুয়ারি', 'জানুয়ারী', 'january'], 2 => ['ফেব্রুয়ারি', 'ফেব্রুয়ারী', 'february'], 3 => ['মার্চ', 'march'], 4 => ['এপ্রিল', 'april'],
        5 => ['মে মাস', 'month of may', 'in may'], 6 => ['জুন', 'june'], 7 => ['জুলাই', 'july'], 8 => ['আগস্ট', 'অগাস্ট', 'august'],
        9 => ['সেপ্টেম্বর', 'september'], 10 => ['অক্টোবর', 'october'], 11 => ['নভেম্বর', 'november'], 12 => ['ডিসেম্বর', 'december'],
    ];

    /** @return array{0: string, 1: string} from and to, Y-m-d */
    public static function resolve(string $question, ?string $aiKey, ?CarbonImmutable $today = null): array
    {
        $today = ($today ?? CarbonImmutable::now('Asia/Dhaka'))->startOfDay();
        $read = self::read($question, $today);

        return match (true) {
            count($read) === 1 => $read[0],
            in_array($aiKey, self::KEYS, true) => self::range((string) $aiKey, $today),
            $read !== [] => $read[0],
            default => self::range((string) AiQuestionSettings::get('default_period'), $today),
        };
    }

    /** Every time the words name, each once. @return list<array{0: string, 1: string}> */
    public static function read(string $question, CarbonImmutable $today): array
    {
        $text = ' '.mb_strtolower((string) BanglaInput::digits(BanglaInput::text($question))).' ';
        $out = [];
        $take = function (string $pattern, callable $days) use (&$text, &$out) {
            $text = (string) preg_replace_callback('/(?<![\p{L}\p{M}\p{N}])(?:'.$pattern.')/u', function (array $m) use (&$out, $days) {
                if (($range = $days($m)) !== null) {
                    $out[implode('|', $range)] = $range;
                }

                return ' ';
            }, $text);
        };
        $key = fn (string $k) => fn () => self::range($k, $today);
        $last = '(?:গত|আগের|last|previous)\s+';
        $this_ = '(?:এই|এ|চলতি|this|current)\s+';

        // "So far" is no time of its own.
        $take('আজ(?:কে)?\s+পর্যন্ত|এখন পর্যন্ত|until today|till today|so far', fn () => null);
        $take('(?:গত|শেষ|last|past)\s+(\d{1,3})\s*(?:দিন|days?)', fn ($m) => (int) $m[1] < 1 ? null : [$today->subDays((int) $m[1] - 1)->toDateString(), $today->toDateString()]);
        $take($last.'(?:অর্থ\s?বছর|financial year|fiscal year)', $key('last_fy'));
        $take('(?:'.$this_.')?(?:অর্থ\s?বছর|financial year|fiscal year)', $key('this_fy'));
        foreach (['week' => 'সপ্তাহ', 'month' => 'মাস', 'year' => 'বছর'] as $en => $bn) {
            $take($last.'(?:'.$bn.'|'.$en.')', $key('last_'.$en));
            $take($this_.'(?:'.$bn.'|'.$en.')', $key('this_'.$en));
        }
        $names = [];
        foreach (self::MONTHS as $month => $words) {
            foreach ($words as $word) {
                $names[(string) BanglaInput::text($word)] = $month;
            }
        }
        $any = implode('|', array_map(fn ($w) => preg_quote($w, '/'), array_keys($names)));
        $take('(\d{1,2})\s*('.$any.')\p{M}*(?:\s+(20\d{2}))?', fn ($m) => self::day((int) $m[1], $names[$m[2]], isset($m[3]) ? (int) $m[3] : null, $today));
        $take('('.$any.')\p{M}*(?:\s+(20\d{2}))?', fn ($m) => self::month($names[$m[1]], isset($m[2]) ? (int) $m[2] : null, $today));
        $take('গত\s?কাল|yesterday|কাল(?=\s|কে|কের)', $key('yesterday'));
        $take('আজ|today', $key('today'));

        // A weekday, "১০ তারিখে", "১০/১২": as for an entry by words.
        if (($words = SpokenDates::find($text)) !== null && ($day = SpokenDates::resolve($words, $words, $today))['state'] === 'ok') {
            $out[$day['date'].'|'.$day['date']] = [$day['date'], $day['date']];
        }

        return array_values($out);
    }

    /** @return array{0: string, 1: string} */
    public static function range(string $key, CarbonImmutable $today): array
    {
        $week = $today->subDays(($today->dayOfWeek + 1) % 7);
        $fy = CarbonImmutable::parse(\App\Modules\YearClose\Support\FiscalYear::start($today->toDateString()), 'Asia/Dhaka');

        [$from, $to] = match ($key) {
            'last_week' => [$week->subDays(7), $week->subDay()],
            'last_year' => [$today->subYearNoOverflow()->startOfYear(), $today->subYearNoOverflow()->endOfYear()],
            'last_fy' => [$fy->subYear(), $fy->subDay()],
            default => (fn (ReportPeriod $p) => [$p->from, $p->to])(ReportPeriod::make($key, today: $today->toDateString())),
        };

        return [$from->toDateString(), $to->toDateString()];
    }

    /** "০১-১২-২০২৬ থেকে ২২-১২-২০২৬", or the one day. */
    public static function label(string $from, string $to): string
    {
        $day = fn (string $d) => Display::date(CarbonImmutable::parse($d));

        return $from === $to ? $day($from) : (string) __('ai_questions.from_to', ['from' => $day($from), 'to' => $day($to)]);
    }

    /** @return array{0: string, 1: string}|null a month that has not come this year is last year's */
    private static function month(int $month, ?int $year, CarbonImmutable $today): ?array
    {
        $start = CarbonImmutable::create($year ?? ($month > $today->month ? $today->year - 1 : $today->year), $month, 1, 0, 0, 0, 'Asia/Dhaka');

        return $start > $today ? null : [$start->toDateString(), min($start->endOfMonth()->toDateString(), $today->toDateString())];
    }

    /** @return array{0: string, 1: string}|null */
    private static function day(int $day, int $month, ?int $year, CarbonImmutable $today): ?array
    {
        $year ??= sprintf('%02d-%02d', $month, $day) > $today->format('m-d') ? $today->year - 1 : $today->year;
        $date = checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;

        return $date === null || $date > $today->toDateString() ? null : [$date, $date];
    }
}
