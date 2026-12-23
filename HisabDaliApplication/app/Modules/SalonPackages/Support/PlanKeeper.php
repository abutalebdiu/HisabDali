<?php

namespace App\Modules\SalonPackages\Support;

use App\Models\Voucher;
use App\Modules\SalonPackages\Models\SalonCardTerm;
use App\Modules\SalonPackages\Models\SalonPackage;
use App\Modules\SalonPackages\Models\SalonPackageLine;
use App\Modules\SalonPackages\Models\SalonPlanEvent;
use App\Modules\Vouchers\Support\VoucherException;

/**
 * M42.03 Vouchers of packages and cards that are reversed, from whatever
 * page: a sale only while nothing hangs on it, and money given back or taken
 * as income is in the package again. Called by SalonBillKeeper. Added by
 * hand (batch 26).
 */
final class PlanKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === 'salon_package') {
            $package = self::package($voucher, true);

            if ($package !== null && SalonPackageLine::query()->where('package_id', $package->getKey())->where(fn ($q) => $q->where('used', '>', 0)->orWhere('gone', '>', 0))->exists()) {
                self::refuse('package_used_already');
            }
        } elseif ($voucher->voucher_type === 'salon_card') {
            $term = SalonCardTerm::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->lockForUpdate()->first();

            if ($term !== null && ($term->state === SalonCardTerm::CANCELLED || Cards::wasUsed($term))) {
                self::refuse('card_used_already');
            }
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        match ($voucher->voucher_type) {
            'salon_package' => self::package($voucher)?->forceFill(['state' => SalonPackage::REVERSED])->save(),
            'salon_card' => ($term = SalonCardTerm::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first()) === null ? null : Cards::termUndone($term),
            'salon_package_back', 'salon_package_end' => ($event = self::event($voucher)) === null ? null : Packages::reopen($event),
            'salon_card_back' => ($event = self::event($voucher)) === null ? null : self::card($event),
            default => null,
        };
    }

    private static function card(SalonPlanEvent $event): void
    {
        try {
            Cards::reopen($event);
        } catch (PlanException $e) {
            throw new VoucherException('salon_card_other', $e->userMessage(), ['field' => 'reason']);
        }
    }

    private static function refuse(string $reason): never
    {
        throw new VoucherException('salon_'.$reason, __('salon_packages.errors.'.$reason), ['field' => 'reason']);
    }

    private static function package(Voucher $voucher, bool $lock = false): ?SalonPackage
    {
        return SalonPackage::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->when($lock, fn ($q) => $q->lockForUpdate())->first();
    }

    private static function event(Voucher $voucher): ?SalonPlanEvent
    {
        return SalonPlanEvent::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->whereNull('undone_at')->first();
    }
}
