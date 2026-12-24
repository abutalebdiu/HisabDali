<?php

namespace App\Modules\Meetings\Support;

use App\Models\Business;
use App\Modules\CommunityPeople\Support\CommunityAccess;
use Illuminate\Support\Facades\DB;

/** M49.06 Who said yes to SMS, where that is written down: members of an association (coop_members) and people of flats (flat_people). A mosque and a club keep no such word, so nobody there gets one. Added by hand (batch 31). */
final class SmsConsents
{
    private const TABLES = ['community.association' => 'coop_members', 'community.building' => 'flat_people'];

    /** Is the word of people kept at all in this business? */
    public static function kept(Business $business): bool
    {
        return isset(self::TABLES[CommunityAccess::start($business)]);
    }

    /** @param list<string> $ids @return array<string, true> party ids */
    public static function of(Business $business, array $ids): array
    {
        $table = self::TABLES[CommunityAccess::start($business)] ?? null;

        if ($table === null || $ids === []) {
            return [];
        }

        return DB::table($table)->where('business_id', $business->getKey())->whereIn('party_id', $ids)->where('sms_ok', true)
            ->when($table === 'flat_people', fn ($q) => $q->where(fn ($w) => $w->whereNull('until_on')->orWhere('until_on', '>=', MeetingSettings::today())))
            ->pluck('party_id')->mapWithKeys(fn ($id) => [(string) $id => true])->all();
    }
}
