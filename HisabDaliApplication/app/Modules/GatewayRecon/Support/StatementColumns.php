<?php

namespace App\Modules\GatewayRecon\Support;

use App\Modules\BankRecon\Support\StatementReader;

/**
 * M18.06 Finds the columns of a payment company's file and reads its rows.
 * Each company has its own headings and changes them now and then, so the
 * names are in the settings and the person can say the column's number. A
 * row that cannot be read is kept and shown. Dates and sums are read as in
 * a bank statement (M13.16). Added by hand (batch 16).
 */
final class StatementColumns
{
    public const NEEDED = ['txn', 'amount'];

    public const ALL = ['date', 'txn', 'amount', 'fee', 'type', 'status'];

    /** Lower case. More with config('hisabdali.gateway_recon.headers.<column>'). */
    private const HEADERS = [
        'date' => ['date', 'transaction date', 'trx date', 'date time', 'date & time', 'transaction time', 'payment date', 'created at', 'তারিখ', 'লেনদেনের তারিখ'],
        'txn' => ['trx id', 'trxid', 'transaction id', 'txn id', 'transaction no', 'bank transaction id', 'bank tran id', 'bank_tran_id', 'issuer payment ref', 'issuer payment ref no', 'payment ref id', 'reference', 'ref no', 'ট্রানজেকশন আইডি', 'লেনদেন নম্বর'],
        'amount' => ['amount', 'transaction amount', 'trx amount', 'amount (bdt)', 'gross amount', 'total amount', 'টাকা', 'পরিমাণ'],
        'fee' => ['fee', 'charge', 'charges', 'service charge', 'merchant fee', 'mdr', 'commission', 'gateway fee', 'খরচ', 'চার্জ'],
        'type' => ['type', 'transaction type', 'trx type', 'service', 'ধরন'],
        'status' => ['status', 'transaction status', 'trx status', 'অবস্থা'],
    ];

    /** Words of a type that mean money going out, and of a status that mean nothing went through. */
    private const OUT = ['refund', 'reversal', 'reverse', 'payout', 'settlement', 'disbursement', 'withdraw', 'b2b', 'b2c', 'ফেরত'];

    private const NOTHING = ['failed', 'fail', 'cancelled', 'canceled', 'initiated', 'pending', 'expired', 'unattempted', 'incomplete', 'ব্যর্থ', 'বাতিল'];

    /**
     * @param  array<int, list<string>>  $rows  SheetReader::raw
     * @param  array<string, int>  $said  column => its place counted from 1, as the person wrote it
     * @return array{lines: list<array<string, mixed>>, left: list<array{row: int, why: string, text: string}>}
     *
     * @throws StatementException columns
     */
    public static function read(array $rows, array $said = []): array
    {
        [$head, $map] = self::find($rows);
        $map = array_replace($map, array_map(fn (int $n) => $n - 1, $said));
        $missing = array_diff(self::NEEDED, array_keys($map));

        if ($missing !== []) {
            throw new StatementException('columns', ['list' => implode(', ', array_map(fn ($c) => __('gateway_statement.columns.'.$c), $missing))]);
        }

        $lines = [];
        $left = [];

        foreach ($rows as $no => $cells) {
            if ($no <= $head) {
                continue;
            }

            $cell = fn (string $column) => isset($map[$column]) ? trim((string) ($cells[$map[$column]] ?? '')) : '';
            $txn = mb_substr($cell('txn'), 0, 100);
            $amount = $cell('amount') === '' ? null : StatementReader::money($cell('amount'));
            $type = mb_strtolower($cell('type'));

            // The company's own totals and blank ends.
            if ($txn === '' && ($amount === null || preg_match('/total|মোট/iu', implode(' ', $cells)))) {
                continue;
            }

            if (self::has(mb_strtolower($cell('status')), self::NOTHING)) {
                continue;
            }

            if ($txn === '' || $amount === null || $amount === 0) {
                $left[] = ['row' => (int) $no, 'why' => $txn === '' ? 'txn' : 'amount', 'text' => mb_substr(implode(' | ', array_filter($cells, fn ($c) => trim((string) $c) !== '')), 0, 160)];

                continue;
            }

            $fee = $cell('fee') === '' ? null : StatementReader::money($cell('fee'));
            $lines[] = [
                'row_no' => (int) $no, 'happened_on' => StatementReader::date($cell('date')), 'txn' => $txn, 'details' => mb_substr(implode(' ', array_filter([$cell('type'), $cell('status')])), 0, 300) ?: null,
                'amount_paisa' => $amount > 0 && self::has($type, self::OUT) ? -$amount : $amount, 'fee_paisa' => $fee === null ? null : abs($fee),
            ];
        }

        return ['lines' => $lines, 'left' => $left];
    }

    /** @param array<int, list<string>> $rows @return array{0: int, 1: array<string, int>} the heading row and column => place */
    private static function find(array $rows): array
    {
        $best = [(int) array_key_first($rows) - 1, []];

        foreach (array_slice($rows, 0, 40, true) as $no => $cells) {
            $map = [];

            foreach (self::ALL as $column) {
                $names = [...self::HEADERS[$column], ...array_map(mb_strtolower(...), (array) config('hisabdali.gateway_recon.headers.'.$column, []))];

                foreach ($cells as $i => $text) {
                    if (! in_array($i, $map, true) && in_array(trim((string) preg_replace('/\s+/u', ' ', mb_strtolower((string) $text)), ' .:'), $names, true)) {
                        $map[$column] = (int) $i;

                        break;
                    }
                }
            }

            if (count($map) > max(1, count($best[1]))) {
                $best = [(int) $no, $map];
            }
        }

        return $best;
    }

    /** @param list<string> $words */
    private static function has(string $text, array $words): bool
    {
        return $text !== '' && array_filter($words, fn (string $w) => str_contains($text, $w)) !== [];
    }
}
