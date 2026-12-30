<?php

namespace App\Modules\LivestockBooks\Support\Types;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Support\LivestockBooksSettings;
use App\Modules\LivestockBooks\Support\Shares;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * LS · livestock_sale (livestock_sale.v1, M30.02): animals, birds, fish (4985)
 * or milk, eggs and other produce (4986) sold.
 *
 *   Dr payment account                     what came at once
 *   Dr commission (animal or group, batch) what the arat kept back: a payment line on that heading, marked meta.kept
 *   Dr carriage (animal or group, batch)   ice, labour, toll and carriage the arat took off (batch 47): the same on that heading
 *   Dr 1100 (customer)                     the rest
 *   Cr 4985 or 4986 (animal or group, batch)   the whole price
 *   Dr carriage, commission (animal or group, batch) / Cr payment account   carriage, toll and broker paid by oneself (charge lines)
 *
 * [To confirm with the accountant, G4.] Added by hand (batch 25).
 */
final class LivestockSaleType extends LivestockType
{
    public function key(): string
    {
        return 'livestock_sale';
    }

    protected function accountCodes(): array
    {
        return [LivestockBooksSettings::SOLD, LivestockBooksSettings::PRODUCE];
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, Shares::MOST], VoucherLine::PAYMENT => [0, 2 + count(LivestockTrade::KEPT)], VoucherLine::CHARGE => [0, Shares::MOST]]);
        $this->common($voucher, $lines);
        $business = null;

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            if (! $this->isKept($line)) {
                $this->paymentAccount($voucher, $line->account_id);

                continue;
            }

            $business ??= Business::query()->findOrFail($voucher->business_id);

            if (! in_array($this->account($voucher, $line->account_id)->code, [LivestockBooksSettings::account($business, 'commission'), LivestockBooksSettings::account($business, 'transport')], true)) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return [
            ...$this->paymentRows($lines->reject(fn ($l) => $this->isKept($l)), 'debit'),
            ...$this->ofKind($lines, VoucherLine::PAYMENT)->filter(fn ($l) => $this->isKept($l))
                ->map(fn ($l) => ['account' => $l->account_id, 'debit' => (int) $l->amount_paisa, 'party_id' => null, 'asset_id' => $voucher->asset_id, 'operation_id' => $voucher->operation_id])->values()->all(),
            $this->dueRow($voucher, LivestockBooksSettings::DUE_IN, 'debit'),
            ...$this->unitRows($voucher, $lines, 'credit'),
            ...$this->transportRows($voucher, $lines),
        ];
    }

    private function isKept(VoucherLine $line): bool
    {
        return (bool) data_get($line->meta, 'kept');
    }
}
