<?php

namespace App\Modules\GearHires\Support;

use App\Models\Voucher;
use App\Modules\GearHires\Models\GearHire;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * M68.05 A paper of things lent is taken back, from whatever page: its bill
 * (the hire is out again and the deposit held again), money that was given
 * back or kept, a deposit that was settled (it is held again). Money or a
 * deposit that went back to the customer already cannot be taken off a second
 * time. Pattern EventMoney\Support\EventKeeper. Added by hand (batch 41).
 */
final class HireKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        // The hire first, as HireMoney does it.
        if (($hire = self::hire($voucher)) === null) {
            return;
        }

        $hire = Hires::lock($hire);

        if (in_array($voucher->voucher_type, ['collection', 'gear_deposit_back'], true)
            // As it is now, not as the page read it.
            && collect((array) Voucher::query()->withoutGlobalScope('business')->lockForUpdate()->find($voucher->getKey())?->metaValue('allocations', []))->contains(fn ($a) => ! empty($a['gear_done']))) {
            throw new VoucherException('hire_given_back', __('gear_hires.errors.given_back'), ['field' => 'reason']);
        }
        if ($voucher->voucher_type === 'gear_deposit' && HireMoney::figures($hire)['deposit'] < (int) $voucher->total_paisa) {
            throw new VoucherException('hire_deposit_used', __('gear_hires.errors.deposit_used'), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if (($hire = self::hire($voucher)) === null) {
            return;
        }

        if ($voucher->voucher_type === 'sale') {
            (string) $hire->voucher_id === (string) $voucher->getKey() && HireMoney::unbilled($hire, Auth::id() === null ? null : (string) Auth::id());

            return;
        }

        in_array($voucher->voucher_type, ['advance_back', 'income'], true) && self::free($voucher);
        HireMoney::settle(Hires::lock($hire));
    }

    /** The hire this paper belongs to, or null. */
    private static function hire(Voucher $voucher): ?GearHire
    {
        $of = fn () => GearHire::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id);

        return match ($voucher->voucher_type) {
            'sale', 'collection', 'advance_back', 'gear_deposit', 'gear_deposit_back' => Str::isUuid($id = $voucher->metaValue('gear_hire_id')) ? $of()->find($id) : null,
            'sale_return' => $voucher->ref_voucher_id === null ? null : $of()->where('voucher_id', $voucher->ref_voucher_id)->first(),
            'income' => $voucher->operation_id === null ? null : $of()->find($voucher->operation_id),
            default => null,
        };
    }

    /** Money that was set against this paper is free again. */
    private static function free(Voucher $voucher): void
    {
        $paid = Voucher::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('party_id', $voucher->party_id)->whereIn('voucher_type', ['collection', 'gear_deposit_back'])->where('status', Voucher::POSTED)
            ->whereRaw("meta->>'gear_hire_id' IS NOT NULL")->whereRaw("meta->'allocations' @> ?::jsonb", [json_encode([['voucher_id' => (string) $voucher->getKey()]])])->orderBy('id')->lockForUpdate()->get();

        foreach ($paid as $row) {
            $meta = (array) $row->meta;
            $meta['allocations'] = array_values(array_filter((array) $meta['allocations'], fn ($a) => (string) ($a['voucher_id'] ?? '') !== (string) $voucher->getKey()));
            $row->forceFill(['meta' => $meta])->save();
        }
    }
}
