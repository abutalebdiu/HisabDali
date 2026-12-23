<?php

namespace App\Modules\FreeTeam\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\FreeTeam\Support\Team;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/** FT · free_team (free_team.v1, M47.04): work of the team or a subcontractor on a project: Dr 5976 (project) / Cr 2020 or 2010 (the person). [To confirm with the accountant.] Added by hand (batch 29). */
final class FreeTeamType extends BaseVoucherType
{
    public function key(): string
    {
        return 'free_team';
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

    /** Settled in itself: what the person is owed is read from the ledger. */
    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        return (int) $lines->where('side', 'debit')->sum('amount_paisa');
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [2, 2]]);
        $this->requirePositive($lines);
        [$cost, $owed] = [$lines->firstWhere('side', 'debit'), $lines->firstWhere('side', 'credit')];

        if ($cost === null || $owed === null || (int) $cost->amount_paisa !== (int) $owed->amount_paisa || $voucher->party_id === null || $voucher->operation_id === null) {
            throw new VoucherException('free_team_parts', __('free_team.errors.voucher_parts'));
        }

        if ((string) $this->account($voucher, $cost->account_id)->code !== Team::COST || ! in_array((string) $this->account($voucher, $owed->account_id)->code, Team::OWED, true)) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn (VoucherLine $line) => ['account' => $line->account_id, $line->side => (int) $line->amount_paisa, 'asset_id' => null, 'description' => $line->description,
            'party_id' => $line->side === 'credit' ? $voucher->party_id : null, 'operation_id' => $line->side === 'debit' ? $voucher->operation_id : null])->values()->all();
    }
}
