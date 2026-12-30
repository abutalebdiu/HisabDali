<?php

namespace App\Modules\GarageReminders\Support;

use App\Models\Business;
use App\Modules\GarageReminders\Models\GarageConsent;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M84.05 May this customer be sent an SMS that the vehicle is ready or that a
 * service comes: asked once at the job, kept with the day and who asked.
 * Without a yes no SMS goes; parties.sms_opt_out counts as well. The only
 * writer of garage_consents, the way of RepairSms and VetVaccines (each asks
 * for its own SMS, so a yes to one is no yes to another). Added by hand
 * (batch 47).
 */
final class Consents
{
    /** @param list<string> $partyIds @return array<string, bool> by party, only those who were asked */
    public static function among(Business $business, array $partyIds): array
    {
        return $partyIds === [] ? [] : GarageConsent::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('party_id', $partyIds)->toBase()->pluck('agreed', 'party_id')->map(fn ($v) => (bool) $v)->all();
    }

    /** True yes, false said no, null never asked. */
    public static function of(Business $business, ?string $partyId): ?bool
    {
        return $partyId === null ? null : (self::among($business, [$partyId])[$partyId] ?? null);
    }

    public static function set(Business $business, string $partyId, bool $yes, string $userId): Party
    {
        return DB::transaction(function () use ($business, $partyId, $yes, $userId) {
            $party = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->lockForUpdate()->findOrFail($partyId);
            $row = GarageConsent::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $partyId)->first() ?? new GarageConsent;

            // The day of the first yes stays.
            if (! $row->exists || $row->agreed !== $yes) {
                $row->forceFill(['business_id' => $business->getKey(), 'party_id' => $partyId, 'agreed' => $yes, 'asked_at' => now(), 'asked_by' => $userId])->save();
                Audit::record('service.garage.sms.consent', $party, summary: (string) __('garage_sms.audit.'.($yes ? 'yes' : 'no'), ['name' => $party->name], 'bn'), business: $business);
            }

            return $party;
        });
    }

    /** Worth asking: only while the garage sends SMS. */
    public static function worthAsking(Business $business): bool
    {
        return SmsRules::on($business);
    }
}
