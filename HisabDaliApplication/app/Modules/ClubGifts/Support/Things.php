<?php

namespace App\Modules\ClubGifts\Support;

use App\Models\Business;
use App\Modules\ClubGifts\Models\ClubThing;
use App\Modules\ClubPeople\Support\ClubException;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityWorks\Support\Works;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M51.02 The only writer of gifts to a club that are not money. They stand in
 * a list of their own and in no account. Goods from abroad count as a foreign
 * donation too (Act of 2016), so they are refused while Support\Foreign is
 * shut and need the same papers when it is open. Added by hand (batch 31).
 */
final class Things
{
    /**
     * @param  array<string, mixed>  $data  who, party_id or name ...; got_on, what, how_much, worth_words, note, operation_id, hide_name, approval_no, approval_on, form_key
     *
     * @throws ClubException|CommunityException
     */
    public static function take(Business $business, array $data, string $userId): ClubThing
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['club.things:'.$business->getKey()]);
            $rows = fn () => ClubThing::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());

            if (($data['form_key'] ?? null) !== null && ($done = $rows()->where('form_key', $data['form_key'])->first()) !== null) {
                return $done;
            }

            // Without a name nobody has to stand behind it here: there is no voucher that wants a giver.
            $party = match ($data['who'] ?? 'known') {
                'nameless' => null,
                'new' => People::add($business, People::DONOR, array_intersect_key($data, array_flip(['name', 'mobile', 'village', 'same', 'again'])), $userId),
                default => Gifts::known($business, (string) ($data['party_id'] ?? '')) ?? throw new ClubException('who', [], 'party_id'),
            };
            $project = blank($data['operation_id'] ?? null) ? null : (string) $data['operation_id'];
            $project === null || Works::takes($business, Works::PROGRAM, $project) || throw new ClubException('project', [], 'operation_id');
            $foreign = [];

            if ($party !== null && Foreign::isFrom($party)) {
                Foreign::open($business) || throw new ClubException('local', ['name' => (string) $party->name, 'why' => Foreign::why($business)], 'party_id', 'club_foreign');
                Foreign::goods($business, $party, ['project' => $project, 'day' => (string) $data['got_on'], 'approval_no' => $data['approval_no'] ?? null, 'approval_on' => $data['approval_on'] ?? null]);
                $foreign = Foreign::columns($party, $data['approval_no'], $data['approval_on']);
            }

            $thing = new ClubThing;
            $thing->forceFill(array_intersect_key($data, array_flip(['got_on', 'what', 'how_much', 'worth_words', 'note', 'form_key'])) + $foreign + [
                'business_id' => $business->getKey(), 'number' => 1 + (int) $rows()->max('number'), 'party_id' => $party?->getKey(), 'operation_id' => $project, 'hide_name' => $party === null || ($data['hide_name'] ?? false), 'created_by' => $userId,
            ])->save();
            Audit::record('community.club.thing.created', $thing, summary: __('club_gifts.audit.thing', ['number' => $thing->label()], 'bn'), business: $business);

            return $thing;
        });
    }

    /** Written by mistake: it stays in the list, struck out, with the reason. @throws ClubException cancelled */
    public static function cancel(ClubThing $thing, string $reason): void
    {
        DB::transaction(function () use ($thing, $reason) {
            $row = ClubThing::query()->withoutGlobalScope('business')->whereKey($thing->getKey())->lockForUpdate()->firstOrFail();
            $row->cancelled_at === null || throw new ClubException('cancelled', [], 'reason');
            $row->forceFill(['cancelled_at' => now(), 'cancel_reason' => $reason])->save();
            Audit::record('community.club.thing.cancelled', $row, summary: __('club_gifts.audit.thing_cancelled', ['number' => $row->label()], 'bn'), business: (string) $row->business_id);
        });
    }
}
