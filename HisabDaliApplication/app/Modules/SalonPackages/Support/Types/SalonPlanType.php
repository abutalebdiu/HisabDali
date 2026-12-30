<?php

namespace App\Modules\SalonPackages\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * M42.03 What the vouchers of packages and cards share: account lines on
 * their own few accounts, each with its side, money lines, and what is left
 * between the two sides stands on 1100 of the customer (who owes it, or
 * whose due becomes less). Everybody's name stands on 2160 and 1100. [To
 * confirm with the accountant, G4.] Yearly contracts of services go the same
 * way (ServicePlans, batch 48). Added by hand (batch 26).
 */
abstract class SalonPlanType extends BaseVoucherType
{
    /** 2160 what is owed in services, 4957 kept, 4958 fees of cards, 1100 the customer. */
    public const OWED = '2160';

    public const KEPT = '4957';

    public const FEES = '4958';

    public const DUE = '1100';

    /** @return array<string, string> account code => its side; the first one must be there */
    abstract protected function accounts(): array;

    /** Side of the money lines: debit (money in), credit (money out) or null (no money). */
    abstract protected function moneySide(): ?string;

    /** May a part stand on 1100? */
    abstract protected function dueSide(): ?string;

    public function auditPrefix(): string
    {
        return 'service.salon.'.$this->key();
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, count($this->accounts())], VoucherLine::PAYMENT => [0, $this->moneySide() === null ? 0 : 10]]);
        $this->requirePositive($lines);

        if ($voucher->party_id === null) {
            throw new VoucherException('salon_party', __('salon_packages.errors.voucher_party'));
        }

        $codes = [];

        foreach ($this->ofKind($lines, VoucherLine::ACCOUNT) as $line) {
            $code = (string) $this->account($voucher, $line->account_id)->code;

            if (($this->accounts()[$code] ?? null) !== $line->side || isset($codes[$code])) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }

            $codes[$code] = true;
        }

        if (! isset($codes[array_key_first($this->accounts())])) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $this->paymentAccount($voucher, $line->account_id);
        }

        $rest = $this->rest($lines);

        if ($rest !== 0 && ($rest > 0 ? 'credit' : 'debit') !== $this->dueSide()) {
            throw new VoucherException('salon_sides', __('salon_packages.errors.voucher_sides'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $rows = [];
        $codes = [];

        foreach ($lines as $line) {
            $side = $line->line_kind === VoucherLine::PAYMENT ? $this->moneySide() : $line->side;
            $code = $line->line_kind === VoucherLine::PAYMENT ? '' : ($codes[$line->account_id] ??= (string) $this->account($voucher, $line->account_id)->code);
            $rows[] = ['account' => $line->account_id, $side => (int) $line->amount_paisa, 'party_id' => in_array($code, [self::OWED, self::DUE], true) ? $voucher->party_id : null, 'asset_id' => null, 'operation_id' => null];
        }

        if (($rest = $this->rest($lines)) !== 0) {
            $rows[] = ['account' => self::DUE, $rest > 0 ? 'credit' : 'debit' => abs($rest), 'party_id' => $voucher->party_id, 'asset_id' => null, 'operation_id' => null];
        }

        return $rows;
    }

    /** Debits less credits of the lines that are written. */
    private function rest(Collection $lines): int
    {
        return (int) $lines->sum(fn (VoucherLine $l) => (($l->line_kind === VoucherLine::PAYMENT ? $this->moneySide() : $l->side) === 'debit' ? 1 : -1) * (int) $l->amount_paisa);
    }
}
