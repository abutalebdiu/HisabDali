<?php

namespace App\Modules\RentMoney\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * M55 What every entry with a tenant shares: the tenant (party) and the unit
 * (asset) stand on the voucher and on each line of the ledger that is about
 * them, and the log names no sum. Written by Support\RentEntries only. Added
 * by hand (batch 34).
 */
abstract class RentType extends BaseVoucherType
{
    /** Owed by the tenant. */
    public const DUE = '1100';

    /** The advance: owed back to the tenant, never income. */
    public const ADVANCE = '2140';

    public const RENT = '4050';

    public const BILLS = '4992';

    public const LET_OFF = '5950';

    /** The other side of what stood before HisabDali. */
    public const BEFORE = '3030';

    public function auditPrefix(): string
    {
        return 'home.rent.'.substr($this->key(), 5);
    }

    public function auditsSum(): bool
    {
        return false;
    }

    protected function requireTenant(Voucher $voucher): void
    {
        if ($voucher->party_id === null || $voucher->asset_id === null) {
            throw new VoucherException('rent_tenant', __('rent_money.errors.tenant_missing'));
        }
    }

    /** One payment line: cash, bank or wallet. */
    protected function requireMoney(Voucher $voucher, Collection $lines): void
    {
        $this->requireTenant($voucher);
        $this->requireKinds($lines, [VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);
        $this->paymentAccount($voucher, $lines->first()->account_id);
    }

    /** One line on an account of these codes. @param list<string> $codes */
    protected function requireLines(Voucher $voucher, Collection $lines, array $codes, int $most = 1): void
    {
        $this->requireTenant($voucher);
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, $most]]);
        $this->requirePositive($lines);

        foreach ($lines as $line) {
            in_array((string) $this->account($voucher, $line->account_id)->code, $codes, true) || throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
    }

    /** A line of the ledger with the tenant and the unit on it. @return array<string, mixed> */
    protected function own(Voucher $voucher, string $account, string $side, int $paisa, ?string $words = null, ?string $unit = null): array
    {
        return ['account' => $account, $side => $paisa, 'party_id' => $voucher->party_id, 'asset_id' => $unit ?? $voucher->asset_id, 'description' => $words];
    }

    /** The money itself belongs to nobody and no unit. @return array<string, mixed> */
    protected function money(string $account, string $side, int $paisa): array
    {
        return ['account' => $account, $side => $paisa, 'party_id' => null];
    }
}
