<?php

namespace App\Modules\BankRecon\Support;

/** M13.16 Settings from config('hisabdali.bank_recon.*') with the defaults below. Added by hand (batch 15). */
final class ReconSettings
{
    public const DEFAULTS = [
        // Kinds of payment accounts that have a statement.
        'account_subtypes' => ['bank', 'mobile_wallet'],
        // A bank line and an entry may be so many days apart to be proposed as the same money.
        'match_days' => 5,
        // The same with the same cheque or transaction number in both.
        'match_days_ref' => 60,
        // Entries older than the statement by so many days are still looked at (a cheque that clears late).
        'look_back_days' => 90,
        // One bank line may be proposed as the sum of up to so many entries, out of so many near it.
        'sum_parts' => 4,
        'sum_near' => 12,
        // Shortest number that counts as the same reference.
        'ref_min' => 4,
        // Files.
        'max_kb' => 5120,
        'max_rows' => 3000,
        'header_rows' => 40,
        'sample_rows' => 15,
        // Longest period of one statement, days.
        'max_days' => 366,
        'per_page' => 20,
        // An admin's or accountant's reason, characters.
        'reason' => [3, 300],
        // Headings offered first for a charge and for interest, by code.
        'charge_account' => '5220',
        'interest_account' => '4090',
        // Words of the bank that say what a line is.
        'words' => [
            'charge' => ['charge', 'fee', 'vat', 'excise', 'duty', 'maintenance', 'commission', 'tax', 'চার্জ', 'ফি', 'ভ্যাট', 'কর', 'শুল্ক', 'commission'],
            'interest' => ['interest', 'profit', 'int.', 'সুদ', 'মুনাফা', 'লাভ'],
        ],
        // Headers read as each column (lower case).
        'headers' => [
            'date' => ['date', 'transaction date', 'txn date', 'trans date', 'tran date', 'posting date', 'value date', 'date & time', 'date time', 'transaction time', 'তারিখ', 'লেনদেনের তারিখ'],
            'details' => ['details', 'description', 'particulars', 'narration', 'remarks', 'transaction details', 'transaction type', 'type', 'বিবরণ', 'বর্ণনা'],
            'ref' => ['ref', 'reference', 'ref no', 'ref. no.', 'reference no', 'cheque no', 'cheque no.', 'chq no', 'chq. no.', 'chq/ref no', 'cheque', 'instrument no', 'trx id', 'trxid', 'txn id', 'transaction id', 'চেক নম্বর', 'রেফারেন্স', 'ট্রানজেকশন আইডি'],
            'in' => ['credit', 'cr', 'credit amount', 'deposit', 'deposits', 'credit (bdt)', 'credit(bdt)', 'in', 'cash in', 'received', 'জমা', 'ক্রেডিট'],
            'out' => ['debit', 'dr', 'debit amount', 'withdrawal', 'withdrawals', 'withdraw', 'debit (bdt)', 'debit(bdt)', 'out', 'paid', 'payment', 'উত্তোলন', 'তোলা', 'ডেবিট', 'খরচ'],
            'amount' => ['amount', 'transaction amount', 'amount (bdt)', 'টাকা', 'পরিমাণ'],
            'side' => ['dr/cr', 'cr/dr', 'type (dr/cr)', 'side', 'ধরন'],
            'balance' => ['balance', 'running balance', 'closing balance', 'balance (bdt)', 'balance(bdt)', 'available balance', 'ব্যালেন্স', 'স্থিতি'],
        ],
        // Rows of a statement that are not a movement.
        'not_lines' => ['opening balance', 'closing balance', 'balance forward', 'brought forward', 'balance b/f', 'balance c/f', 'total', 'grand total', 'শুরুর ব্যালেন্স', 'শেষ ব্যালেন্স', 'মোট', 'জের'],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.bank_recon.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    /** @return array{0: int, 1: int} */
    public static function reason(): array
    {
        $value = array_values((array) self::get('reason'));

        return [(int) ($value[0] ?? 3), (int) ($value[1] ?? 300)];
    }
}
