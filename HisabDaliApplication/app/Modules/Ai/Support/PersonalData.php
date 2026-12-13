<?php

namespace App\Modules\Ai\Support;

use App\Support\BanglaInput;

/**
 * Masks personal data before any text leaves the server for an AI provider
 * (THE AI CONTRACT; M36.01 BR-M36.01-02 and BR-M36.01-03, FR-M36.01-06).
 * Added by hand.
 *
 *     $m = PersonalData::mask('করিম মিয়াকে ফোন দিও ০১৭১১০০০০১২', ['করিম মিয়া']);
 *     // $m['text'] = '[PERSON_1]কে ফোন দিও [MOBILE_1]'
 *     // $m['map']  = ['[PERSON_1]' => 'করিম মিয়া', '[MOBILE_1]' => '০১৭১১০০০০১২']
 *     PersonalData::unmask($answer, $m['map']);
 *
 * Kinds, in this order:
 *  1. email address                    → [EMAIL_n]   (run first, so the digits of an
 *                                         address are not cut up by the number rules)
 *  2. mobile number (BR-TXT-04)        → [MOBILE_n]
 *  3. NID / birth ID: exactly 10, 13 or 17 digits that are not a mobile → [ID_n]
 *  4. bank or wallet account: 9 to 20 digits within 3 words after a keyword → [ACCOUNT_n]
 *  5. any other run of 11 or more digits → [NUMBER_n]
 *  6. a person the business knows (names given by the caller) → [PERSON_n]
 *
 * Digits may be Bangla or English, with spaces or hyphens between them. A run
 * written with a thousands comma or a decimal point (an amount: ১২,৫০,০০০ or
 * ১২০০.৫০) is never masked. The same original words get the same placeholder
 * in one call. The map stays in the memory of the call only: it is never sent
 * to a provider, logged or stored (FR-M36.01-06).
 *
 * Name matching (BR-M36.01-03): spans of 3, 2 and 1 words, longest first;
 * one ending (কে, কেও, রে, এর, ের, র, রা, েরা, দের) is taken off the last word
 * and stays after the placeholder ("করিমকে" → "[PERSON_1]কে"); an honorific
 * (মিয়া, ভাই, সাহেব …) after a matched name joins the span; a single word equal
 * to the first word of a name (3 letters or more, not a stop word) matches with
 * score 0.80. The trigram (pg_trgm) near-match of the SRS is not done here
 * (stand-in: exact and first-word matches only; see the batch report).
 */
final class PersonalData
{
    public const KINDS = ['email', 'mobile', 'id', 'account', 'number', 'person'];

    /** Endings taken off the last word of a name span, longest first. */
    private const SUFFIXES = ['েরা', 'দের', 'কেও', 'কে', 'রে', 'এর', 'ের', 'রা', 'র'];

    private const DIGIT_RUN = '/\+?[0-9০-৯](?:[0-9০-৯]|[ \-](?=[0-9০-৯]))*/u';

    private const EMAIL = '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(?:\.[A-Za-z0-9\-]+)*\.[A-Za-z]{2,}/u';

    /**
     * @param  list<string|array{name: string, id?: string, kind?: string}>  $names  people the business knows
     * @param  array{counts?: array<string, int>, map?: array<string, string>}  $opts  carry on numbering from an earlier mask
     * @return array{text: string, map: array<string, string>, counts: array<string, int>, candidates: array<string, list<array{name: string, id: ?string, kind: ?string, score: float}>>}
     */
    public static function mask(string $text, array $names = [], array $opts = []): array
    {
        $state = [
            'map' => (array) ($opts['map'] ?? []),
            'counts' => array_fill_keys(self::KINDS, 0),
            'used' => [],
            'candidates' => [],
        ];
        foreach ((array) ($opts['counts'] ?? []) as $kind => $n) {
            $state['counts'][$kind] = max((int) $n, (int) ($state['counts'][$kind] ?? 0));
        }
        // Re-use the placeholder of an original already in the map.
        foreach ($state['map'] as $token => $original) {
            $state['used'][self::kindOf($token).'|'.self::key(self::kindOf($token), $original)] = $token;
        }
        $start = $state['counts'];

        $text = (string) preg_replace_callback(self::EMAIL, function ($m) use (&$state) {
            return self::token('email', $m[0], $state);
        }, $text);
        $text = self::maskDigits($text, $state);
        $text = self::maskNames($text, self::nameList($names), $state);

        $counts = [];
        foreach ($state['counts'] as $kind => $n) {
            if ($n - ($start[$kind] ?? 0) > 0) {
                $counts[$kind] = $n - ($start[$kind] ?? 0);
            }
        }

        return ['text' => $text, 'map' => $state['map'], 'counts' => $counts, 'candidates' => $state['candidates']];
    }

    /** Put the original words back in place of the placeholders. */
    public static function unmask(string $text, array $map): string
    {
        return $map === [] ? $text : strtr($text, $map);
    }

    /** unmask() on every string of a decoded JSON answer, keys untouched. */
    public static function unmaskArray(array $data, array $map): array
    {
        array_walk_recursive($data, function (&$value) use ($map) {
            if (is_string($value)) {
                $value = self::unmask($value, $map);
            }
        });

        return $data;
    }

    /** Total number of masked items in a counts array. */
    public static function total(array $counts): int
    {
        return (int) array_sum(array_map('intval', $counts));
    }

    // ---------------------------------------------------------------- digits

    private static function maskDigits(string $text, array &$state): string
    {
        if (! preg_match_all(self::DIGIT_RUN, $text, $matches, PREG_OFFSET_CAPTURE)) {
            return $text;
        }

        $out = '';
        $pos = 0;

        foreach ($matches[0] as [$run, $offset]) {
            $digits = preg_replace('/[^0-9]/', '', BanglaInput::digits($run)) ?? '';
            $before = substr($text, 0, $offset);
            $after = substr($text, $offset + strlen($run));
            $kind = self::digitKind($run, $digits, $before, $after);

            $out .= substr($text, $pos, $offset - $pos);
            $out .= $kind === null ? $run : self::token($kind, $run, $state);
            $pos = $offset + strlen($run);
        }

        return $out.substr($text, $pos);
    }

    private static function digitKind(string $run, string $digits, string $before, string $after): ?string
    {
        $len = strlen($digits);

        // An amount written with a thousands comma or a decimal point is never masked.
        if (preg_match('/[0-9০-৯][,.]$/u', $before) || preg_match('/^[,.][0-9০-৯]/u', $after)) {
            return null;
        }

        if (preg_match('/^(?:88)?01[3-9]\d{8}$/', $digits)) {
            return 'mobile';
        }

        if (in_array($len, [10, 13, 17], true)) {
            return 'id';
        }

        if ($len >= 9 && $len <= 20 && self::afterAccountWord($before)) {
            return 'account';
        }

        return $len >= 11 ? 'number' : null;
    }

    private static function afterAccountWord(string $before): bool
    {
        $words = preg_split('/\s+/u', trim($before)) ?: [];
        $tail = mb_strtolower(implode(' ', array_slice($words, -4)));
        $last3 = mb_strtolower(implode(' ', array_slice($words, -3)));

        foreach (AiSettings::list('mask.account_words') as $word) {
            $word = mb_strtolower((string) $word);
            $haystack = str_contains($word, ' ') ? $tail : $last3;

            if ($word !== '' && str_contains($haystack, $word)) {
                return true;
            }
        }

        return false;
    }

    // ---------------------------------------------------------------- names

    /** @return list<array{name: string, norm: string, first: string, id: ?string, kind: ?string}> */
    private static function nameList(array $names): array
    {
        $out = [];
        $seen = [];

        foreach ($names as $entry) {
            $name = is_array($entry) ? (string) ($entry['name'] ?? '') : (string) $entry;
            $norm = self::norm($name);

            if ($norm === '' || isset($seen[$norm.'|'.(is_array($entry) ? ($entry['id'] ?? '') : '')])) {
                continue;
            }
            $seen[$norm.'|'.(is_array($entry) ? ($entry['id'] ?? '') : '')] = true;

            $words = explode(' ', $norm);
            $out[] = [
                'name' => BanglaInput::text($name),
                'norm' => $norm,
                'first' => $words[0],
                'id' => is_array($entry) && isset($entry['id']) ? (string) $entry['id'] : null,
                'kind' => is_array($entry) && isset($entry['kind']) ? (string) $entry['kind'] : null,
            ];
        }

        return $out;
    }

    private static function maskNames(string $text, array $names, array &$state): string
    {
        if ($names === [] || ! preg_match_all('/[^\s,।?!;:"\'()\[\]]+/u', $text, $m, PREG_OFFSET_CAPTURE)) {
            return $text;
        }

        $words = $m[0];
        $honorifics = array_map([self::class, 'norm'], AiSettings::list('mask.name_honorifics'));
        $stopwords = array_map([self::class, 'norm'], AiSettings::list('mask.name_stopwords'));
        $replacements = [];
        $count = count($words);

        for ($i = 0; $i < $count; $i++) {
            if (str_contains($words[$i][0], 'PERSON_') || preg_match('/^[A-Z]+_\d+$/', $words[$i][0])) {
                continue;
            }

            for ($len = min(3, $count - $i); $len >= 1; $len--) {
                $j = $i + $len - 1;

                if (! self::onlySpacesBetween($text, $words, $i, $j)) {
                    continue;
                }

                $spanStart = $words[$i][1];
                $spanEnd = $words[$j][1] + strlen($words[$j][0]);
                $span = substr($text, $spanStart, $spanEnd - $spanStart);
                [$match, $suffix] = self::matchSpan($span, $names, $stopwords, $len === 1);

                if ($match === null) {
                    continue;
                }

                // An honorific right after the name joins the span ("করিম মিয়াকে").
                if ($suffix === '' && $j + 1 < $count && self::onlySpacesBetween($text, $words, $j, $j + 1)) {
                    [$base, $end] = self::stripSuffix($words[$j + 1][0]);
                    if (in_array(self::norm($base), $honorifics, true)) {
                        $j++;
                        $spanEnd = $words[$j][1] + strlen($words[$j][0]);
                        $suffix = $end;
                    }
                }

                $original = substr($text, $spanStart, $spanEnd - $spanStart - strlen($suffix));
                $token = self::token('person', $original, $state);
                $state['candidates'][$token] = self::candidates($match, $state['candidates'][$token] ?? []);
                $replacements[] = [$spanStart, $spanEnd - strlen($suffix), $token];
                $i = $j;
                break;
            }
        }

        foreach (array_reverse($replacements) as [$from, $to, $token]) {
            $text = substr($text, 0, $from).$token.substr($text, $to);
        }

        return $text;
    }

    /**
     * Match one span against the names: whole span, then with one ending taken off.
     *
     * @return array{0: ?list<array>, 1: string} matches with scores, and the ending left in the text
     */
    private static function matchSpan(string $span, array $names, array $stopwords, bool $single): array
    {
        $tries = [[$span, '']];
        [$base, $end] = self::stripSuffix($span);
        if ($end !== '') {
            $tries[] = [$base, $end];
        }

        foreach ($tries as [$words, $suffix]) {
            $norm = self::norm($words);
            $hits = [];

            foreach ($names as $name) {
                if ($name['norm'] === $norm) {
                    $hits[] = $name + ['score' => 1.0];
                } elseif ($single && $name['first'] === $norm && mb_strlen($norm) >= 3 && ! in_array($norm, $stopwords, true)) {
                    $hits[] = $name + ['score' => 0.8];
                }
            }

            if ($hits !== []) {
                return [$hits, $suffix];
            }
        }

        return [null, ''];
    }

    /** @return array{0: string, 1: string} the word without its ending, and the ending */
    private static function stripSuffix(string $word): array
    {
        foreach (self::SUFFIXES as $suffix) {
            if (mb_strlen($word) > mb_strlen($suffix) + 1 && str_ends_with($word, $suffix)) {
                return [substr($word, 0, -strlen($suffix)), $suffix];
            }
        }

        return [$word, ''];
    }

    private static function onlySpacesBetween(string $text, array $words, int $i, int $j): bool
    {
        for ($k = $i; $k < $j; $k++) {
            $gapStart = $words[$k][1] + strlen($words[$k][0]);
            $gap = substr($text, $gapStart, $words[$k + 1][1] - $gapStart);

            if (trim($gap) !== '') {
                return false;
            }
        }

        return true;
    }

    /** Best five candidates for a placeholder, highest score first. */
    private static function candidates(array $hits, array $existing): array
    {
        foreach ($hits as $hit) {
            $existing[] = ['name' => $hit['name'], 'id' => $hit['id'], 'kind' => $hit['kind'], 'score' => (float) $hit['score']];
        }

        $unique = [];
        foreach ($existing as $c) {
            $unique[($c['id'] ?? '').'|'.$c['name']] ??= $c;
        }
        $list = array_values($unique);
        usort($list, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($list, 0, (int) AiSettings::get('mask.max_candidates', 5));
    }

    // ---------------------------------------------------------------- tokens

    private static function token(string $kind, string $original, array &$state): string
    {
        $key = $kind.'|'.self::key($kind, $original);

        if (isset($state['used'][$key])) {
            return $state['used'][$key];
        }

        $state['counts'][$kind] = ($state['counts'][$kind] ?? 0) + 1;
        $token = '['.strtoupper($kind).'_'.$state['counts'][$kind].']';
        $state['used'][$key] = $token;
        $state['map'][$token] = $original;

        return $token;
    }

    /** Comparison key: digits only for numbers, normalized words for the rest. */
    private static function key(string $kind, string $original): string
    {
        return in_array($kind, ['mobile', 'id', 'account', 'number'], true)
            ? (preg_replace('/[^0-9]/', '', (string) BanglaInput::digits($original)) ?? '')
            : self::norm($original);
    }

    private static function kindOf(string $token): string
    {
        return preg_match('/^\[([A-Z]+)_\d+\]$/', $token, $m) ? strtolower($m[1]) : 'number';
    }

    private static function norm(string $text): string
    {
        return mb_strtolower((string) BanglaInput::text($text));
    }
}
