<?php

namespace App\Modules\RepairSms\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Repairs\Models\RepairTicket;
use App\Modules\RepairSms\Models\RepairMessage;
use Illuminate\Support\Facades\DB;

/** M63.03 What people do with the list of the day: "told", "no need" and the way back on the same day; old rows go. With ReadySms the only writer of repair_messages. Added by hand (batch 38). */
final class Told
{
    /** @throws SmsException gone (not in the list any more, or somebody was quicker) */
    public static function mark(Business $business, string $ticketId, string $kind, string $state, ?User $by): void
    {
        $item = in_array($state, [RepairMessage::TOLD, RepairMessage::LEFT], true) ? Waiting::of($business)->first(fn (WaitingItem $i) => (string) $i->ticket->getKey() === $ticketId && $i->kind === $kind) : null;

        if ($item === null) {
            throw new SmsException('gone');
        }

        $done = DB::transaction(function () use ($business, $item, $state, $by) {
            $row = Waiting::rows($business)->where('ticket_id', $item->ticket->getKey())->where('kind', $item->kind)->lockForUpdate()->first();

            if ($row === null) {
                return self::take($business, $item->ticket, $item->kind, $state, $by);
            }

            // The SMS did not go out and somebody called instead.
            return $row->state === RepairMessage::FAILED && $row->forceFill(['state' => $state, 'day' => ReadySettings::today(), 'created_by' => $by?->getKey()])->save();
        });

        if (! $done) {
            throw new SmsException('gone');
        }
    }

    /** Pressed by mistake: back into the list, on the same day. An SMS that went out stays. */
    public static function undo(RepairMessage $row): bool
    {
        $mine = fn () => RepairMessage::query()->withoutGlobalScope('business')->whereKey($row->getKey())->whereIn('state', [RepairMessage::TOLD, RepairMessage::LEFT])->where('day', ReadySettings::today());

        // An SMS was tried before the call and may have gone out after all: the customer is back in the list for a call, never for a second SMS.
        return $mine()->whereNotNull('reason')->update(['state' => RepairMessage::FAILED, 'updated_at' => now()]) === 1 || $mine()->delete() === 1;
    }

    /** Writes the row; false when the same thing was written already. */
    public static function take(Business $business, RepairTicket $ticket, string $kind, string $state, ?User $by = null): bool
    {
        return DB::table('repair_messages')->insertOrIgnore([
            'id' => (new RepairMessage)->newUniqueId(), 'business_id' => $business->getKey(), 'ticket_id' => $ticket->getKey(), 'party_id' => $ticket->party_id, 'kind' => $kind,
            'day' => ReadySettings::today(), 'state' => $state, 'created_by' => $by?->getKey(), 'created_at' => now(), 'updated_at' => now(),
        ]) === 1;
    }

    /** Every night: who was told a year ago is nobody's business any more; of tickets that still wait it stays. */
    public static function purge(): int
    {
        return \App\Support\Privacy\Retention::free(DB::table('repair_messages'), 'mobile_numbers', 'business_id')->where('day', '<', ReadySettings::now()->subMonths((int) ReadySettings::get('keep_months'))->toDateString())
            ->whereNotIn('ticket_id', DB::table('repair_tickets')->where('state', RepairTicket::READY)->select('id'))->delete();
    }

    /** The owner deletes the account: nobody is told anything from the closed businesses. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->select('id');
        DB::table('repair_messages')->whereIn('business_id', $closed)->delete();
        DB::table('repair_consents')->whereIn('business_id', $closed)->delete();
    }
}
