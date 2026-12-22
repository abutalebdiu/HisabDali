<?php

namespace App\Modules\BankRecon\Support;

/**
 * M13.16 Which statement line and which entry may be the same money. Only
 * proposals: the person says yes. In this order, each line used once:
 *
 *  1. the same amount and the same cheque or transaction number;
 *  2. the same amount, the nearest day within match_days;
 *  3. one bank line that is the sum of a few entries near it (several
 *     deposits taken to the bank together), or one entry that came in as a
 *     few bank lines.
 *
 * "sure" = the number is the same, or nothing else fits either of the two.
 * Plain arrays in and out: [id, date (Y-m-d), amount (signed paisa), text].
 * Added by hand (batch 15).
 */
final class Matcher
{
    /**
     * @param  list<array{id: string, date: string, amount: int, text: string}>  $bank
     * @param  list<array{id: string, date: string, amount: int, text: string}>  $books
     * @return list<array{bank: list<string>, books: list<string>, sure: bool, why: string}> why: ref, one, near, sum
     */
    public static function suggest(array $bank, array $books): array
    {
        $bank = self::keyed($bank);
        $books = self::keyed($books);
        $byAmount = [];

        foreach ($books as $id => $row) {
            $byAmount[$row['amount']][] = $id;
        }

        $pairs = [];
        $fits = ['bank' => [], 'books' => []];

        foreach ($bank as $id => $line) {
            foreach ($byAmount[$line['amount']] ?? [] as $entryId) {
                $days = abs($line['day'] - $books[$entryId]['day']);
                $ref = array_intersect_key($line['refs'], $books[$entryId]['refs']) !== [];

                if ($days <= (int) ReconSettings::get($ref ? 'match_days_ref' : 'match_days')) {
                    $pairs[] = [$ref ? 0 : 1, $days, $id, $entryId];
                    $fits['bank'][$id] = ($fits['bank'][$id] ?? 0) + 1;
                    $fits['books'][$entryId] = ($fits['books'][$entryId] ?? 0) + 1;
                }
            }
        }

        usort($pairs, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        $out = [];

        foreach ($pairs as [$noRef, , $id, $entryId]) {
            if (! isset($bank[$id], $books[$entryId])) {
                continue;
            }

            $alone = $fits['bank'][$id] === 1 && $fits['books'][$entryId] === 1;
            $out[] = ['bank' => [$id], 'books' => [$entryId], 'sure' => $noRef === 0 || $alone, 'why' => $noRef === 0 ? 'ref' : ($alone ? 'one' : 'near')];
            unset($bank[$id], $books[$entryId]);
        }

        foreach (array_slice(array_keys($bank), 0, 300) as $id) {
            if (($sum = self::sum($bank[$id], $books)) !== null) {
                $out[] = ['bank' => [$id], 'books' => $sum, 'sure' => false, 'why' => 'sum'];
                unset($bank[$id]);
                $books = array_diff_key($books, array_flip($sum));
            }
        }

        foreach (array_slice(array_keys($books), 0, 300) as $entryId) {
            if (($sum = self::sum($books[$entryId], $bank)) !== null) {
                $out[] = ['bank' => $sum, 'books' => [$entryId], 'sure' => false, 'why' => 'sum'];
                $bank = array_diff_key($bank, array_flip($sum));
            }
        }

        return $out;
    }

    /**
     * Numbers that say which payment it is: cheque and transaction numbers, not dates or years. "0012345" and "12345" are the same.
     *
     * @return array<string, true>
     */
    public static function refs(string $text): array
    {
        $out = [];
        $text = strtoupper(strtr($text, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));
        $text = (string) preg_replace('/\d{1,4}[-\/.]\d{1,2}[-\/.]\d{1,4}/', ' ', $text);
        preg_match_all('/[A-Z0-9]+/', $text, $found);

        foreach ($found[0] as $word) {
            $word = ltrim($word, '0');

            if (strlen($word) >= (int) ReconSettings::get('ref_min') && preg_match('/\d/', $word) && ! preg_match('/^(19|20)\d\d$/', $word)) {
                $out['r'.$word] = true;
            }
        }

        return $out;
    }

    /** The fewest rows near a line that add up to it; null when none do. @return list<string>|null */
    private static function sum(array $line, array $rows): ?array
    {
        $max = (int) ReconSettings::get('match_days');
        $near = array_filter($rows, fn ($r) => abs($r['day'] - $line['day']) <= $max && ($r['amount'] <=> 0) === ($line['amount'] <=> 0) && abs($r['amount']) < abs($line['amount']));
        uasort($near, fn ($a, $b) => abs($a['day'] - $line['day']) <=> abs($b['day'] - $line['day']));
        $near = array_slice($near, 0, (int) ReconSettings::get('sum_near'), true);
        $ids = array_keys($near);
        $amounts = array_map(fn ($r) => abs($r['amount']), array_values($near));

        for ($parts = 2; $parts <= min((int) ReconSettings::get('sum_parts'), count($ids)); $parts++) {
            if (($found = self::pick($amounts, abs($line['amount']), $parts, 0)) !== null) {
                return array_map(fn (int $i) => (string) $ids[$i], $found);
            }
        }

        return null;
    }

    /** @param list<int> $amounts @return list<int>|null positions */
    private static function pick(array $amounts, int $want, int $parts, int $from): ?array
    {
        for ($i = $from; $i <= count($amounts) - $parts; $i++) {
            if ($parts === 1) {
                if ($amounts[$i] === $want) {
                    return [$i];
                }

                continue;
            }

            if ($amounts[$i] < $want && ($rest = self::pick($amounts, $want - $amounts[$i], $parts - 1, $i + 1)) !== null) {
                return [$i, ...$rest];
            }
        }

        return null;
    }

    /** @return array<string, array<string, mixed>> */
    private static function keyed(array $rows): array
    {
        $out = [];

        foreach ($rows as $row) {
            $out[$row['id']] = $row + ['day' => intdiv((int) strtotime($row['date'].' UTC'), 86400), 'refs' => self::refs($row['text'])];
        }

        return $out;
    }
}
