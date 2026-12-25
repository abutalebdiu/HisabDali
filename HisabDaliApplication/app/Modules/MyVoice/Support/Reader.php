<?php

namespace App\Modules\MyVoice\Support;

use App\Modules\AiDrafts\Support\SpokenDates;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * M56.05 What a sentence means, by fixed rules on our own server, without AI:
 * things to remember, costs and incomes, several in one sentence. Sums by
 * SpokenNumbers, days of a cost by SpokenDates (both of M36.02), days of a
 * reminder by Phrases, which looks ahead. It only proposes: the page shows
 * every field, and what was not understood is named in "notes". Reads
 * nothing from the database and keeps nothing. Added by hand (batch 34).
 */
final class Reader
{
    public const TASK = 'task';

    public const EXPENSE = 'expense';

    public const INCOME = 'income';

    public const KINDS = [self::TASK, self::EXPENSE, self::INCOME];

    private const JOINS = ['আর', 'ও', 'এবং', 'তারপর', 'and'];

    /**
     * @return array{items: list<array{kind: string, sure: bool, title: string, day: ?string, time: ?string, remind: ?string, rule: ?array<string, mixed>, paisa: ?int, heading: ?string, notes: list<array{0: string, 1: string}>}>, empty: bool}
     *                                                                                                                                                                                                                                             kind: the best guess; sure false = please choose. day: Y-m-d. heading: code of an account. notes: [code, words] for my_voice.notes
     */
    public static function read(string $text, CarbonImmutable $now): array
    {
        $now = $now->setTimezone('Asia/Dhaka');
        $bangla = preg_match('/[০-৯]/u', $text) === 1 || preg_match('/\d/', $text) !== 1;
        $tokens = Words::cut($text);

        if (array_filter($tokens, fn (array $t) => $t['t'] !== 'sep') === []) {
            return ['items' => [], 'empty' => true];
        }

        $spans = Phrases::find($tokens, $now);
        $items = [];
        $said = null;

        $clauses = self::clauses($tokens, $spans);
        $read = fn (array $c, ?array $before) => self::item($tokens, array_values(array_filter($spans, fn (array $s) => $s['from'] >= $c[0] && $s['to'] <= $c[1])), $c[0], $c[1], $now, $before, $bangla);

        foreach ($clauses as $clause) {
            $item = $read($clause, $said);
            $said = $item['_said'] ?? $said;
            $items[] = $item;
        }

        // A day said only at the end counts for the costs before it too ("বাজারে ৫০০ আর রিকশায় ৬০ গতকাল").
        $days = array_filter(array_column($items, '_said'));
        $ends = array_key_last(array_filter($tokens, fn (array $t) => $t['t'] !== 'sep'));

        if (count($items) > 1 && count($days) === 1 && isset($items[count($items) - 1]['_said']) && reset($days)['to'] === $ends && ! in_array(self::TASK, array_column($items, 'kind'), true)) {
            $items = array_map(fn (array $c) => $read($c, reset($days)), $clauses);
        }

        $items = array_map(fn (array $i) => array_diff_key($i, ['_said' => 1]), $items);

        return ['items' => array_slice($items, 0, (int) config('hisabdali.my_voice.items_max', 5)), 'empty' => false];
    }

    // ------------------------------------------------------------------ parts of the sentence

    /** @return list<array{0: int, 1: int}> first and last word of each thing that was said */
    private static function clauses(array $tokens, array $spans): array
    {
        $inside = [];

        foreach ($spans as $s) {
            for ($i = $s['from']; $i <= $s['to']; $i++) {
                $inside[$i] = $s;
            }
        }

        $raw = [];
        $start = 0;

        foreach ($tokens as $i => $t) {
            $hard = $t['t'] === 'sep' && $t['w'] !== ',';

            if (! isset($inside[$i]) && ($t['t'] === 'sep' || in_array($t['k'], self::JOINS, true))) {
                $i > $start && $raw[] = [$start, $i - 1, $hard];
                $start = $i + 1;
            }
        }

        $start < count($tokens) && $raw[] = [$start, count($tokens) - 1, true];
        $out = [];
        $open = null;

        foreach ($raw as $n => [$from, $to, $hard]) {
            $open ??= $from;
            $facts = self::facts($tokens, $spans, $open, $to);
            $next = $raw[$n + 1] ?? null;
            $ahead = $next === null ? null : self::facts($tokens, $spans, $next[0], $next[1]);
            $whole = $facts['money'] || $facts['must'] || ($facts['when'] && $facts['words'] && ($ahead['when'] ?? false)) || ($hard && $facts['words']);

            if ($next !== null && ! $whole) {
                continue;
            }

            // The last words without a meaning of their own belong to what came before.
            if ($next === null && $out !== [] && ! $facts['money'] && ! $facts['must'] && ! $facts['when'] && ! $raw[$n - 1][2]) {
                $out[array_key_last($out)][1] = $to;
            } elseif ($next === null && $out !== [] && ! $facts['words'] && ! $facts['money']) {
                $out[array_key_last($out)][1] = $to;
            } else {
                $out[] = [$open, $to];
            }

            $open = null;
        }

        return array_merge(...array_map(fn (array $c) => self::bySum($tokens, $spans, $c), $out ?: [[0, count($tokens) - 1]]));
    }

    /** "বাজার ৫০০ টাকা রিকশা ৬০ টাকা" without a comma: each sum ends its own cost, or begins it when the sentence begins with one. @return list<array{0: int, 1: int}> */
    private static function bySum(array $tokens, array $spans, array $clause): array
    {
        [$from, $to] = $clause;
        $sums = array_values(array_filter($spans, fn (array $s) => $s['type'] === 'money' && $s['from'] >= $from && $s['to'] <= $to));
        $sure = array_values(array_filter($sums, fn (array $s) => $s['sure']));
        $sums = $sure !== [] ? $sure : $sums;

        if (count($sums) < 2 || self::facts($tokens, $spans, $from, $to)['must'] || self::must($tokens, $from, $to)) {
            return [$clause];
        }

        $first = $sums[0]['from'] === $from;
        $out = [];

        foreach ($sums as $n => $s) {
            $a = $first ? $s['from'] : ($n === 0 ? $from : $sums[$n - 1]['to'] + 1);
            $b = $first ? (isset($sums[$n + 1]) ? $sums[$n + 1]['from'] - 1 : $to) : (isset($sums[$n + 1]) ? $s['to'] : $to);
            $out[] = [$a, $b];
        }

        return $out;
    }

    /** @return array{money: bool, must: bool, when: bool, words: bool} */
    private static function facts(array $tokens, array $spans, int $from, int $to): array
    {
        $in = array_filter($spans, fn (array $s) => $s['from'] >= $from && $s['to'] <= $to);
        $types = array_column($in, 'type');
        $taken = [];

        foreach ($in as $s) {
            $s['type'] === 'number' || $taken += array_fill_keys(range($s['from'], $s['to']), true);
        }

        $keys = array_column(array_slice($tokens, $from, $to - $from + 1), 'k');
        $sure = array_filter($in, fn (array $s) => $s['type'] === 'money' && $s['sure']) !== [];

        return [
            'money' => $sure || (in_array('money', $types, true) && (Headings::expense($keys) !== null || Headings::income($keys) !== null || self::verb($keys, 'spent') || self::verb($keys, 'got'))),
            'must' => self::must($tokens, $from, $to),
            'when' => array_intersect($types, ['day', 'time', 'moment', 'rule']) !== [],
            'words' => array_filter(range($from, $to), fn (int $i) => ! isset($taken[$i]) && $tokens[$i]['t'] !== 'sep' && ! in_array($tokens[$i]['k'], self::JOINS, true)) !== [],
        ];
    }

    /** "করতে হবে", "লাগবে", "দেব", "যাবো": something still to be done. */
    private static function must(array $tokens, int $from, int $to): bool
    {
        for ($i = $from; $i <= $to; $i++) {
            $k = $tokens[$i]['k'];

            if (in_array($k, ['লাগবে', 'হবে', 'হইবে', 'হবেই'], true) || preg_match('/^(দেব|দিব|দেবো|দিবো|দিমু|করব|করবো|করমু|যাব|যাবো|যামু|কিনব|কিনবো|আনব|আনবো|পাব|পাবো|নেব|নিব|নেবো|নিবো|খাব|খাবো|পাঠাব|পাঠাবো|পাঠাতে|কিনতে|আনতে)$/u', $k) === 1) {
                return true;
            }
        }

        return false;
    }

    // ------------------------------------------------------------------ one thing

    /** @param list<array<string, mixed>> $spans @param array<string, mixed>|null $before the day that was said earlier in the sentence */
    private static function item(array $tokens, array $spans, int $from, int $to, CarbonImmutable $now, ?array $before, bool $bangla): array
    {
        $of = fn (string ...$types) => array_values(array_filter($spans, fn (array $s) => in_array($s['type'], $types, true)));
        $keys = array_column(array_slice($tokens, $from, $to - $from + 1), 'k');
        $words = fn (array $s) => self::join($tokens, range($s['from'], $s['to']), $bangla);
        $notes = [];
        $sums = $of('money');
        $sums = array_values(array_filter($sums, fn (array $s) => $s['sure'])) ?: $sums;
        $spent = self::verb($keys, 'spent');
        $got = self::verb($keys, 'got');
        $cost = Headings::expense($keys);
        $gain = Headings::income($keys);
        $past = $spent || $got || self::verb($keys, 'past');
        $day = $of('day', 'moment')[0] ?? null;
        $money = $sums !== [] && ($sums[0]['sure'] || $cost !== null || $gain !== null || $spent || $got);
        $loan = $sums !== [] && self::verb($keys, 'loan');
        $ahead = ($day['ahead'] ?? null) === true || $of('rule') !== [];
        $task = $of('remind') !== [] || self::must($tokens, $from, $to) || ($ahead && ! $past);

        if ($task || (! $money && ! ($past && $cost !== null && ($day['ahead'] ?? null) !== true) && ! $loan)) {
            return self::task($tokens, $spans, $from, $to, $now, $before, $bangla);
        }

        // ---- a cost or an income
        $kind = $got || (! $spent && $gain !== null && $cost === null && $gain[1]) ? self::INCOME : self::EXPENSE;
        $heading = $kind === self::INCOME ? $gain : $cost;
        $sure = $sums !== [] && ($spent || $got || $cost !== null || ($gain !== null && $gain[1])) && ! ($spent && $got);
        $loan && [$sure, $notes[]] = [false, ['loan', '']];

        if (array_intersect($keys, array_map(Words::key(...), ['না', 'নাই', 'নি', 'নেই', 'দিইনি', 'দেইনি', 'কিনিনি', 'লাগেনি', 'পাইনি', 'করিনি', 'হয়নি'])) !== []) {
            [$sure, $notes[]] = [false, ['negative', '']];
        }

        $sums === [] && $notes[] = ['no_sum', ''];
        count($sums) > 1 && $notes[] = ['two_sums', $words($sums[1])];
        $heading === null && ! $loan && $notes[] = ['heading', ''];
        [$on, $why] = self::looking($tokens, $day ?? $before, $from, $to, $now, $bangla);
        $why === null || $notes[] = $why;
        $odd = $of('odd')[0] ?? null;
        $odd === null || $notes[] = [$odd['why'], $words($odd)];
        $skip = [...array_slice($sums, 0, 1), ...$of('day', 'moment', 'time', 'remind', 'rule')];

        return [
            'kind' => $kind, 'sure' => $sure, 'title' => self::left($tokens, $skip, $from, $to, $bangla, true), 'day' => $on, 'time' => null, 'remind' => null, 'rule' => null,
            'paisa' => $sums[0]['sum'] ?? null, 'heading' => $heading[0] ?? null, 'notes' => $notes, '_said' => $day,
        ];
    }

    private static function task(array $tokens, array $spans, int $from, int $to, CarbonImmutable $now, ?array $before, bool $bangla): array
    {
        $of = fn (string ...$types) => array_values(array_filter($spans, fn (array $s) => in_array($s['type'], $types, true)));
        $words = fn (array $s) => self::join($tokens, range($s['from'], $s['to']), $bangla);
        $notes = [];
        $use = $of('remind');
        $days = $of('day', 'moment');
        $times = $of('time');
        $rule = $of('rule')[0] ?? null;
        $day = $days[0] ?? null;
        $on = $day['day'] ?? null;
        $time = $day['clock'] ?? null;

        if ($day !== null) {
            if (($day['bad'] ?? false) || $on === null) {
                $notes[] = [($day['ahead'] ?? null) === false ? 'past' : 'day', $words($day)];
                $on = null;
            } else {
                $use[] = $day;
            }
            isset($days[1]) && $notes[] = ['two_days', $words($days[1])];
        } elseif ($before !== null && ! ($before['bad'] ?? false) && $rule === null) {
            $on = $before['day'];
        }

        if ($rule !== null) {
            $use[] = $rule;
            $on = $day === null ? ($rule['day'] ?? $now->toDateString()) : $on;
        }

        if ($times !== [] && $time === null) {
            [$time, $shift, $why] = self::clock($times[0], $on ?? $now->toDateString(), $now, $rule !== null);

            if ($time === null) {
                $notes[] = ['time', $words($times[0])];
            } else {
                $use[] = $times[0];
                // After midnight a night belongs to the next date.
                $on = $shift > 0 ? CarbonImmutable::parse($on ?? $now->toDateString())->addDays($shift)->toDateString() : $on;
                $why === null || $notes[] = [$why, ''];
            }
            isset($times[1]) && $notes[] = ['two_times', $words($times[1])];
        }

        if ($time !== null && $on === null && $rule === null) {
            $on = $time > $now->format('H:i') ? $now->toDateString() : $now->addDay()->toDateString();
        }

        $odd = $of('odd')[0] ?? null;
        $odd === null || $notes[] = [$odd['why'], $words($odd)];
        $title = self::left($tokens, $use, $from, $to, $bangla, false);
        $title === '' && $notes[] = ['no_title', ''];
        $remind = $of('remind')[0]['remind'] ?? null;

        return [
            'kind' => self::TASK, 'sure' => $title !== '', 'title' => $title, 'day' => $on, 'time' => $time, 'remind' => $on === null ? null : ($remind ?? 'at'), 'rule' => $rule['rule'] ?? null,
            'paisa' => null, 'heading' => null, 'notes' => $notes, '_said' => $day,
        ];
    }

    /** The day of a cost, which is gone or today; by the rules of M36.02. @return array{0: string, 1: ?array{0: string, 1: string}} */
    private static function looking(array $tokens, ?array $span, int $from, int $to, CarbonImmutable $now, bool $bangla): array
    {
        $today = $now->startOfDay();

        if ($span === null) {
            return [$today->toDateString(), null];
        }

        $words = self::join($tokens, range($span['from'], $span['to']), $bangla);

        if ($span['said'] === null) {
            return [$today->toDateString(), ['future', $words]];
        }

        $read = SpokenDates::resolve($span['said'], $span['said'].' '.self::join($tokens, range($from, $to), false), $today);

        return match (true) {
            $read['state'] === 'choose' => [$read['choices'][0], ['which_day', $words]],
            $read['date'] === null => [$today->toDateString(), ['day', $words]],
            $read['date'] > $today->toDateString() => [$today->toDateString(), ['future', $words]],
            default => [$read['date'], null],
        };
    }

    /**
     * What o'clock. Without "সকাল" or "বিকাল" the likelier half of the day is taken and said.
     *
     * @return array{0: ?string, 1: int, 2: ?string} H:i, days to add, note
     */
    private static function clock(array $span, string $day, CarbonImmutable $now, bool $regular): array
    {
        if ($span['bad'] ?? false) {
            return [null, 0, null];
        }

        $part = $span['part'];
        $m = $span['clock'];

        if ($m === null) {
            return [(string) config('hisabdali.my_voice.parts.'.$part), 0, 'about'];
        }
        if ($m >= 13 * 60 || ($m < 60 && $part === null)) {
            return [self::hi($m), 0, null];
        }

        $m %= 12 * 60;
        $late = $m + 12 * 60;

        return match ($part) {
            'am', 'dawn' => [self::hi($m), 0, null],
            // "সকাল ১২টা" is noon.
            'morning' => [self::hi($m < 60 ? $late : $m), 0, null],
            'noon' => [self::hi($m >= 10 * 60 ? $m : $late), 0, null],
            'pm', 'afternoon', 'evening' => [self::hi($late), 0, null],
            // "রাত ১২টা" and "রাত ২টা" come after midnight.
            'night' => $m < 5 * 60 ? [self::hi($m), $regular ? 0 : 1, $regular ? null : 'midnight'] : [self::hi($late), 0, null],
            default => (function () use ($m, $late, $day, $now) {
                $guess = $m < 60 || $m < 7 * 60 ? $late : $m;
                // Said today and gone already: then the other half of the day, if that is still to come.
                if ($day === $now->toDateString() && self::hi($guess) <= $now->format('H:i') && self::hi($late) > $now->format('H:i')) {
                    $guess = $late;
                }

                return [self::hi($guess), 0, 'guess'];
            })(),
        };
    }

    private static function hi(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60) % 24, $minutes % 60);
    }

    /** @param list<string> $keys */
    private static function verb(array $keys, string $list): bool
    {
        static $said = [];
        $said[$list] ??= array_map(Words::key(...), (array) config('hisabdali.my_voice.verbs.'.$list, []));

        foreach ($keys as $k) {
            if (in_array($k, $said[$list], true) || ($list === 'past' && preg_match('/.(লাম|লেন|ছি|ছিলাম|ছে|ছেন)$/u', $k) === 1)) {
                return true;
            }
        }

        return false;
    }

    /** What is left of the sentence when the days, times and the sum are taken out. @param list<array<string, mixed>> $used */
    private static function left(array $tokens, array $used, int $from, int $to, bool $bangla, bool $cost): string
    {
        $gone = [];

        foreach ($used as $s) {
            $gone += array_fill_keys(range($s['from'], $s['to']), true);
        }

        $drop = $cost ? array_map(Words::key(...), [...(array) config('hisabdali.my_voice.verbs.spent'), ...(array) config('hisabdali.my_voice.verbs.got'), 'আমি', 'আজকে', 'মোট', 'হলো', 'হয়েছে', 'করে']) : [];
        $keep = array_values(array_filter(range($from, $to), fn (int $i) => ! isset($gone[$i]) && ! in_array($tokens[$i]['k'], $drop, true)));
        $edge = fn (int $i) => $tokens[$i]['t'] === 'sep' || in_array($tokens[$i]['k'], [...self::JOINS, 'যে', 'যেন', '/-'], true);

        while ($keep !== [] && $edge($keep[0])) {
            array_shift($keep);
        }
        while ($keep !== [] && $edge(end($keep))) {
            array_pop($keep);
        }

        return mb_substr(self::join($tokens, $keep, $bangla), 0, (int) config('hisabdali.my_tasks.title_max', 120));
    }

    /** @param list<int> $which */
    private static function join(array $tokens, array $which, bool $bangla): string
    {
        $out = '';

        foreach ($which as $n => $i) {
            $stuck = $n > 0 && ($tokens[$i]['t'] === 'sep' || ($which[$n - 1] === $i - 1 && $tokens[$i]['glue']));
            $out .= ($n === 0 || $stuck ? '' : ' ').$tokens[$i]['w'];
        }

        $out = (string) BanglaInput::text(Str::squish($out));

        return $bangla ? strtr($out, array_combine(range('0', '9'), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'])) : $out;
    }
}
