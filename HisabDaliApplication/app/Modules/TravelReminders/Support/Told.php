<?php

namespace App\Modules\TravelReminders\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\TravelReminders\Models\TravelMessage;
use Illuminate\Support\Facades\DB;

/** M44.06 What people do with the list: "told", "no need" and the way back on the same day; old rows go. With TellSms the only writer of travel_messages. Added by hand (batch 28). */
final class Told
{
    /** @throws ReminderException gone (not in the list any more, or somebody was quicker) */
    public static function mark(Business $business, string $bookingId, string $kind, string $about, string $state, ?User $by): void
    {
        $item = in_array($state, [TravelMessage::TOLD, TravelMessage::LEFT], true) ? Telling::find($business, $bookingId, $kind, $about) : null;

        if ($item === null) {
            throw new ReminderException('gone');
        }

        $done = DB::transaction(function () use ($business, $item, $state, $by) {
            $row = self::row($business, $item)->lockForUpdate()->first();

            if ($row === null) {
                return self::take($business, $item, $state, $by);
            }

            // The SMS did not go out and somebody called instead.
            return $row->state === TravelMessage::FAILED && $row->forceFill(['state' => $state, 'day' => ReminderSettings::today(), 'created_by' => $by?->getKey()])->save();
        });

        if (! $done) {
            throw new ReminderException('gone');
        }
    }

    /** Pressed by mistake: back into the list, on the same day. An SMS that went out stays. */
    public static function undo(TravelMessage $row): bool
    {
        return TravelMessage::query()->withoutGlobalScope('business')->whereKey($row->getKey())->whereIn('state', [TravelMessage::TOLD, TravelMessage::LEFT])->where('day', ReminderSettings::today())->delete() === 1;
    }

    /** Writes the row; false when the same thing was written already. */
    public static function take(Business $business, TellItem $item, string $state, ?User $by = null): bool
    {
        return DB::table('travel_messages')->insertOrIgnore([
            'id' => (new TravelMessage)->newUniqueId(), 'business_id' => $business->getKey(), 'booking_id' => $item->booking->getKey(), 'party_id' => $item->booking->party_id, 'kind' => $item->kind, 'about' => $item->about,
            'day' => ReminderSettings::today(), 'state' => $state, 'created_by' => $by?->getKey(), 'created_at' => now(), 'updated_at' => now(),
        ]) === 1;
    }

    /** @return \Illuminate\Database\Eloquent\Builder<TravelMessage> */
    public static function row(Business $business, TellItem $item): \Illuminate\Database\Eloquent\Builder
    {
        return Telling::rows($business)->where('booking_id', $item->booking->getKey())->where('kind', $item->kind)->where('about', $item->about);
    }

    /** Every night: who was told a year ago is nobody's business any more. What it was about is over long ago, so it is not told again. */
    public static function purge(): int
    {
        return \App\Support\Privacy\Retention::free(DB::table('travel_messages'), 'mobile_numbers', 'business_id')->where('day', '<', ReminderSettings::now()->subMonths((int) ReminderSettings::get('keep_months'))->toDateString())->where('about', '<', ReminderSettings::today())->delete();
    }

    /** The owner deletes the account: nobody is told anything from the closed businesses. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->select('id');
        DB::table('travel_messages')->whereIn('business_id', $closed)->delete();
        DB::table('travel_consents')->whereIn('business_id', $closed)->delete();
        DB::table('travel_groups')->whereIn('business_id', $closed)->update(['gather_place' => null]);
    }
}
