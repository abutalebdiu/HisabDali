<?php

namespace App\Modules\Imports\Support\Kinds;

use App\Models\Account;
use App\Models\Business;
use App\Models\VoucherLine;
use App\Modules\Imports\Models\Import;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\OpeningBalances;
use App\Modules\Vouchers\Support\Types\OpeningBalanceType;
use App\Modules\Vouchers\Support\VoucherException;
use App\Support\Display;
use App\Support\FieldRules;

/**
 * M26.10 Account opening balances (kind account_opening_balances, §7.10
 * table), the file form of M13.08:
 *
 *  - account: the code, template_code or Bangla/English name of an active
 *    account of the business allowed on an opening row (OpeningBalanceType::
 *    allowed: money accounts, a bank may be owed). Accounts that need a
 *    party (1100, 2010 ...) are refused here: their dues come with the
 *    parties import. The same account twice is an error on both rows;
 *  - amount: money 0.00 and up; side: পাবো / দেবো (also debit / credit),
 *    needed when the amount is above 0 (empty = পাবো / held).
 *
 * As on the M13.08 page, what the books already hold on the opening date
 * is read, and only real − book is posted (BR-M13.08-04), as lines of an
 * opening_balance voucher balanced on 3030. A row that matches the books
 * posts nothing; when no row posts anything the confirm is refused
 * (opening_balances.errors.nothing_to_post).
 */
class AccountsKind extends ImportKind
{
    public function key(): string
    {
        return 'account_opening_balances';
    }

    public function columns(): array
    {
        return ['account' => true, 'amount' => true, 'side' => false];
    }

    protected function textColumns(): array
    {
        return ['account'];
    }

    public function check(Business $business, Import $import, array $rows): array
    {
        $lookup = $this->accountLookup($business);
        $date = $import->opening_date->toDateString();

        $out = [];
        $errors = [];
        $keys = [];

        foreach ($rows as $row) {
            $rowNo = $row['row_no'];
            $v = $this->cleanRow($row['values']);
            $amount = $v['amount'] === '' ? '' : $this->number($v['amount']);
            $errors[$rowNo] = $this->validate(['account' => $v['account'], 'amount' => $amount], [
                'account' => ['required', 'string'],
                'amount' => ['required', ...FieldRules::moneyOrZero()],
            ]);

            $paisa = preg_match('/^\d{1,12}(\.\d{1,2})?$/', $amount) ? Money::toPaisa($amount) : 0;
            $side = $this->side($v['side']);

            if ($v['side'] !== '' && $side === null) {
                $errors[$rowNo][] = $this->error('side', __('imports.errors.side_unknown'));
            }
            $side ??= 'receive';

            $account = $v['account'] === '' ? null : ($lookup[self::normal($v['account'])] ?? null);
            $values = ['account_id' => $account?->getKey(), 'side' => $side, 'amount_paisa' => $paisa, 'book_paisa' => 0, 'diff_paisa' => 0];
            $note = null;
            $keys[$rowNo] = $account?->getKey();

            if ($v['account'] !== '' && $account === null) {
                $errors[$rowNo][] = $this->error('account', __('imports.errors.account_unknown', ['account' => $v['account']]));
            } elseif ($account !== null) {
                $actual = ($side === 'pay' ? -1 : 1) * $paisa;
                $book = OpeningBalances::book($business->getKey(), $account->getKey(), null, $date);
                $diff = $actual - $book;
                $values['book_paisa'] = $book;
                $values['diff_paisa'] = $diff;

                try {
                    OpeningBalanceType::allowed($account, $side === 'pay' ? 'credit' : 'debit', null);
                    if ($diff !== 0) {
                        OpeningBalanceType::allowed($account, $diff > 0 ? 'debit' : 'credit', null);
                    }
                    $note = $diff === 0
                        ? __('imports.notes.matches_books', ['amount' => Money::signed($book)])
                        : __('imports.notes.will_post', ['book' => Money::signed($book), 'diff' => Money::signed($diff)]);
                } catch (VoucherException $e) {
                    $errors[$rowNo][] = $this->error('account', $e->getMessage());
                }
            }

            $out[$rowNo] = ['result' => 'ok', 'values' => $values, 'note' => $note];
        }

        $this->duplicates($keys, 'account', $errors);

        foreach ($out as $rowNo => $row) {
            $out[$rowNo]['errors'] = $errors[$rowNo] ?? [];
            if ($out[$rowNo]['errors'] !== []) {
                $out[$rowNo]['result'] = 'error';
            }
        }

        return $out;
    }

    public function post(Business $business, Import $import, array $rows, ?string $userId): array
    {
        $lines = [];
        $records = [];

        foreach ($rows as $row) {
            $v = $row->values;
            $records[$row->row_no] = ['account', $v['account_id']];
            $diff = (int) ($v['diff_paisa'] ?? 0);

            if ($diff === 0) {
                continue;
            }

            $lines[] = [
                'line_kind' => VoucherLine::ACCOUNT,
                'account_id' => $v['account_id'],
                'side' => $diff > 0 ? 'debit' : 'credit',
                'amount_paisa' => abs($diff),
                'description' => mb_substr(__('imports.line_note', ['row' => Display::number($row->row_no)], 'bn'), 0, 200),
                'meta' => [
                    'import_id' => $import->getKey(), 'row_no' => $row->row_no,
                    'actual_amount' => Money::toTaka(($v['side'] === 'pay' ? -1 : 1) * (int) $v['amount_paisa']),
                    'book_amount' => Money::toTaka((int) $v['book_paisa']),
                ],
            ];
        }

        if ($lines === []) {
            throw new VoucherException('nothing_to_post', __('opening_balances.errors.nothing_to_post'));
        }

        return ['created' => ['vouchers' => PartiesKind::vouchers($business, $import, $lines, $userId)], 'records' => $records];
    }

    /** Active accounts by code, template code and names, normalized. @return array<string, Account> */
    private function accountLookup(Business $business): array
    {
        $out = [];
        $accounts = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('status', Account::ACTIVE)->orderBy('code')->get();

        foreach (['code', 'template_code', 'name_bn', 'name_en'] as $column) {
            foreach ($accounts as $account) {
                $key = self::normal((string) $account->{$column});
                if ($key !== '' && ! isset($out[$key])) {
                    $out[$key] = $account;
                }
            }
        }

        return $out;
    }
}
