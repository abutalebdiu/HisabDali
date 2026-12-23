<?php

namespace App\Modules\TravelCosts\Support;

use App\Models\Voucher;
use App\Modules\TravelCosts\Models\TravelCost;
use App\Modules\TravelCosts\Models\TravelCostBack;
use App\Modules\TravelCosts\Models\TravelCostDone;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelPackages\Support\Groups;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;
use Illuminate\Support\Facades\Auth;

/**
 * M44.05 A voucher of the costs of a group that is reversed, from whatever
 * page. The rows read their state from it; here only the order is watched,
 * and afterwards the group is settled again. Added by hand (batch 28).
 */
final class CostKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if (! in_array($voucher->voucher_type, Costs::TYPES, true) || ! $voucher->isPosted()) {
            return;
        }

        if (($group = self::group($voucher)) !== null) {
            Groups::lock($group);
        }

        if ($voucher->voucher_type === 'travel_cost_done') {
            // Costs of a journey are only taken back with the journey itself.
            TravelCostDone::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->exists() && self::refuse('done_first');

            return;
        }

        if ($voucher->voucher_type === 'travel_cost') {
            $cost = TravelCost::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->with('backs.voucher')->first();
            $cost?->backs->contains(fn (TravelCostBack $b) => $b->stands()) && self::refuse('backs_first');

            return;
        }

        // Something that came back later was taken off what this one wrote as lost.
        $back = TravelCostBack::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->with('cost.voucher', 'cost.backs.voucher')->first();

        if ($back !== null && $back->cost->sums()['lost'] < $back->lost_paisa) {
            self::refuse('later_first');
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if (! in_array($voucher->voucher_type, ['travel_cost', 'travel_cost_back'], true) || ($group = self::group($voucher)) === null) {
            return;
        }

        $row = Groups::lock($group);
        // A cancelled group keeps nothing among the costs; what is open again waits on its page.
        $row->state === TravelGroup::CANCELLED || Costs::settle($row, (string) ($voucher->reversed_by ?? Auth::id()));
    }

    private static function group(Voucher $voucher): ?TravelGroup
    {
        return TravelGroup::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('operation_id', $voucher->operation_id)->first();
    }

    private static function refuse(string $reason): never
    {
        throw new VoucherException('travel_cost_'.$reason, (string) __('travel_costs.errors.'.$reason), ['field' => 'reason']);
    }
}
