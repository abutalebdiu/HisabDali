<?php

namespace App\Modules\FreeTeam\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\FreeTeam\Support\Team;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/** FE · free_team_pay (free_team_pay.v1, M47.04): money given to one of the team: Dr 2020 or 2010 (the person) / Cr cash, bank or wallet. [To confirm with the accountant.] Added by hand (batch 29). */
final class FreeTeamPayType extends BaseVoucherType
{
    public function key(): string
    {
        return 'free_team_pay';
    }

    public function auditPrefix(): string
    {
        return 'service.freelance.team.'.$this->key();
    }

    /** What somebody earns stays out of the change log (Vouchers::create). */
    public function auditsSum(): bool
    {
        return false;
    }

    public function subtotalMode(): string
    {
        return 'debit_side';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);
        [$owed, $money] = [$this->ofKind($lines, VoucherLine::ACCOUNT)->first(), $this->ofKind($lines, VoucherLine::PAYMENT)->first()];
        $this->paymentAccount($voucher, $money->account_id);

        if ($voucher->party_id === null || $owed->side !== 'debit' || (int) $owed->amount_paisa !== (int) $money->amount_paisa) {
            throw new VoucherException('free_team_parts', __('free_team.errors.voucher_parts'));
        }

        if (! in_array((string) $this->account($voucher, $owed->account_id)->code, Team::OWED, true)) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn (VoucherLine $line) => $line->line_kind === VoucherLine::PAYMENT
            ? ['account' => $line->account_id, 'credit' => (int) $line->amount_paisa, 'party_id' => null, 'operation_id' => null, 'asset_id' => null]
            : ['account' => $line->account_id, 'debit' => (int) $line->amount_paisa, 'party_id' => $voucher->party_id, 'operation_id' => null, 'asset_id' => null, 'description' => $line->description])->values()->all();
    }
}
