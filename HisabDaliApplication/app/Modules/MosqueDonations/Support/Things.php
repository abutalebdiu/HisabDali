<?php

namespace App\Modules\MosqueDonations\Support;

use App\Models\Business;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\MosqueDonations\Models\MosqueThing;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M48.02 The only writer of gifts that are not money. They stand in a list of
 * their own and in no account; a thing that stays (a fan, a carpet) belongs
 * into the list of assets too. A school or madrasa (M73.05, batch 43) writes
 * here too: SchoolGifts\Controllers\SchoolThingController. Added by hand
 * (batch 30).
 */
final class Things
{
    /**
     * @param  array<string, mixed>  $data  who, party_id or name ...; got_on, what, how_much, worth_words, note, hide_name, form_key
     *
     * @throws DonationException|CommunityException
     */
    public static function take(Business $business, array $data, string $userId): MosqueThing
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['mosque.things:'.$business->getKey()]);
            $rows = fn () => MosqueThing::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());

            if (($data['form_key'] ?? null) !== null && ($done = $rows()->where('form_key', $data['form_key'])->first()) !== null) {
                return $done;
            }

            // Without a name nobody has to stand behind it here: there is no voucher that wants a giver.
            $party = ($data['who'] ?? null) === 'nameless' ? null : Donations::giver($business, $data, $userId);
            Donations::notAbroad($party);
            $thing = new MosqueThing;
            $thing->forceFill(array_intersect_key($data, array_flip(['got_on', 'what', 'how_much', 'worth_words', 'note', 'form_key'])) + [
                'business_id' => $business->getKey(), 'number' => 1 + (int) $rows()->max('number'), 'party_id' => $party?->getKey(), 'hide_name' => $party === null || ($data['hide_name'] ?? false), 'created_by' => $userId,
            ])->save();
            Audit::record(People::auditStart((string) $business->getKey()).'.thing.created', $thing, summary: __('mosque_donations.audit.thing', ['number' => $thing->label()], 'bn'), business: $business);

            return $thing;
        });
    }

    /** Written by mistake: it stays in the list, struck out, with the reason. @throws DonationException cancelled */
    public static function cancel(MosqueThing $thing, string $reason): void
    {
        DB::transaction(function () use ($thing, $reason) {
            $row = MosqueThing::query()->withoutGlobalScope('business')->whereKey($thing->getKey())->lockForUpdate()->firstOrFail();
            $row->cancelled_at === null || throw new DonationException('cancelled', [], 'reason');
            $row->forceFill(['cancelled_at' => now(), 'cancel_reason' => $reason])->save();
            Audit::record(People::auditStart((string) $row->business_id).'.thing.cancelled', $row, summary: __('mosque_donations.audit.thing_cancelled', ['number' => $row->label()], 'bn'), business: (string) $row->business_id);
        });
    }
}
