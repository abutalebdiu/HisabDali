<?php

namespace App\Modules\FreeTeam\Support;

use App\Models\Voucher;
use App\Modules\FreeTeam\Models\FreeTeamEarning;
use App\Modules\FreeTeam\Models\FreeTeamPayment;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M47.04 A voucher of the team taken back, from whatever page: the rows
 * follow their vouchers, so nothing has to be changed. Work goes back only
 * while the person was not paid for it: else more would have been given than
 * earned. Added by hand (batch 29).
 */
final class TeamKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        $row = self::rowOf($voucher);

        if ($row === null) {
            return;
        }

        $person = People::lock($row->person);

        if ($row instanceof FreeTeamEarning && Team::owedTo($person) < $row->amount_paisa) {
            throw new VoucherException('free_team_paid_first', __('free_team.errors.paid_first', ['name' => $person->name()]), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void {}

    public static function rowOf(Voucher $voucher): FreeTeamEarning|FreeTeamPayment|null
    {
        return match ($voucher->voucher_type) {
            'free_team' => FreeTeamEarning::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->with(['person.party', 'project'])->first(),
            'free_team_pay' => FreeTeamPayment::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->with(['person.party'])->first(),
            default => null,
        };
    }
}
