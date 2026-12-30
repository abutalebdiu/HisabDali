<?php

namespace App\Modules\SalonReminders\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\SalonReminders\Models\SalonReminder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M42.06 What people do with the list of the day: "told", "no need" and the
 * way back on the same day; and old rows go. With ReminderSms the only
 * writer of salon_reminders. Added by hand (batch 26).
 */
final class Reminders
{
    /** @throws ReminderException gone (not in the list any more, or somebody was quicker) */
    public static function mark(Business $business, string $key, string $state, ?User $by): void
    {
        $item = in_array($state, [SalonReminder::TOLD, SalonReminder::LEFT], true) ? DueList::of($business)->first(fn (DueItem $i) => $i->key === $key) : null;

        if ($item === null) {
            throw new ReminderException('gone');
        }

        $done = DB::transaction(function () use ($business, $item, $state, $by) {
            $row = self::rows($business)->where('told_key', $item->key)->lockForUpdate()->first();

            if ($row === null) {
                return self::take($business, $item, $state, $by);
            }

            // The SMS did not go out and somebody called instead.
            return $row->state === SalonReminder::FAILED && $row->forceFill(['state' => $state, 'day' => ReminderSettings::today(), 'created_by' => $by?->getKey()])->save();
        });

        if (! $done) {
            throw new ReminderException('gone');
        }
    }

    /** Pressed by mistake: back into the list, on the same day. An SMS that went out stays. */
    public static function undo(SalonReminder $row): bool
    {
        return SalonReminder::query()->withoutGlobalScope('business')->whereKey($row->getKey())->whereIn('state', [SalonReminder::TOLD, SalonReminder::LEFT])->where('day', ReminderSettings::today())->delete() === 1;
    }

    /** Writes the row of an item; false when the same thing was written already. */
    public static function take(Business $business, DueItem $item, string $state, ?User $by = null): bool
    {
        return DB::table('salon_reminders')->insertOrIgnore([
            'id' => (new SalonReminder)->newUniqueId(), 'business_id' => $business->getKey(), 'rule_id' => $item->rule?->getKey(), 'kind' => $item->kind, 'party_id' => $item->party?->getKey(),
            'appointment_id' => $item->appointmentId, 'about_at' => $item->at?->utc()->toIso8601String(), 'day' => ReminderSettings::today(), 'state' => $state, 'created_by' => $by?->getKey(),
            'told_key' => $item->key, 'created_at' => now(), 'updated_at' => now(),
        ]) === 1;
    }

    /** Every night: who was told a year ago is nobody's business any more. */
    public static function purge(): int
    {
        return \App\Support\Privacy\Retention::free(DB::table('salon_reminders'), 'messages', 'business_id')->where('day', '<', \App\Support\Privacy\Retention::before('messages', ReminderSettings::now()->subMonths((int) ReminderSettings::get('keep_months')))->toDateString())->delete();
    }

    /** The owner deletes the account: nobody is reminded from the closed businesses. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->select('id');
        DB::table('salon_reminders')->whereIn('business_id', $closed)->delete();
        DB::table('salon_reminder_rules')->whereIn('business_id', $closed)->update(['is_on' => false]);
    }

    /** @return Builder<SalonReminder> */
    public static function rows(Business $business): Builder
    {
        return SalonReminder::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }
}
