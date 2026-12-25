<?php

namespace App\Modules\RentAdvances\Support;

use App\Models\Voucher;
use App\Modules\RentMoney\Support\RentBooks;
use App\Modules\RentTerms\Support\Agreements;
use App\Modules\Tenants\Models\RentTenancy;
use Carbon\CarbonImmutable;

/**
 * M55.05 The part of the advance that goes into the rent of a month, as many
 * shops agree it ("৳2,000 a month from the advance"). It only works it out;
 * the page of the month offers it and RentEntries::setOff() writes it. Added
 * by hand (batch 34).
 */
final class MonthlySetOff
{
    /** Paisa for a month (Y-m), never more than is held; 0 when nothing was agreed or this month has its entry already. */
    public static function due(RentTenancy $tenancy, string $month): int
    {
        $last = CarbonImmutable::parse($month.'-01')->endOfMonth()->toDateString();
        $agreement = Agreements::on($tenancy, min($last, $tenancy->until_on?->toDateString() ?? $last));
        $sum = (int) ($agreement?->content()['set_off'] ?? 0);

        if ($sum === 0) {
            return 0;
        }

        // The month an entry was written for (meta), else the month of its day.
        $done = (int) Voucher::query()->withoutGlobalScope('business')->where('business_id', $tenancy->business_id)->where('voucher_type', 'rent_set_off')->where('status', Voucher::POSTED)->where('party_id', $tenancy->party_id)->where('asset_id', $tenancy->unit_id)
            ->where(fn ($q) => $q->where('meta->month', $month)->orWhere(fn ($q) => $q->whereNull('meta->month')->whereBetween('voucher_date', [$month.'-01', $last])))->sum('total_paisa');

        return (int) max(0, min($sum - $done, RentBooks::advance($tenancy)));
    }
}
