<?php

namespace App\Modules\CityBus\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\CityBus\Support\BusSettings;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * BD · bus_day (bus_day.v1, M40.03): the day of a city bus in one voucher.
 * Every line is an account line with its side:
 *
 *   Dr cost headings (vehicle)      what was paid out of the day's cash
 *   Dr money account                what was handed over
 *   Dr 1100 (conductor)             what did not add up, or
 *   Dr 4960 (vehicle)               the same, let off
 *   Cr 4953 (vehicle)               the tickets, and what came above them
 *   Cr 1100 (conductor)             more than expected, set against his account; or costs he paid himself
 *   Cr money account                costs above the tickets, paid by the business
 *
 * The total is the debit side; only what went on the conductor's account
 * counts as unpaid (paidOf). [To confirm with the accountant, G4.] Added by
 * hand (batch 26).
 */
final class BusDayType extends BaseVoucherType
{
    public function key(): string
    {
        return 'bus_day';
    }

    public function subtotalMode(): string
    {
        return 'debit_side';
    }

    public function auditPrefix(): string
    {
        return 'transport.city_bus.day';
    }

    /** Hook of the engine: what of the total is not owed by the conductor. */
    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        $due = $this->due($voucher, $lines);

        return (int) $lines->where('side', 'debit')->reject(fn (VoucherLine $l) => (string) $l->account_id === $due)->sum('amount_paisa');
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [2, 20]]);
        $this->requirePositive($lines);

        if ($voucher->asset_id === null || ! $lines->every(fn (VoucherLine $l) => in_array($l->side, ['debit', 'credit'], true))) {
            throw new VoucherException('bus_day', __('city_bus.errors.voucher'));
        }

        foreach ($lines as $line) {
            $account = $this->account($voucher, $line->account_id);
            $debit = $line->side === 'debit';
            $fits = match (true) {
                $account->code === BusSettings::DUE => $line->party_id !== null,
                $account->code === BusSettings::INCOME => ! $debit,
                $account->code === BusSettings::LET_OFF => $debit,
                (bool) $account->is_payment_account => $account->isActive(),
                default => $debit && $account->account_type === 'expense',
            };

            $fits || throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }

        if ((int) $lines->where('side', 'debit')->sum('amount_paisa') !== (int) $lines->where('side', 'credit')->sum('amount_paisa')) {
            throw new VoucherException('bus_day', __('city_bus.errors.voucher'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn (VoucherLine $l) => ['account' => $l->account_id, $l->side => (int) $l->amount_paisa, 'party_id' => $l->party_id, 'asset_id' => $l->asset_id, 'operation_id' => null, 'description' => $l->description])->values()->all();
    }

    private function due(Voucher $voucher, Collection $lines): string
    {
        return (string) $lines->map(fn (VoucherLine $l) => $this->account($voucher, $l->account_id))->firstWhere('code', BusSettings::DUE)?->getKey();
    }
}
