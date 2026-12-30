<?php

namespace App\Modules\RentBills\Support;

use App\Models\Business;
use App\Modules\RentMoney\Support\RentBooks;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Tenants\Models\RentTenancy;
use App\Modules\Tenants\Support\Tenancies;
use App\Support\Access\Access;

/**
 * M55.03 The common page for collecting dues knows no unit, so money taken
 * there lowers no rent bill. Whoever picks a tenant there is led to the page
 * of rents. Not when the person owes something without a unit (written on the
 * common pages): that is taken there as before. Added by hand (batch 51).
 */
final class RentDoor
{
    /** null = the common page may take it. url null = the reader may not take rent. @return array{url: ?string, text: string, link: array{url: string, text: string}|null}|null */
    public static function for(Business $business, ?string $partyId): ?array
    {
        if ($partyId === null || $partyId === '' || (string) $business->type !== 'landlord' || ! ModuleSwitch::on($business, 'M55')) {
            return null;
        }

        $accounts = RentDues::tenancies($business, array_map(fn ($unit) => RentBooks::key($partyId, (string) $unit), Tenancies::query($business)->where('party_id', $partyId)->pluck('unit_id')->all()));

        if ($accounts->isEmpty() || (RentDues::loose($business)[$partyId] ?? 0) > 0) {
            return null;
        }

        $url = null;

        if (Access::allows('home.rent.bill.view') && Access::allows('home.rent.bill.record')) {
            $now = $accounts->filter(fn (RentTenancy $t) => $t->isNow());
            // One unit: straight to its page; more: choose on the page of rents.
            $one = $accounts->count() === 1 ? $accounts->first() : ($now->count() === 1 && $accounts->every(fn (RentTenancy $t) => $t->isNow() || RentBooks::due($t) <= 0) ? $now->first() : null);
            $url = route('panel.rent_bills.take', $one === null ? [] : ['tenancy' => $one->getKey()]);
        }

        return ['url' => $url, 'text' => (string) __('rent_dues.door.text'), 'link' => $url === null ? null : ['url' => $url, 'text' => (string) __('rent_dues.door.link')]];
    }
}
