<?php

namespace App\Modules\VetVaccines\Support;

use App\Models\Business;
use App\Modules\Parties\Models\Party;
use App\Modules\VetVaccines\Models\VetConsent;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M78.03 May this owner be sent an SMS before a vaccine day: kept with the
 * day and who asked. Without a yes no SMS goes; parties.sms_opt_out counts as
 * well. The only writer of vet_consents. Added by hand (batch 45).
 */
final class Consents
{
    /** @param list<string> $partyIds @return array<string, bool> by party, only those who were asked */
    public static function among(Business $business, array $partyIds): array
    {
        return $partyIds === [] ? [] : VetConsent::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('party_id', $partyIds)->toBase()->pluck('agreed', 'party_id')->map(fn ($v) => (bool) $v)->all();
    }

    /** True yes, false said no, null never asked. */
    public static function of(Business $business, string $partyId): ?bool
    {
        return self::among($business, [$partyId])[$partyId] ?? null;
    }

    public static function set(Business $business, string $partyId, bool $yes, string $userId): Party
    {
        return DB::transaction(function () use ($business, $partyId, $yes, $userId) {
            $party = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->lockForUpdate()->findOrFail($partyId);
            $row = VetConsent::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $partyId)->first() ?? new VetConsent;

            // The day of the first yes stays.
            if (! $row->exists || $row->agreed !== $yes) {
                $row->forceFill(['business_id' => $business->getKey(), 'party_id' => $partyId, 'agreed' => $yes, 'asked_at' => now(), 'asked_by' => $userId])->save();
                Audit::record('health.vet.sms.consent', $party, summary: (string) __('vet_sms.audit.'.($yes ? 'yes' : 'no'), ['name' => $party->name], 'bn'), business: $business);
            }

            return $party;
        });
    }
}
