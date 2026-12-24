<?php

namespace App\Modules\MosquePublic\Support;

use App\Models\Business;
use App\Modules\MosquePublic\Models\MosquePublicAccount;
use App\Modules\QrCodes\Models\QrCode;
use App\Modules\QrCodes\Support\QrCodes;
use App\Modules\QrCodes\Support\QrFields;
use App\Modules\QrCodes\Support\QrPage;
use Illuminate\Support\Collection;

/**
 * M48.06 When strangers may see the accounts of a mosque: the QR code of the
 * business is on and not stopped, M35 and M48 are on, the business is open,
 * and the owner switched on "মাসের হিসাব" (QrFields::MOSQUE_ACCOUNTS, off at the
 * start). Added by hand (batch 30).
 */
final class PublicPage
{
    /** Is there such a switch for this business at all? */
    public static function offered(?Business $business): bool
    {
        return $business !== null && in_array('M48', $business->enabledModules(), true);
    }

    /** The mosque behind an open code, or null when nothing may be shown. */
    public static function mosque(QrCode $code): ?Business
    {
        if ($code->kind !== QrCode::BUSINESS || QrPage::why($code) !== null || ! (QrFields::of($code)[QrFields::MOSQUE_ACCOUNTS] ?? false)) {
            return null;
        }

        $business = Business::query()->find($code->business_id);

        return self::offered($business) ? $business : null;
    }

    /** The code of the business that leads to the accounts, or null: none, switched off, or without the accounts. */
    public static function code(Business $business): ?QrCode
    {
        $code = self::current($business);

        return $code !== null && self::mosque($code) !== null ? $code : null;
    }

    /** The code of the business, also a switched off one. */
    public static function current(Business $business): ?QrCode
    {
        return QrCodes::current((string) $business->getKey(), QrCode::BUSINESS, (string) $business->getKey());
    }

    /** Published months, the newest first: the last one and those before it. @return Collection<int, MosquePublicAccount> */
    public static function months(Business $business): Collection
    {
        return PublicAccounts::query($business)->where('state', MosquePublicAccount::PUBLISHED)->orderByDesc('month')
            ->limit(1 + (int) config('hisabdali.mosque_public.earlier_months', 12))->get(['id', 'business_id', 'month', 'state', 'version', 'published_at']);
    }

    public static function find(Business $business, string $ym): ?MosquePublicAccount
    {
        return PublicAccounts::query($business)->where('state', MosquePublicAccount::PUBLISHED)->where('month', Months::first($ym))->first();
    }

    /** "নভেম্বর ২০২৬" for the row on the QR page; null while nothing is published. */
    public static function newest(Business $business): ?string
    {
        $month = PublicAccounts::query($business)->where('state', MosquePublicAccount::PUBLISHED)->max('month');

        return $month === null ? null : Months::label(substr((string) $month, 0, 7));
    }
}
