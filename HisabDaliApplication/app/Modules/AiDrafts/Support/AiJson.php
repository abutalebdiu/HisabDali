<?php

namespace App\Modules\AiDrafts\Support;

/**
 * BR-M36.02-12 output schema: brings the JSON the gateway returned into the
 * strict shape below. Unknown keys are dropped; every value becomes a string
 * or null; a few common aliases are accepted (kind / type / voucher_type,
 * party as a plain name, items for lines, quantity / price / paid …), so a
 * provider whose answer is close to the schema still works. Nothing here is
 * trusted: numbers and dates are read again from the words by the server.
 *
 *   result          draft | unsupported | not_understood
 *   draft_kind      sale | purchase | expense | collection | income | supplier_payment | null
 *   unsupported_kind
 *   date            {words, guess}
 *   party           {placeholder, name_words}
 *   lines[]         {item_ref, item_words, category_ref, category_words, qty{words,value}, unit_words,
 *                    rate{words,value}, rate_unit_words, amount{words,value}}
 *   discount        {words,value} | null
 *   payment_state   full | partial | none | unknown
 *   payments[]      {account_ref, account_words, amount{words,value}}
 *   operation_words, asset_words, meta{supplier_memo_no, receipt_no}, total{words,value},
 *   unhandled_words[], remainder_text
 */
final class AiJson
{
    public const RESULTS = ['draft', 'unsupported', 'not_understood'];

    public const PAYMENT_STATES = ['full', 'partial', 'none', 'unknown'];

    /** @param  array<string, mixed>|null  $json */
    public static function normalize(?array $json): array
    {
        $j = $json ?? [];
        $kind = self::str($j['draft_kind'] ?? $j['kind'] ?? $j['voucher_type'] ?? $j['type'] ?? null);
        $kind = $kind !== null ? strtolower($kind) : null;
        $result = self::str($j['result'] ?? $j['status'] ?? null);

        if (! in_array($result, self::RESULTS, true)) {
            $result = DraftKinds::exists($kind) ? 'draft' : ($kind !== null && in_array($kind, DraftKinds::UNSUPPORTED, true) ? 'unsupported' : 'not_understood');
        }

        $unsupported = self::str($j['unsupported_kind'] ?? null);
        if ($result === 'unsupported' && $unsupported === null) {
            $unsupported = $kind !== null && in_array($kind, DraftKinds::UNSUPPORTED, true) ? $kind : 'other';
        }
        if ($unsupported !== null && ! in_array($unsupported, DraftKinds::UNSUPPORTED, true)) {
            $unsupported = 'other';
        }

        $lines = [];
        foreach (self::list($j['lines'] ?? $j['items'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $lines[] = [
                'item_ref' => self::str($row['item_ref'] ?? null),
                'item_words' => self::str($row['item_words'] ?? $row['item'] ?? $row['item_name'] ?? $row['name'] ?? null),
                'category_ref' => self::str($row['category_ref'] ?? null),
                'category_words' => self::str($row['category_words'] ?? $row['category'] ?? $row['account'] ?? $row['head'] ?? null),
                'qty' => self::num($row['qty'] ?? $row['quantity'] ?? null),
                'unit_words' => self::str($row['unit_words'] ?? $row['unit'] ?? null),
                'rate' => self::num($row['rate'] ?? $row['price'] ?? $row['unit_price'] ?? null),
                'rate_unit_words' => self::str($row['rate_unit_words'] ?? null),
                'amount' => self::num($row['amount'] ?? $row['line_amount'] ?? null),
            ];
        }

        $payments = [];
        foreach (self::list($j['payments'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $payments[] = [
                'account_ref' => self::str($row['account_ref'] ?? null),
                'account_words' => self::str($row['account_words'] ?? $row['account'] ?? $row['method'] ?? null),
                'amount' => self::num($row['amount'] ?? null),
            ];
        }
        // "paid": 4000 or "paid_amount" as a plain value.
        if ($payments === [] && (isset($j['paid']) || isset($j['paid_amount']))) {
            $payments[] = ['account_ref' => null, 'account_words' => self::str($j['account_words'] ?? $j['payment_account'] ?? null), 'amount' => self::num($j['paid'] ?? $j['paid_amount'])];
        }

        $party = $j['party'] ?? $j['party_name'] ?? $j['party_words'] ?? null;
        $party = is_array($party)
            // The gateway puts the original words back in place of "[PERSON_1]", so a
            // placeholder usually comes back as the name itself: read it as name words.
            ? ['placeholder' => self::placeholder($party['placeholder'] ?? null), 'name_words' => self::str($party['name_words'] ?? $party['name'] ?? $party['words'] ?? null) ?? (self::placeholder($party['placeholder'] ?? null) === null ? self::str($party['placeholder'] ?? null) : null)]
            : ['placeholder' => self::placeholder($party), 'name_words' => self::placeholder($party) === null ? self::str($party) : null];

        $date = $j['date'] ?? null;
        $date = is_array($date)
            ? ['words' => self::str($date['words'] ?? null), 'guess' => self::str($date['guess'] ?? $date['value'] ?? null)]
            : ['words' => self::isIsoDate($date) ? null : self::str($date), 'guess' => self::isIsoDate($date) ? (string) $date : null];

        $state = self::str($j['payment_state'] ?? null);

        $meta = [];
        foreach (['supplier_memo_no', 'receipt_no'] as $k) {
            $v = self::str(($j['meta'] ?? [])[$k] ?? $j[$k] ?? null);
            if ($v !== null) {
                $meta[$k] = mb_substr($v, 0, 40);
            }
        }

        $unhandled = [];
        foreach (self::list($j['unhandled_words'] ?? []) as $w) {
            if (($w = self::str($w)) !== null) {
                $unhandled[] = mb_substr($w, 0, 100);
            }
        }

        return [
            'result' => $result,
            'draft_kind' => DraftKinds::exists($kind) ? $kind : null,
            'unsupported_kind' => $result === 'unsupported' ? $unsupported : null,
            'date' => $date,
            'party' => $party,
            'lines' => array_slice($lines, 0, 20),
            'discount' => self::num($j['discount'] ?? null),
            'total' => self::num($j['total'] ?? null),
            'payment_state' => in_array($state, self::PAYMENT_STATES, true) ? $state : 'unknown',
            'payments' => array_slice($payments, 0, 5),
            'operation_words' => self::str($j['operation_words'] ?? $j['crop_cycle'] ?? null),
            'asset_words' => self::str($j['asset_words'] ?? $j['asset'] ?? $j['machine'] ?? null),
            'meta' => $meta,
            'unhandled_words' => array_slice($unhandled, 0, 10),
            'remainder_text' => self::str($j['remainder_text'] ?? null),
        ];
    }

    /** A spoken number: {words, value}; a bare string with letters or Bangla digits is words, a bare number is a value. */
    private static function num(mixed $v): ?array
    {
        if ($v === null || $v === '' || $v === []) {
            return null;
        }

        if (is_array($v)) {
            $words = self::str($v['words'] ?? null);
            $value = self::str($v['value'] ?? null);

            return $words === null && $value === null ? null : ['words' => $words, 'value' => $value];
        }

        if (is_int($v) || is_float($v) || (is_string($v) && preg_match('/^\d+(\.\d+)?$/', $v))) {
            return ['words' => null, 'value' => (string) $v];
        }

        return ['words' => self::str($v), 'value' => null];
    }

    private static function str(mixed $v): ?string
    {
        if (is_array($v) || is_object($v) || $v === null || is_bool($v)) {
            return null;
        }

        $v = trim((string) $v);

        return $v === '' || strtolower($v) === 'null' ? null : mb_substr($v, 0, 200);
    }

    private static function placeholder(mixed $v): ?string
    {
        $v = is_string($v) ? trim($v) : null;

        return $v !== null && preg_match('/^\[[A-Z]+_\d{1,3}\]$/', $v) ? $v : null;
    }

    private static function list(mixed $v): array
    {
        return is_array($v) && array_is_list($v) ? $v : [];
    }

    private static function isIsoDate(mixed $v): bool
    {
        return is_string($v) && (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $v);
    }
}
