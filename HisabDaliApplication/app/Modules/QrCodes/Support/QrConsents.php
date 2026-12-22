<?php

namespace App\Modules\QrCodes\Support;

use App\Models\Business;
use App\Modules\QrCodes\Models\QrConsent;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M35.03 The owner's agreement that the farm's name may be shown with its
 * crops: given once with the day, taken back at any time and gone from every
 * page at once, because each page asks here. Added by hand (batch 18).
 */
final class QrConsents
{
    public static function current(string $businessId): ?QrConsent
    {
        return QrConsent::withoutGlobalScope('business')->where('business_id', $businessId)->where('topic', QrFields::FARM_NAME)->whereNull('withdrawn_at')->first();
    }

    public static function agreed(string $businessId): bool
    {
        return self::current($businessId) !== null;
    }

    public static function give(Business $business, string $userId): QrConsent
    {
        return DB::transaction(function () use ($business, $userId) {
            // Two presses at once: one row.
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();

            if ($row = self::current((string) $business->getKey())) {
                return $row;
            }

            $row = new QrConsent;
            $row->forceFill(['business_id' => $business->getKey(), 'topic' => QrFields::FARM_NAME, 'given_by' => $userId, 'given_at' => now()])->save();
            Audit::record('core.qr.consent.given', $row, summary: __('qr_codes.audit.consent_given', ['business' => $business->name], 'bn'), business: $business);

            return $row;
        });
    }

    public static function withdraw(Business $business, string $userId): void
    {
        DB::transaction(function () use ($business, $userId) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $row = self::current((string) $business->getKey());

            if ($row === null) {
                return;
            }

            $row->forceFill(['withdrawn_by' => $userId, 'withdrawn_at' => now()])->save();
            Audit::record('core.qr.consent.withdrawn', $row, summary: __('qr_codes.audit.consent_withdrawn', ['business' => $business->name], 'bn'), business: $business);
        });
    }
}
