<?php

namespace App\Modules\AiDrafts\Support;

/**
 * BR-M36.08-02 at confirm: which fields the user CHANGED (the draft had a
 * value the server took — ok, matched — and the user put another one: the
 * draft was wrong there) and which the user RESOLVED (answered a question:
 * choose, missing, new, check, or a default the server filled in). A draft
 * with no changed field is "confirmed" (SRS confirmed_unchanged); with one
 * or more it is "changed" (SRS confirmed_edited).
 *
 * Field names are kept without line numbers ("lines.qty", "payments.amount")
 * so they can be counted per field across drafts (M36.08 field error rates).
 * The diff holds ids and numbers only (a new party name is masked by the caller).
 */
final class DraftDiff
{
    /** States a change of which counts as an edit (the draft was wrong). */
    public const TRUSTED = ['ok', 'matched'];

    /**
     * @param  array  $original  ['values' => …, 'fields' => …] the draft as first shown
     * @param  array  $final  the values saved
     * @return array{edited: list<string>, resolved: list<string>, diffs: list<array{field: string, from: mixed, to: mixed}>}
     */
    public static function compare(array $original, array $final): array
    {
        $fields = (array) ($original['fields'] ?? []);
        $before = self::flatten((array) ($original['values'] ?? []));
        $after = self::flatten($final);
        $edited = $resolved = $diffs = [];

        $origLines = count((array) ($original['values']['lines'] ?? []));
        $finalLines = count((array) ($final['lines'] ?? []));
        if ($origLines !== $finalLines) {
            if ($origLines === 0) {
                $resolved[] = 'lines';
            } else {
                $edited[] = 'lines';
            }
            $diffs[] = ['field' => 'lines', 'from' => $origLines, 'to' => $finalLines];
        }

        foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $path) {
            $from = $before[$path] ?? null;
            $to = $after[$path] ?? null;
            $state = $fields[$path]['state'] ?? ($from === null ? 'missing' : 'ok');
            $name = self::name($path);

            if ($from === $to) {
                if (in_array($state, DraftResolver::AMBER, true)) {
                    $resolved[] = $name;
                }

                continue;
            }

            // A line or payment that is new or gone is counted under "lines" / "payments" above, not per field.
            if (! array_key_exists($path, $before) || ! array_key_exists($path, $after)) {
                if (str_starts_with($path, 'payments.')) {
                    $edited[] = 'payments';
                    $diffs[] = ['field' => $path, 'from' => $from, 'to' => $to];
                }

                continue;
            }

            if (in_array($state, self::TRUSTED, true)) {
                $edited[] = $name;
            } else {
                $resolved[] = $name;
            }
            $diffs[] = ['field' => $path, 'from' => $from, 'to' => $to];
        }

        $edited = array_values(array_unique($edited));
        $resolved = array_values(array_diff(array_unique($resolved), $edited));

        return ['edited' => $edited, 'resolved' => $resolved, 'diffs' => array_slice($diffs, 0, 50)];
    }

    /** The fields the draft filled itself (ok, matched), without line numbers: N_f of BR-M36.08-01. */
    public static function draftFields(array $fields): array
    {
        $out = [];
        foreach ($fields as $path => $f) {
            if (in_array($f['state'] ?? null, self::TRUSTED, true)) {
                $out[] = self::name((string) $path);
            }
        }

        return array_values(array_unique($out));
    }

    /** "lines.0.qty" → "lines.qty". */
    public static function name(string $path): string
    {
        return (string) preg_replace('/\.\d+\./', '.', $path);
    }

    /** @return array<string, string|null> path => comparable value */
    public static function flatten(array $v): array
    {
        $num = function ($x) {
            if ($x === null || $x === '') {
                return null;
            }
            $t = SpokenNumbers::thousandths((string) $x);

            return $t === null ? (string) $x : (string) $t;
        };

        $out = [
            'voucher_date' => $v['voucher_date'] ?? null,
            'party' => ($v['party_id'] ?? null) ?? (($v['new_party_name'] ?? null) !== null ? 'new:'.NameMatch::normalize((string) $v['new_party_name']) : null),
            'discount' => $num($v['discount'] ?? null),
            'payment_state' => $v['payment_state'] ?? null,
            'operation' => $v['operation_id'] ?? null,
            'asset' => $v['asset_id'] ?? null,
        ];

        foreach (array_values((array) ($v['lines'] ?? [])) as $i => $l) {
            $out['lines.'.$i.'.item'] = $l['item_id'] ?? null;
            $out['lines.'.$i.'.category'] = $l['account_id'] ?? null;
            $out['lines.'.$i.'.qty'] = $num($l['qty'] ?? null);
            $out['lines.'.$i.'.unit'] = $l['unit_id'] ?? null;
            $out['lines.'.$i.'.rate'] = $num($l['rate'] ?? null);
            $out['lines.'.$i.'.amount'] = $num($l['amount'] ?? null);
        }

        foreach (array_values((array) ($v['payments'] ?? [])) as $i => $p) {
            $out['payments.'.$i.'.account'] = $p['account_id'] ?? null;
            $out['payments.'.$i.'.amount'] = $num($p['amount'] ?? null);
        }

        return $out;
    }
}
