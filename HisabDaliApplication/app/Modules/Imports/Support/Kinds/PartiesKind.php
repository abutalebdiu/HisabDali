<?php

namespace App\Modules\Imports\Support\Kinds;

use App\Models\Account;
use App\Models\Business;
use App\Models\VoucherLine;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Support\ImportSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;

/**
 * M26.10 Parties with old dues (kind parties_opening_dues, §7.10 table):
 *
 *  - name: BR-TXT-06 (FieldRules::personName);
 *  - mobile: empty, or BR-TXT-04; not the mobile of another active party
 *    of the business (parties.mobile_taken) or of another row (both rows:
 *    core.validation.unique). A number Excel saved without its leading 0
 *    (1712345678) gets it back;
 *  - role: customer, supplier, worker, landlord, lender or borrower, by
 *    key or Bangla/English name (and imports.role_words); only a role the
 *    business offers (Party::offeredRoles, M10.04);
 *  - due: money 0.00 and up (empty = 0); side: পাবো / দেবো (also debit /
 *    credit), needed when the due is above 0;
 *  - village (optional): short text.
 *
 * Every row makes a new party (no existing party is changed). A due above
 * 0 becomes one line of an opening_balance voucher (Vouchers::create, type
 * of M13.08) on the account of imports.party_accounts (1100 পাবো, 2010
 * দেবো; a worker 1110 / 2020) with the party, balanced on 3030; lines are
 * split over vouchers of at most vouchers.max_lines. The BN-09 opening
 * columns on the party row are left empty so the due is never counted twice.
 */
class PartiesKind extends ImportKind
{
    public function key(): string
    {
        return 'parties_opening_dues';
    }

    public function columns(): array
    {
        return ['name' => true, 'mobile' => false, 'role' => true, 'due' => true, 'side' => false, 'village' => false];
    }

    protected function textColumns(): array
    {
        return ['name', 'village'];
    }

    public function check(Business $business, Import $import, array $rows): array
    {
        $offered = Party::offeredRoles($business);
        $roles = $this->roleLookup();
        $taken = Party::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)
            ->whereNotNull('mobile')->pluck('name', 'mobile')->all();
        $accounts = $this->accounts($business);

        $out = [];
        $errors = [];
        $mobiles = [];

        foreach ($rows as $row) {
            $rowNo = $row['row_no'];
            $v = $this->cleanRow($row['values']);
            $mobile = $v['mobile'];
            $digits = (string) BanglaInput::digits(preg_replace('/[\s\-]+/u', '', $mobile) ?? $mobile);
            if (preg_match('/^1[3-9]\d{8}$/', $digits)) {
                $mobile = '0'.$digits; // a number cell lost its leading 0
            }
            $mobile = $mobile === '' ? null : (string) BanglaInput::mobile($mobile);
            $due = $v['due'] === '' ? '0' : $this->number($v['due']);

            $data = ['name' => $v['name'], 'mobile' => $mobile, 'role' => $v['role'], 'due' => $due, 'side' => $v['side'], 'village' => $v['village'] === '' ? null : $v['village']];

            $errors[$rowNo] = $this->validate($data, [
                'name' => ['required', ...FieldRules::personName()],
                'mobile' => ['nullable', ...FieldRules::mobile()],
                'role' => ['required', 'string'],
                'due' => ['required', ...FieldRules::moneyOrZero()],
                'village' => ['nullable', ...FieldRules::shortText(100)],
            ]);

            $role = $v['role'] === '' ? null : ($roles[self::normal($v['role'])] ?? null);
            if ($v['role'] !== '' && $role === null) {
                $errors[$rowNo][] = $this->error('role', __('imports.errors.role_unknown', ['role' => $v['role']]));
            } elseif ($role !== null && ! in_array($role, $offered, true)) {
                $errors[$rowNo][] = $this->error('role', __('imports.errors.role_off', ['role' => __('parties.roles.'.$role)]));
            }

            $paisa = is_numeric($due) && preg_match('/^\d{1,12}(\.\d{1,2})?$/', $due) ? Money::toPaisa($due) : 0;
            $side = $this->side($v['side']);

            if ($v['side'] !== '' && $side === null) {
                $errors[$rowNo][] = $this->error('side', __('imports.errors.side_unknown'));
            } elseif ($side === null && $paisa > 0) {
                $errors[$rowNo][] = $this->error('side', __('parties.side_needed'));
            }

            $accountId = null;
            if ($paisa > 0 && $side !== null && $role !== null) {
                $code = $this->accountCode($role, $side);
                $accountId = $accounts[$code] ?? null;
                if ($accountId === null) {
                    $errors[$rowNo][] = $this->error('due', __('imports.errors.no_account', ['code' => $code]));
                }
            }

            $mobiles[$rowNo] = $mobile;
            if ($mobile !== null && isset($taken[$mobile])) {
                $errors[$rowNo][] = $this->error('mobile', __('parties.mobile_taken_by', ['name' => $taken[$mobile]]));
            }

            $note = $paisa > 0 && $side !== null ? __('imports.notes.due', ['side' => __('parties.'.$side), 'amount' => Money::show($paisa)]) : null;

            $out[$rowNo] = [
                'result' => 'create',
                'values' => [
                    'name' => $data['name'], 'mobile' => $mobile, 'role' => $role, 'due_paisa' => $paisa,
                    'side' => $side, 'village' => $data['village'], 'account_id' => $accountId,
                ],
                'note' => $note,
            ];
        }

        $this->duplicates($mobiles, 'mobile', $errors);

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
        $created = ['parties' => [], 'vouchers' => []];
        $records = [];
        $lines = [];

        foreach ($rows as $row) {
            $v = $row->values;
            $party = new Party;
            $party->forceFill([
                'business_id' => $business->getKey(),
                'name' => $v['name'],
                'mobile' => $v['mobile'] ?? null,
                'village' => $v['village'] ?? null,
                'status' => Party::ACTIVE,
            ])->save();
            $party->roles()->create(['role_key' => $v['role']]);

            $created['parties'][] = $party->getKey();
            $records[$row->row_no] = ['party', $party->getKey()];

            if ((int) ($v['due_paisa'] ?? 0) > 0) {
                $lines[] = [
                    'line_kind' => VoucherLine::ACCOUNT,
                    'account_id' => $v['account_id'],
                    'party_id' => $party->getKey(),
                    'side' => $v['side'] === 'pay' ? 'credit' : 'debit',
                    'amount_paisa' => (int) $v['due_paisa'],
                    'description' => mb_substr(__('imports.line_note', ['row' => Display::number($row->row_no)], 'bn'), 0, 200),
                    'meta' => ['import_id' => $import->getKey(), 'row_no' => $row->row_no],
                ];
            }
        }

        $created['vouchers'] = $this->vouchers($business, $import, $lines, $userId);

        return ['created' => $created, 'records' => $records];
    }

    /**
     * Opening vouchers for the lines, split by vouchers.max_lines.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<string>
     */
    public static function vouchers(Business $business, Import $import, array $lines, ?string $userId): array
    {
        $ids = [];
        $size = max(1, (int) VoucherSettings::get('max_lines'));
        $chunks = array_chunk($lines, $size);

        foreach ($chunks as $i => $chunk) {
            $voucher = Vouchers::create($business, 'opening_balance', [
                'voucher_date' => $import->opening_date->toDateString(),
                'notes' => mb_substr(__('imports.voucher_note', ['file' => $import->original_name, 'part' => Display::number($i + 1), 'parts' => Display::number(count($chunks))], 'bn'), 0, 500),
                'meta' => ['import_id' => $import->getKey()],
            ], $chunk, $userId, 'web');
            $ids[] = $voucher->getKey();
        }

        return $ids;
    }

    /** Account code of a due by role and side (imports.party_accounts). */
    private function accountCode(string $role, string $side): string
    {
        $map = (array) ImportSettings::get('party_accounts');

        return (string) (($map[$role] ?? [])[$side] ?? ($map['default'] ?? [])[$side] ?? '');
    }

    /** code => id of the active accounts of imports.party_accounts. @return array<string, string> */
    private function accounts(Business $business): array
    {
        $codes = [];
        foreach ((array) ImportSettings::get('party_accounts') as $sides) {
            foreach ((array) $sides as $code) {
                $codes[] = (string) $code;
            }
        }

        return Account::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->whereIn('code', array_unique($codes))->where('status', Account::ACTIVE)->pluck('id', 'code')->all();
    }

    /** Role words (key, Bangla and English names, imports.role_words) normalized → role key. @return array<string, string> */
    private function roleLookup(): array
    {
        $out = [];
        $extra = (array) ImportSettings::get('role_words');

        foreach (Party::ROLES as $role) {
            foreach ([$role, __('parties.roles.'.$role, [], 'bn'), __('parties.roles.'.$role, [], 'en'), ...((array) ($extra[$role] ?? []))] as $word) {
                $key = self::normal((string) $word);
                if ($key !== '' && ! isset($out[$key])) {
                    $out[$key] = $role;
                }
            }
        }

        return $out;
    }
}
