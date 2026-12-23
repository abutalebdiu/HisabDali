<?php

namespace App\Modules\StaffFunds\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\StaffFunds\Support\FundSettings;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/** M79.10 What the vouchers of tax, provident fund and gratuity share: lines on one account of the funds, most of them with a party. Added by hand (batch 26). */
abstract class FundType extends BaseVoucherType
{
    /** Key in FundSettings accounts: tax, pf or gratuity. */
    abstract protected function fund(): string;

    /** Does money go out of an account? */
    protected function pays(): bool
    {
        return false;
    }

    /** Pay, tax and funds of people: the change log does not say how much. */
    public function auditsSum(): bool
    {
        return false;
    }

    public function auditPrefix(): string
    {
        return 'hr.fund.'.$this->key();
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 498]] + ($this->pays() ? [VoucherLine::PAYMENT => [1, 1]] : []));
        $this->requirePositive($lines);
        $code = self::code($this->fund());

        foreach ($this->ofKind($lines, VoucherLine::ACCOUNT) as $line) {
            if ($this->account($voucher, $line->account_id)->code !== $code || ($this->fund() !== 'tax' && $line->party_id === null)) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }
        }

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $this->paymentAccount($voucher, $line->account_id);

            if ((int) $line->amount_paisa !== (int) $this->ofKind($lines, VoucherLine::ACCOUNT)->sum('amount_paisa')) {
                throw new VoucherException('amount_required', __('vouchers.errors.amount_required'));
            }
        }
    }

    /** One line for each party on the fund's account. @return list<array<string, mixed>> */
    protected function fundRows(Collection $lines, string $side): array
    {
        return $this->ofKind($lines, VoucherLine::ACCOUNT)->map(fn (VoucherLine $l) => ['account' => $l->account_id, $side => (int) $l->amount_paisa, 'party_id' => $l->party_id])->all();
    }

    /** The account of a cost; older books may not have it yet. */
    protected static function cost(Voucher $voucher, string $account): string
    {
        return (string) SystemAccounts::ensure((string) $voucher->business_id, self::code($account))->getKey();
    }

    protected static function code(string $account): string
    {
        return (string) FundSettings::get('accounts')[$account];
    }
}
