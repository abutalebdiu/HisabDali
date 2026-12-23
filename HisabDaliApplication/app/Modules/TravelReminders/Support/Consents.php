<?php

namespace App\Modules\TravelReminders\Support;

use App\Models\Business;
use App\Modules\Parties\Models\Party;
use App\Modules\TravelReminders\Models\TravelConsent;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M44.06 May this customer be sent SMS about the journey: asked once at the
 * booking (one tick, field name sms_ok), kept with the day and who asked.
 * Without a yes no SMS goes; parties.sms_opt_out counts as well. The only
 * writer of travel_consents. Added by hand (batch 28).
 */
final class Consents
{
    /** true yes, false said no, null never asked. */
    public static function of(Business $business, ?string $partyId): ?bool
    {
        return $partyId === null ? null : self::among($business, [$partyId])[$partyId] ?? null;
    }

    public static function set(Business $business, string $partyId, bool $yes, string $userId): void
    {
        DB::transaction(function () use ($business, $partyId, $yes, $userId) {
            $party = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->lockForUpdate()->find($partyId) ?? throw new ReminderException('party');
            $row = TravelConsent::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $partyId)->first() ?? new TravelConsent;

            // The day of the first yes stays.
            if ($row->exists && $row->agreed === $yes) {
                return;
            }

            $row->forceFill(['business_id' => $business->getKey(), 'party_id' => $party->getKey(), 'agreed' => $yes, 'asked_at' => now(), 'asked_by' => $userId])->save();
            Audit::record('service.travel.reminder.consent', $party, summary: __('travel_reminders.audit.'.($yes ? 'yes' : 'no'), ['name' => $party->name], 'bn'), business: $business);
        });
    }

    /** What these said. @param list<string> $partyIds @return array<string, bool> by party, only those who were asked */
    public static function among(Business $business, array $partyIds): array
    {
        return $partyIds === [] ? [] : TravelConsent::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('party_id', $partyIds)->toBase()->pluck('agreed', 'party_id')->map(fn ($v) => (bool) $v)->all();
    }

    /** Worth asking at the booking: only while the agency sends SMS. */
    public static function worthAsking(Business $business): bool
    {
        return (int) ReminderSettings::of($business)['sms'] === 1;
    }
}
