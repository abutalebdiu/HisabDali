<?php

namespace App\Modules\LaundrySms\Support;

use App\Models\Business;
use App\Modules\LaundrySms\Models\LaundryConsent;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M43.06 May this customer be sent an SMS that the clothes are ready: asked
 * once at the order (one tick, field name sms_ok), kept with the day and who
 * asked. Without a yes no SMS goes; parties.sms_opt_out counts as well. The
 * only writer of laundry_consents. Added by hand (batch 27).
 */
final class Consents
{
    /** true yes, false said no, null never asked. */
    public static function of(Business $business, ?string $partyId): ?bool
    {
        $agreed = $partyId === null ? null : LaundryConsent::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $partyId)->value('agreed');

        return $agreed === null ? null : (bool) $agreed;
    }

    public static function set(Business $business, string $partyId, bool $yes, string $userId): void
    {
        DB::transaction(function () use ($business, $partyId, $yes, $userId) {
            $party = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->lockForUpdate()->find($partyId) ?? throw new SmsException('party');
            $row = LaundryConsent::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $partyId)->first() ?? new LaundryConsent;

            // The day of the first yes stays.
            if ($row->exists && $row->agreed === $yes) {
                return;
            }

            $row->forceFill(['business_id' => $business->getKey(), 'party_id' => $party->getKey(), 'agreed' => $yes, 'asked_at' => now(), 'asked_by' => $userId])->save();
            Audit::record('service.laundry.sms.consent', $party, summary: __('laundry_sms.audit.'.($yes ? 'yes' : 'no'), ['name' => $party->name], 'bn'), business: $business);
        });
    }

    /** Who said yes, of these. @param list<string> $partyIds @return array<string, bool> by party, only those who were asked */
    public static function among(Business $business, array $partyIds): array
    {
        return $partyIds === [] ? [] : LaundryConsent::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('party_id', $partyIds)->toBase()->pluck('agreed', 'party_id')->map(fn ($v) => (bool) $v)->all();
    }

    /** Worth asking at the order: only while the laundry sends SMS. */
    public static function worthAsking(Business $business): bool
    {
        return (int) ReadySettings::of($business)['sms'] === 1;
    }
}
