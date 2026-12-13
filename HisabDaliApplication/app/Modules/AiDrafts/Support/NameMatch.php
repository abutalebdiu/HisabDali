<?php

namespace App\Modules\AiDrafts\Support;

use App\Support\BanglaInput;

/**
 * BR-M36.02-04 / -05 matching of spoken words to the business's own
 * records (parties, items, categories, cycles, assets), the R1 stand-in for
 * the gateway's trigram match (pg_trgm on normalised names, BR-TXT-02):
 *
 *  - score(words, name) is the trigram similarity 0–1 of the normalised
 *    texts; the words are also tried without a trailing honorific
 *    ("করিম ভাই") and without a Bangla case ending ("রহিমের" → "রহিম");
 *  - words that are a whole word of the name ("করিম" of "করিম মিয়া") score
 *    at least 0.80, the full name 1.00;
 *  - decide() turns the ranked scores into a field state:
 *    one at 1.00 → ok; one ≥ match_auto with the next ≥ match_margin below
 *    → matched; those ≥ match_candidate → choose (at most max_candidates);
 *    none → new (parties) or missing (everything else).
 */
final class NameMatch
{
    public const FIRST_WORD_SCORE = 0.80;

    public static function normalize(string $text): string
    {
        $text = mb_strtolower((string) BanglaInput::text($text));
        $text = preg_replace('/[^\p{L}\p{M}\p{N}\s]+/u', ' ', $text) ?? $text;

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /** The words with a trailing honorific and a case ending taken off, as tries. @return list<string> */
    public static function variants(string $words): array
    {
        $words = self::normalize($words);
        $out = [$words];
        $parts = $words === '' ? [] : explode(' ', $words);

        $honorifics = array_map(fn ($h) => self::normalize((string) $h), AiDraftSettings::list('name_honorifics'));

        if (count($parts) > 1 && in_array(self::stripEnding((string) end($parts)), $honorifics, true)) {
            $out[] = implode(' ', array_slice($parts, 0, -1));
        }

        foreach ($out as $v) {
            $p = explode(' ', $v);
            $last = array_pop($p);
            $stripped = self::stripEnding((string) $last);
            if ($stripped !== $last) {
                $out[] = trim(implode(' ', $p).' '.$stripped);
            }
        }

        return array_values(array_unique(array_filter($out, fn ($v) => $v !== '')));
    }

    /** "রহিমের" → "রহিম", "করিমকে" → "করিম"; a word of 2 letters or less stays. */
    public static function stripEnding(string $word): string
    {
        foreach (AiDraftSettings::list('case_endings') as $ending) {
            $ending = (string) BanglaInput::text($ending);
            if ($ending !== '' && str_ends_with($word, $ending) && mb_strlen($word) - mb_strlen($ending) >= 2) {
                return mb_substr($word, 0, mb_strlen($word) - mb_strlen($ending));
            }
        }

        return $word;
    }

    /** Similarity 0–1 of spoken words and a record's name. */
    public static function score(string $words, string $name): float
    {
        $name = self::normalize($name);

        if ($name === '') {
            return 0.0;
        }

        $best = 0.0;
        $nameWords = explode(' ', $name);

        foreach (self::variants($words) as $v) {
            if ($v === $name) {
                return 1.0;
            }

            $s = self::trigram($v, $name);

            // A whole word of the name ("করিম" of "করিম মিয়া", "ধান" of "ব্রি ধান ৪৯") is a strong hint, not a sure match.
            if (! str_contains($v, ' ') && mb_strlen($v) >= 2 && in_array($v, $nameWords, true)) {
                $s = max($s, self::FIRST_WORD_SCORE);
            }

            $best = max($best, $s);
        }

        return round($best, 4);
    }

    /**
     * Rank records against the words, best first, keeping scores ≥ $min.
     *
     * @param  iterable<string, string>  $records  id => name (or a list of names joined by "|")
     * @return list<array{id: string, score: float}>
     */
    public static function rank(string $words, iterable $records, float $min = 0.0): array
    {
        $out = [];

        foreach ($records as $id => $names) {
            $score = 0.0;
            foreach (explode('|', (string) $names) as $name) {
                $score = max($score, self::score($words, $name));
            }
            if ($score >= $min && $score > 0) {
                $out[] = ['id' => (string) $id, 'score' => $score];
            }
        }

        usort($out, fn ($a, $b) => $b['score'] <=> $a['score']);

        return $out;
    }

    /**
     * Records whose name (or a whole word of it, with a case ending) appears
     * in the text: used when the model gave no words for a field.
     *
     * $anyWord: any whole word of a name counts (items: "ধান" of "ব্রি ধান ৪৯"),
     * not only the first (parties).
     *
     * @param  iterable<string, string>  $records  id => name(s)
     * @return array{words: ?string, ranked: list<array{id: string, score: float}>}
     */
    public static function findIn(string $text, iterable $records, bool $anyWord = false): array
    {
        $tokens = explode(' ', self::normalize($text));
        $stems = array_map(fn ($t) => self::stripEnding($t), $tokens);
        $hits = [];
        $words = null;
        $bestLen = 0;

        foreach ($records as $id => $names) {
            foreach (explode('|', (string) $names) as $name) {
                $n = self::normalize($name);
                if ($n === '') {
                    continue;
                }
                $nWords = explode(' ', $n);
                $count = count($nWords);

                // The full name, word by word, with an ending allowed on the last word.
                for ($i = 0; $i + $count <= count($tokens); $i++) {
                    $slice = array_slice($tokens, $i, $count);
                    $sliceStem = array_slice($stems, $i, $count);
                    $lastOk = $slice[$count - 1] === $nWords[$count - 1] || $sliceStem[$count - 1] === $nWords[$count - 1];
                    if (array_slice($slice, 0, -1) === array_slice($nWords, 0, -1) && $lastOk) {
                        $hits[(string) $id] = max($hits[(string) $id] ?? 0, 1.0);
                        if (mb_strlen($n) > $bestLen) {
                            $bestLen = mb_strlen($n);
                            $words = implode(' ', $slice);
                        }
                    }
                }

                // Only the first word of a longer name ("করিম" of "করিম মিয়া"), or any word of it ($anyWord).
                $parts = $anyWord ? $nWords : [$nWords[0]];
                foreach ($count > 1 ? $parts : [] as $part) {
                    if (mb_strlen($part) < 2 || preg_match('/^\p{N}+$/u', $part)) {
                        continue;
                    }
                    foreach ($tokens as $i => $t) {
                        if ($t === $part || $stems[$i] === $part) {
                            $hits[(string) $id] = max($hits[(string) $id] ?? 0, self::FIRST_WORD_SCORE);
                            if ($words === null) {
                                $words = $t;
                            }
                        }
                    }
                }
            }
        }

        $ranked = [];
        foreach ($hits as $id => $score) {
            $ranked[] = ['id' => (string) $id, 'score' => (float) $score];
        }
        usort($ranked, fn ($a, $b) => $b['score'] <=> $a['score']);

        // With a full-name hit, first-word hits of others are dropped (the longest match wins).
        if ($ranked !== [] && $ranked[0]['score'] >= 1.0) {
            $ranked = array_values(array_filter($ranked, fn ($r) => $r['score'] >= 1.0));
        }

        return ['words' => $words, 'ranked' => $ranked];
    }

    /**
     * BR-M36.02-04 steps 1–5: the state of a field from ranked scores.
     *
     * @param  list<array{id: string, score: float}>  $ranked
     * @return array{state: string, id: ?string, candidates: list<string>}
     */
    public static function decide(array $ranked, string $none = 'new'): array
    {
        $auto = (float) AiDraftSettings::get('match_auto');
        $margin = (float) AiDraftSettings::get('match_margin');
        $min = (float) AiDraftSettings::get('match_candidate');
        $max = (int) AiDraftSettings::get('max_candidates');

        $ranked = array_values(array_filter($ranked, fn ($r) => $r['score'] >= $min));

        if ($ranked === []) {
            return ['state' => $none, 'id' => null, 'candidates' => []];
        }

        $top = $ranked[0];
        $next = $ranked[1]['score'] ?? 0.0;

        if ($top['score'] >= 1.0 && $next < 1.0) {
            return ['state' => 'ok', 'id' => $top['id'], 'candidates' => []];
        }

        if ($top['score'] >= $auto && $top['score'] - $next >= $margin) {
            return ['state' => 'matched', 'id' => $top['id'], 'candidates' => []];
        }

        return ['state' => 'choose', 'id' => null, 'candidates' => array_column(array_slice($ranked, 0, $max), 'id')];
    }

    /** Trigram similarity like pg_trgm: each word padded "  w ", shared ÷ all. */
    private static function trigram(string $a, string $b): float
    {
        $ga = self::grams($a);
        $gb = self::grams($b);

        if ($ga === [] || $gb === []) {
            return 0.0;
        }

        $shared = count(array_intersect_key($ga, $gb));
        $all = count($ga + $gb);

        return $all === 0 ? 0.0 : $shared / $all;
    }

    /** @return array<string, true> */
    private static function grams(string $text): array
    {
        $out = [];

        foreach (explode(' ', $text) as $word) {
            if ($word === '') {
                continue;
            }
            $chars = mb_str_split('  '.$word.' ');
            for ($i = 0; $i + 3 <= count($chars); $i++) {
                $out[$chars[$i].$chars[$i + 1].$chars[$i + 2]] = true;
            }
        }

        return $out;
    }
}
