<?php

namespace App\Modules\MyVoice\Support;

use App\Modules\AiDrafts\Support\SpokenNumbers;
use Carbon\CarbonImmutable;

/**
 * M56.05 Finds in a cut sentence what says a day, a time, a repeating, a sum
 * or "remind me", by fixed rules. Each find is a span of words with its
 * meaning. A day is given twice: as it would come ("day", for a reminder) and
 * as words for SpokenDates ("said"), which looks back, for a cost. Pure.
 * Added by hand (batch 34).
 */
final class Phrases
{
    private const WEEKDAYS = ['শনি' => 'sat', 'রবি' => 'sun', 'রোব' => 'sun', 'সোম' => 'mon', 'মঙ্গল' => 'tue', 'বুধ' => 'wed', 'বৃহস্পতি' => 'thu', 'বিষ্যুদ' => 'thu', 'বৃহঃ' => 'thu', 'শুক্র' => 'fri'];

    private const FULL = ['sat' => 'শনিবার', 'sun' => 'রবিবার', 'mon' => 'সোমবার', 'tue' => 'মঙ্গলবার', 'wed' => 'বুধবার', 'thu' => 'বৃহস্পতিবার', 'fri' => 'শুক্রবার'];

    private const DOW = ['sun' => 0, 'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6];

    private const MONTHS = ['জানুয়ারি' => 1, 'জানুয়ারী' => 1, 'ফেব্রুয়ারি' => 2, 'ফেব্রুয়ারী' => 2, 'মার্চ' => 3, 'এপ্রিল' => 4, 'মে' => 5, 'জুন' => 6, 'জুলাই' => 7, 'আগস্ট' => 8, 'আগষ্ট' => 8, 'সেপ্টেম্বর' => 9, 'অক্টোবর' => 10, 'নভেম্বর' => 11, 'ডিসেম্বর' => 12];

    private const SAID_MONTHS = [1 => 'জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];

    private const BANGLA_MONTHS = ['বৈশাখ', 'জ্যৈষ্ঠ', 'আষাঢ়', 'শ্রাবণ', 'ভাদ্র', 'আশ্বিন', 'কার্তিক', 'অগ্রহায়ণ', 'পৌষ', 'মাঘ', 'ফাল্গুন', 'চৈত্র'];

    private const PARTS = ['ভোর' => 'dawn', 'সকাল' => 'morning', 'দুপুর' => 'noon', 'বিকাল' => 'afternoon', 'সন্ধ্যা' => 'evening', 'সন্ধ্যে' => 'evening', 'সন্ধা' => 'evening', 'রাত' => 'night', 'রাত্রে' => 'night', 'am' => 'am', 'pm' => 'pm'];

    private const UNITS = ['মিনিট' => 'minute', 'ঘণ্টা' => 'hour', 'দিন' => 'day', 'সপ্তাহ' => 'week', 'মাস' => 'month', 'বছর' => 'year'];

    private const FREQS = ['day' => 'daily', 'week' => 'weekly', 'month' => 'monthly', 'year' => 'yearly'];

    /** Words after a number that say how many of something, so the number is no sum. */
    private const COUNTS = ['টা', 'টি', 'টো', 'টে', 'জন', 'কেজি', 'কিলো', 'গ্রাম', 'লিটার', 'পিস', 'হালি', 'ডজন', 'প্যাকেট', 'বস্তা', 'মিনিট', 'ঘণ্টা', 'দিন', 'সপ্তাহ', 'মাস', 'বছর', 'তারিখ', 'নম্বর', 'নাম্বার', 'তলা', 'বার', 'গজ', 'ফুট', 'মণ', 'বেলা', 'kg', 'gb', 'জিবি', 'এমবি', 'টায়', 'টার', 'বাজে', 'লা', 'রা', 'ঠা', 'ই', 'শে'];

    private const NEXT = ['আগামী', 'সামনের', 'পরের', 'পরবর্তী'];

    private const EVERY = ['প্রতি', 'প্রত্যেক', 'প্রতিটা', 'প্রতিটি'];

    /** @param list<array{w: string, k: string, t: string, glue: bool}> $t */
    private function __construct(private readonly array $t, private readonly CarbonImmutable $now) {}

    /**
     * @param  list<array{w: string, k: string, t: string, glue: bool}>  $tokens
     * @return list<array<string, mixed>> spans in order: type, from, to (last word), and by type day/said/ahead, clock/part/bare, rule/day, sum/sure, remind, why
     */
    public static function find(array $tokens, CarbonImmutable $now): array
    {
        $me = new self($tokens, $now);
        $out = [];

        for ($i = 0, $n = count($tokens); $i < $n;) {
            $span = $me->remind($i) ?? $me->rule($i) ?? $me->later($i) ?? $me->day($i) ?? $me->money($i) ?? $me->time($i) ?? $me->bare($i);

            if ($span === null) {
                $i++;

                continue;
            }

            $out[] = $span + ['from' => $i];
            $i = $span['to'] + 1;
        }

        return $out;
    }

    // ------------------------------------------------------------------ "remind me"

    private function remind(int $i): ?array
    {
        $j = $i;

        // "এক ঘণ্টা আগে মনে করিয়ে দিও", "আগের দিন মনে করিয়ে দিও": how long before.
        $before = null;
        [$v, $next] = $this->number($i);

        if ($v === 1000 && $this->unit($next) === 'hour' && in_array($this->k($next + 1), ['আগে', 'আগেই'], true)) {
            [$before, $j] = ['hour', $next + 2];
        } elseif ($this->k($i) === 'আগের' && in_array($this->k($i + 1), ['দিন', 'রাতে', 'সন্ধ্যায়'], true)) {
            $j = $i + 2;
            in_array($this->k($j), $this->keys(['সন্ধ্যায়', 'রাতে', 'সন্ধ্যা']), true) && $j++;
            $before = 'evening';
        }

        $start = $j;

        while (in_array($this->k($j), $this->keys(['আমাকে', 'আমারে', 'একটু', 'প্লিজ', 'দয়া', 'please', 'সময়মতো']), true)) {
            $j++;
        }

        if ($this->k($j) === 'মনে' && preg_match('/^(কর|রাখ|রেখ)/u', $this->k($j + 1)) === 1) {
            $j += 2;
        } elseif (preg_match('/^(রিমাইন্ড|remind|এলার্ম|অ্যালার্ম)/u', $this->k($j)) === 1) {
            $j++;
            in_array($this->k($j), ['me', 'সেট', 'to'], true) && $j++;
            $this->k($j) === 'to' && $j++;
        } elseif ($this->k($j) === 'ভুলে' && in_array($this->k($j + 1), ['যেন', 'যেও', 'যাই'], true)) {
            $j += 2;
        } else {
            // "এক ঘণ্টা আগে" without "remind me" says nothing about a reminder.
            return null;
        }

        while (in_array($this->k($j), $this->keys(['দিও', 'দিয়ো', 'দিয়েন', 'দিন', 'দেন', 'দাও', 'দিবে', 'দেবে', 'দিবেন', 'দেবেন', 'দিবা', 'দিস', 'করো', 'করে', 'করবে', 'রেখো', 'হবে', 'যেন', 'যে', 'না', 'যাই', 'যেও']), true)) {
            $j++;
        }

        return ['type' => 'remind', 'to' => $j - 1, 'remind' => $before, 'at' => $start];
    }

    // ------------------------------------------------------------------ repeating

    private function rule(int $i): ?array
    {
        $k = $this->k($i);

        if (in_array($k, ['প্রতিদিন', 'রোজ', 'রোজই', 'প্রতিদিনই', 'daily', 'নিত্যদিন'], true)) {
            return $this->repeat('daily', $i + ($this->k($i + 1) === 'রোজ' ? 1 : 0));
        }

        // "শুক্রবার শুক্রবার"
        if (($d = $this->weekday($i)) !== null && $this->weekday($i + 1) === $d) {
            return $this->repeat('weekly', $i + 1, 1, [$d]);
        }

        // "৩ মাস পর পর", "দুই দিন পরপর", "একদিন পর পর"
        [$v, $next] = $this->number($i);

        if ($v === null && preg_match('/^এক(দিন|মাস|সপ্তাহ|বছর)$/u', $k, $m) === 1) {
            [$v, $next, $glued] = [1000, $i, self::UNITS[$m[1]]];
        }

        if ($v !== null && $v % 1000 === 0 && ($unit = $glued ?? $this->unit($next)) !== null && isset(self::FREQS[$unit])) {
            $j = $next + 1;
            $twice = $this->k($j) === 'পর' && $this->k($j + 1) === 'পর';

            if ($twice || in_array($this->k($j), ['পরপর', 'অন্তর', 'পর-পর'], true)) {
                // "একদিন পর পর" leaves one day out.
                $n = intdiv($v, 1000);

                return $this->repeat(self::FREQS[$unit], $j + ($twice ? 1 : 0), $unit === 'day' && $n === 1 ? 2 : max(1, $n));
            }
        }

        // "মাসে একবার", "বছরে একবার"
        if (in_array($k, ['মাসে', 'বছরে', 'সপ্তাহে', 'দিনে'], true) && in_array($this->k($i + 1), ['একবার', 'একদিন'], true)) {
            return $this->repeat(self::FREQS[['মাসে' => 'month', 'বছরে' => 'year', 'সপ্তাহে' => 'week', 'দিনে' => 'day'][$k]], $i + 1);
        }

        if (! in_array($k, self::EVERY, true)) {
            return null;
        }

        // "প্রতি শুক্র ও মঙ্গলবার"
        $days = [];
        $j = $i + 1;

        while (($d = $this->weekday($j, true)) !== null) {
            $days[] = $d;
            $to = $j;
            $j++;
            (in_array($this->k($j), ['ও', 'আর', 'এবং'], true) || $this->w($j) === ',') && $this->weekday($j + 1, true) !== null && $j++;
        }

        if ($days !== []) {
            return $this->repeat('weekly', $to, 1, array_values(array_unique($days)));
        }

        [$v, $next] = $this->number($i + 1);
        $n = $v !== null && $v % 1000 === 0 && $v > 0 ? intdiv($v, 1000) : 1;
        $j = $v === null ? $i + 1 : $next;
        $unit = $this->unit($j);

        if ($unit === null || ! isset(self::FREQS[$unit])) {
            return null;
        }

        // "প্রতি মাসের ৫ তারিখে", "প্রতি মাসে ৫ তারিখ", "প্রতি মাসের শেষে"
        if ($unit === 'month') {
            [$dom, $to] = $this->dom($j + 1);

            if ($dom !== null) {
                return ['type' => 'rule', 'to' => $to, 'rule' => ['freq' => 'monthly', 'interval' => $n], 'day' => $this->nextDom($dom)?->toDateString()];
            }
            if (preg_match('/^শেষ/u', $this->k($j + 1)) === 1) {
                $to = $j + 1 + (in_array($this->k($j + 2), ['দিন', 'দিনে'], true) ? 1 : 0);

                return ['type' => 'rule', 'to' => $to, 'rule' => ['freq' => 'monthly', 'interval' => $n], 'day' => $this->now->endOfMonth()->toDateString()];
            }
        }

        return $this->repeat(self::FREQS[$unit], $j, $n);
    }

    /** @param list<string>|null $days */
    private function repeat(string $freq, int $to, int $every = 1, ?array $days = null): array
    {
        $day = null;

        if ($days !== null) {
            $day = min(array_map(fn (string $d) => $this->weekdayOn($d, 0)->toDateString(), $days));
        }

        return ['type' => 'rule', 'to' => $to, 'rule' => ['freq' => $freq, 'interval' => $every] + ($days === null ? [] : ['by_weekday' => $days]), 'day' => $day];
    }

    // ------------------------------------------------------------------ "in two hours", "in three days"

    private function later(int $i): ?array
    {
        if (in_array($this->k($i), ['একটু', 'কিছুক্ষণ', 'কিছুক্ষন'], true) && in_array($this->k($i + 1), ['পর', 'পরে', 'বাদে'], true)) {
            return $this->moment($this->now->addMinutes(30), $i + 1);
        }

        [$v, $next] = $this->number($i);

        if ($v === null && preg_match('/^(এক)?(ঘণ্টা|দিন|সপ্তাহ|মাস|বছর)(খানেক)?$/u', $this->k($i), $m) === 1 && ($m[1] !== '' || isset($m[3]))) {
            [$v, $unit, $next] = [1000, self::UNITS[$m[2]], $i];
        } elseif ($v === null) {
            return null;
        }

        $unit ??= $this->unit($next);
        $after = $this->k($next + 1);
        $in = $after === 'মধ্যে' || $after === 'ভিতরে';

        if ($unit === null || ! ($in || (in_array($after, ['পর', 'পরে', 'বাদে', 'বাদ', 'পরেই'], true) && $this->k($next + 2) !== 'পর')) || $v < 0) {
            return null;
        }

        $to = $next + 1;

        if ($unit === 'minute' || $unit === 'hour') {
            $minutes = (int) round($v * ($unit === 'hour' ? 60 : 1) / 1000);

            return $minutes >= 1 && $minutes <= 60 * 48 ? $this->moment($this->now->addMinutes($minutes), $to) : null;
        }

        $n = intdiv($v, 1000);
        $on = match ($unit) {
            'day' => $this->now->addDays(min($n, 3700)), 'week' => $this->now->addWeeks(min($n, 520)), 'month' => $this->now->addMonthsNoOverflow(min($n, 120)), default => $this->now->addYearsNoOverflow(min($n, 10)),
        };

        return $n >= 1 ? ['type' => 'day', 'to' => $to, 'day' => $on->toDateString(), 'said' => null, 'ahead' => true] : null;
    }

    private function moment(CarbonImmutable $at, int $to): array
    {
        return ['type' => 'moment', 'to' => $to, 'day' => $at->toDateString(), 'clock' => $at->format('H:i'), 'said' => null, 'ahead' => true];
    }

    // ------------------------------------------------------------------ days

    private function day(int $i): ?array
    {
        $k = $this->k($i);
        $today = $this->now->startOfDay();
        $on = fn (?CarbonImmutable $d, int $to, ?string $said, ?bool $ahead = null) => ['type' => 'day', 'to' => $to, 'day' => $d?->toDateString(), 'said' => $said, 'ahead' => $ahead];

        if (preg_match('/^(আজ(কে|কের|ই|কেই)?|aj|aaj|ajke)$/u', $k) === 1) {
            return $on($today, $i, 'আজ');
        }
        if (in_array($k, ['গতকাল', 'গতকালকে', 'গতকালের'], true) || ($k === 'গত' && in_array($this->k($i + 1), ['কাল', 'কালকে'], true))) {
            return $on(null, $i + ($k === 'গত' ? 1 : 0), 'গতকাল', false);
        }
        if (preg_match('/^(আগামীকাল(কে|কের|ই)?|agamikal)$/u', $k) === 1 || ($k === 'আগামী' && preg_match('/^কাল(কে|কের)?$/u', $this->k($i + 1)) === 1)) {
            return $on($today->addDay(), $i + ($k === 'আগামী' ? 1 : 0), 'আগামীকাল', true);
        }
        if (preg_match('/^(কাল(কে|কের|ই|কেই)?|kal|kalke)$/u', $k) === 1) {
            return $on($today->addDay(), $i, 'কাল');
        }
        if (preg_match('/^(পরশু(দিন|র|ই)?|porshu)$/u', $k) === 1) {
            return $on($today->addDays(2), $i + ($this->k($i + 1) === 'দিন' ? 1 : 0), 'পরশু');
        }
        if (preg_match('/^তরশু(দিন)?$/u', $k) === 1) {
            return $on($today->addDays(3), $i, null, true);
        }

        // "আগামী শুক্রবার", "এই শুক্রবার", "শুক্রবার", "গত শুক্রবার"
        $lead = in_array($k, self::NEXT, true) ? 'next' : (in_array($k, ['এই', 'এ'], true) ? 'this' : ($k === 'গত' ? 'last' : null));
        $d = $this->weekday($i + ($lead === null ? 0 : 1));

        if ($d !== null) {
            $to = $i + ($lead === null ? 0 : 1);

            return $lead === 'last' ? $on(null, $to, self::FULL[$d], false) : $on($this->weekdayOn($d, $lead === 'this' ? 0 : 1), $to, self::FULL[$d], $lead === 'next' ? true : null);
        }

        if ($lead === 'next' && in_array($this->k($i + 1), ['সপ্তাহে', 'সপ্তাহ', 'সপ্তাহের'], true)) {
            $d = $this->weekday($i + 2);
            // Weeks begin on Saturday here.
            $sat = $today->subDays(($today->dayOfWeek + 1) % 7)->addWeek();

            return $d === null ? $on($today->addWeek(), $i + 1, null, true) : $on($sat->addDays((self::DOW[$d] + 1) % 7), $i + 2, null, true);
        }

        // "মাসের ৫ তারিখ", "আগামী মাসের ৫ তারিখে", "মাসের শেষে", "আগামী মাসে"
        $m = $i + ($lead === 'next' || $lead === 'this' ? 1 : 0);

        if (in_array($this->k($m), ['মাসের', 'মাস', 'মাসে'], true) && ($lead !== 'last')) {
            [$dom, $to] = $this->dom($m + 1);
            $base = $lead === 'next' ? $today->startOfMonth()->addMonth() : $today->startOfMonth();

            if ($dom !== null) {
                return $on($lead === null ? $this->nextDom($dom) : $this->inMonth($base, $dom), $to, $lead === 'next' ? null : $dom.' তারিখে', $lead === 'next' ? true : null);
            }
            if (preg_match('/^শেষ(ে|ের)?$/u', $this->k($m + 1)) === 1) {
                return $on($base->endOfMonth()->startOfDay(), $m + 1 + (in_array($this->k($m + 2), ['দিন', 'দিনে', 'দিকে'], true) ? 1 : 0), null, true);
            }
            if ($lead === 'next' && $this->k($m) === 'মাসে') {
                return $on($today->addMonthNoOverflow(), $m, null, true);
            }
        }

        // "১০/১২", "১০/১২/২০২৬"
        if ($this->t[$i]['t'] === 'slash') {
            [$dd, $mm, $yy] = array_map(intval(...), array_pad(explode('/', $this->w($i)), 3, '0'));

            return $on($this->dated($dd, $mm, $yy === 0 ? null : ($yy < 100 ? 2000 + $yy : $yy)), $i, $this->w($i)) + ['bad' => ! checkdate($mm ?: 13, $dd ?: 1, 2028)];
        }

        // "জানুয়ারির ৫ তারিখ"
        if (($month = $this->month($i)) !== null && ($month !== 5 || $this->k($i) !== 'মে' || $this->dom($i + 1)[0] !== null)) {
            [$dom, $to] = $this->dom($i + 1);

            if ($dom !== null) {
                return $on($this->dated($dom, $month, null), $to, $dom.' '.self::SAID_MONTHS[$month]);
            }
        }

        // "১০ জানুয়ারি", "১০ই জানুয়ারি ২০২৭", "১০ তারিখে"
        [$dom, $to, $marked] = $this->dom($i, false);

        if ($dom === null) {
            return null;
        }

        if (($month = $this->month($to + 1)) !== null) {
            $year = preg_match('/^20\d\d$/', $this->w($to + 2)) === 1 ? (int) $this->w($to + 2) : null;

            return $on($this->dated($dom, $month, $year), $to + ($year === null ? 1 : 2), $dom.' '.self::SAID_MONTHS[$month].($year === null ? '' : ' '.$year)) + ['bad' => ! checkdate($month, max(1, $dom), 2028)];
        }

        foreach (self::BANGLA_MONTHS as $name) {
            if (Words::says($this->k($to + 1), $name)) {
                return ['type' => 'odd', 'to' => $to + 1, 'why' => 'bangla_month'];
            }
        }

        return $marked ? $on($this->nextDom($dom), $to, $dom.' তারিখে', $dom > $today->day && $dom <= 31 ? true : null) + ['bad' => $dom < 1 || $dom > 31] : null;
    }

    // ------------------------------------------------------------------ times

    private function time(int $i): ?array
    {
        $j = $i;
        $part = $this->part($j);

        if ($part !== null) {
            $j++;
            in_array($this->k($j), ['বেলা', 'বেলায়', 'ঠিক'], true) && $j++;
        } elseif ($this->k($i) === 'ঠিক') {
            $j++;
        }

        [$minutes, $to, $sure] = $this->clock($j);

        if ($minutes === null) {
            return $part === null || $part === 'am' || $part === 'pm' ? null : ['type' => 'time', 'to' => $j - 1, 'part' => $part, 'clock' => null];
        }

        if ($part === null && ($after = $this->part($to + 1)) !== null) {
            [$part, $to] = [$after, $to + 1];
        }

        if ($part === null && ! $sure) {
            return null;
        }

        return ['type' => 'time', 'to' => $to, 'part' => $part, 'clock' => $minutes, 'bad' => $minutes >= 24 * 60];
    }

    /** "৫টায়", "সাড়ে পাঁচটা", "5:30", "৫টা ৩০ মিনিটে". @return array{0: ?int, 1: int, 2: bool} minutes after midnight or noon as said, last word, is it a time without "সকাল" beside it */
    private function clock(int $i): array
    {
        $none = [null, $i, false];

        if (($this->t[$i]['t'] ?? null) === 'clock') {
            [$h, $m] = array_map(intval(...), explode(':', $this->w($i)));
            $to = $i;
            in_array($this->k($i + 1), ['টা', 'টায়', 'টার', 'মিনিটে', 'মিনিট', 'বাজে'], true) && $to++;

            return $m > 59 ? $none : [$h * 60 + $m, $this->nearby($to), true];
        }

        [$v, $next] = $this->number($i);

        if ($v === null || $v < 0 || $v > 60_000) {
            return $none;
        }

        $k = $this->k($next);
        $minutes = (int) round($v * 60 / 1000);

        if (! in_array($k, $this->keys(['টা', 'টায়', 'টার', 'টো', 'টোয়', 'টে', 'টেয়', 'বাজে']), true)) {
            // "সকাল ১০" is a time only beside a part of the day; a sum or a count is not.
            $odd = $this->k($next) === 'টাকা' || in_array($k, $this->keys(self::COUNTS), true) || preg_match('/^টাকা/u', $k) === 1 || Words::isNumber($this->w($next));

            return $odd || $v > 12_000 || $this->part($i - 1) === null ? $none : [$minutes, $next - 1, false];
        }

        $to = $next;
        [$more, $after] = $this->number($to + 1);

        if ($more !== null && $more % 1000 === 0 && $more < 60_000 && in_array($this->k($after), ['মিনিট', 'মিনিটে'], true)) {
            return [$minutes + intdiv($more, 1000), $after, true];
        }

        $near = $this->nearby($to);
        $end = ! isset($this->t[$near + 1]) || $this->t[$near + 1]['t'] === 'sep';
        // "১০টা ডিম" is no time, "মিটিং ১০টা" is one.
        $sure = $near > $to || in_array($k, $this->keys(['টায়', 'টোয়', 'টেয়', 'বাজে']), true) || ($end && $k !== 'টার' && $v <= 12_000 && $i > 0);

        return [$minutes, $near, $sure];
    }

    /** "৫টার দিকে", "৫টার মধ্যে", "১০টার সময়". */
    private function nearby(int $to): int
    {
        return in_array($this->k($to + 1), $this->keys(['দিকে', 'মধ্যে', 'সময়', 'সময়ে', 'আগে', 'বাজে', 'নাগাদ', 'আগেই']), true) ? $to + 1 : $to;
    }

    // ------------------------------------------------------------------ sums

    private function money(int $i): ?array
    {
        $j = $i;
        $sign = in_array($this->k($j), ['৳', 'tk', 'taka', 'bdt'], true) || preg_match('/^টাকা$/u', $this->k($j)) === 1;
        $sign && $j++;
        $sign && $this->w($j) === '.' && $j++;
        [$v, $next] = $this->number($j);

        if ($v === null) {
            return null;
        }

        $to = $next - 1;
        $after = $this->isTaka($next);
        $after && $to = $next + ($this->w($next + 1) === '/-' ? 1 : 0);

        return $sign || $after ? ['type' => 'money', 'to' => $to, 'sum' => intdiv($v, 10), 'sure' => true] : null;
    }

    /** A number with nothing beside it that says what it counts: a sum, if the sentence is about a cost. */
    private function bare(int $i): ?array
    {
        [$v, $next] = $this->number($i);

        if ($v === null) {
            return null;
        }

        $counts = in_array($this->k($next), $this->keys(self::COUNTS), true);
        // A small number in words ("এক", "দুই") is more often no sum.
        $small = $this->t[$i]['t'] === 'word' && $v < 20_000;

        return $counts || $small || $v <= 0 ? ['type' => 'number', 'to' => $next - 1] : ['type' => 'money', 'to' => $next - 1, 'sum' => intdiv($v, 10), 'sure' => false];
    }

    // ------------------------------------------------------------------ pieces

    /** The number that begins at a word, in thousandths, and the word after it. @return array{0: ?int, 1: int} */
    private function number(int $i): array
    {
        $j = $i;
        $said = [];

        while (isset($this->t[$j])) {
            $w = $this->w($j);

            if (in_array($this->t[$j]['t'], ['num', 'word'], true) && (Words::isNumber($w) || (Words::isPart($this->k($j)) && isset($this->t[$j + 1]) && Words::isNumber($this->w($j + 1))))) {
                if ($this->t[$j]['t'] === 'num' && $said !== [] && preg_match('/^\d/', (string) end($said)) === 1) {
                    break;
                }

                $said[] = $w;
                $j++;

                continue;
            }

            break;
        }

        $value = $said === [] ? null : SpokenNumbers::read(implode(' ', $said));

        return $value === null ? [null, $i] : [SpokenNumbers::thousandths($value), $j];
    }

    /** "৫ তারিখে", "১০ই", "পহেলা", and without a mark a plain number up to 31. @return array{0: ?int, 1: int, 2: bool} day, last word, was it marked as a day */
    private function dom(int $i, bool $needsMark = true): array
    {
        if ($this->k($i) === 'পহেলা' || $this->k($i) === 'পয়লা') {
            return [1, $i + (Words::says($this->k($i + 1), 'তারিখ') ? 1 : 0), true];
        }

        [$v, $next] = $this->number($i);

        if ($v === null || $v % 1000 !== 0 || $v > 99_000) {
            return [null, $i, false];
        }

        $to = $next - 1;
        $marked = false;

        if (in_array($this->k($next), ['লা', 'রা', 'ঠা', 'ই', 'শে', 'th', 'st', 'nd', 'rd'], true)) {
            [$to, $marked] = [$next, false];
        }
        if (preg_match('/^তারিখ/u', $this->k($to + 1)) === 1) {
            [$to, $marked] = [$to + 1, true];
        }

        return $needsMark && ! $marked ? [null, $i, false] : [intdiv($v, 1000), $to, $marked];
    }

    private function weekday(int $i, bool $short = false): ?string
    {
        $k = $this->k($i);

        foreach (self::WEEKDAYS as $name => $d) {
            if (preg_match('/^'.$name.($short ? '(বার)?' : 'বার').'(ে|ের|ও|ই|েই)?$/u', $k) === 1) {
                return $d;
            }
        }

        return null;
    }

    /** The next day of that name: from today (0) or from tomorrow (1) on. */
    private function weekdayOn(string $d, int $from): CarbonImmutable
    {
        $start = $this->now->startOfDay()->addDays($from);

        return $start->addDays((self::DOW[$d] - $start->dayOfWeek + 7) % 7);
    }

    private function month(int $i): ?int
    {
        foreach (self::MONTHS as $name => $n) {
            if ($this->k($i) !== '' && Words::says($this->k($i), $name)) {
                return $n;
            }
        }

        return null;
    }

    private function unit(int $i): ?string
    {
        foreach (self::UNITS as $name => $unit) {
            if (preg_match('/^'.$name.'(ে|ের|র|য়)?$/u', $this->k($i)) === 1) {
                return $unit;
            }
        }

        return null;
    }

    private function part(int $i): ?string
    {
        foreach (self::PARTS as $name => $part) {
            if (preg_match('/^'.Words::key($name).Words::same('(ে|য়|বেলা|বেলায়)?').'$/u', $this->k($i)) === 1) {
                return $part;
            }
        }

        return null;
    }

    private function isTaka(int $i): bool
    {
        return preg_match('/^(টাকা|taka$|tk$|টেকা)/u', $this->k($i)) === 1 || $this->w($i) === '/-' || $this->w($i) === '৳';
    }

    private function nextDom(int $dom): ?CarbonImmutable
    {
        $month = $this->now->startOfMonth();

        for ($n = 0; $n < 12 && $dom >= 1 && $dom <= 31; $n++) {
            $day = $dom <= $month->addMonths($n)->daysInMonth ? $month->addMonths($n)->setDay($dom) : null;

            if ($day !== null && $day->toDateString() >= $this->now->toDateString()) {
                return $day;
            }
        }

        return null;
    }

    private function inMonth(CarbonImmutable $month, int $dom): ?CarbonImmutable
    {
        return $dom >= 1 && $dom <= $month->daysInMonth ? $month->setDay($dom) : null;
    }

    private function dated(int $day, int $month, ?int $year): ?CarbonImmutable
    {
        foreach ($year !== null ? [$year] : [$this->now->year, $this->now->year + 1] as $y) {
            if ($month >= 1 && $month <= 12 && $day >= 1 && checkdate($month, $day, $y)) {
                $on = CarbonImmutable::create($y, $month, $day, 0, 0, 0, 'Asia/Dhaka');

                if ($year !== null || $on->toDateString() >= $this->now->toDateString()) {
                    return $on;
                }
            }
        }

        return null;
    }

    private function k(int $i): string
    {
        return $this->t[$i]['k'] ?? '';
    }

    private function w(int $i): string
    {
        return $this->t[$i]['w'] ?? '';
    }

    /** @param list<string> $words @return list<string> */
    private function keys(array $words): array
    {
        return array_map(Words::key(...), $words);
    }
}
