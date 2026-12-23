<?php

namespace App\Modules\TravelReminders\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\BusinessSms;
use App\Modules\Sms\Support\SmsWallet;
use App\Modules\TravelReminders\Models\TravelMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M44.06 Reminders to customers by SMS, paid from the SMS the agency bought.
 * Off at the start. The job of every few minutes sends to those of the list
 * (Telling) who agreed, never between 9 PM and 9 AM, at most so many a day
 * and a month. The row is taken before the message goes, so nobody is told
 * twice. When the balance is empty the rest stays in the list for a call and
 * the agency is told once, until there are SMS again. Added by hand
 * (batch 28).
 */
final class TellSms
{
    public const PURPOSE = 'travel_reminder';

    /** The job. @return array{sent: int, failed: int} */
    public static function run(): array
    {
        $done = ['sent' => 0, 'failed' => 0];

        // Stopped half way: it may have gone out, so it is never sent again.
        TravelMessage::query()->withoutGlobalScope('business')->where('state', TravelMessage::SENDING)->where('updated_at', '<', now()->subMinutes((int) ReminderSettings::get('sms_stuck_minutes')))
            ->update(['state' => TravelMessage::FAILED, 'reason' => 'interrupted', 'updated_at' => now()]);

        if (! ReminderSettings::isOpenHour()) {
            return $done;
        }

        Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereRaw("COALESCE(settings->'travel_reminders'->>'sms', '0') = '1'")
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M44')->where('enabled', true))
            ->orderBy('id')->each(function (Business $business) use (&$done) {
                try {
                    foreach (self::forBusiness($business) as $state => $count) {
                        $done[$state] += $count;
                    }
                } catch (Throwable $e) {
                    // One agency never stops the others.
                    Log::warning('travel_reminders failed', ['business' => (string) $business->getKey(), 'error' => $e->getMessage()]);
                }
            });

        return $done;
    }

    /** @return array{sent: int, failed: int} */
    public static function forBusiness(Business $business): array
    {
        $done = ['sent' => 0, 'failed' => 0];

        foreach (Telling::of($business)->filter(fn (TellItem $i) => $i->noSms === null)->take((int) ReminderSettings::get('sms_batch')) as $listed) {
            if (! BusinessSms::preview($business, [[$listed->mobile(), TellWords::text($business, $listed)]])['enough']) {
                self::tellEmpty($business);

                break;
            }

            if (($claimed = self::claim($business, $listed)) === null) {
                continue;
            }

            [$row, $item] = $claimed;

            try {
                $message = BusinessSms::send($business, (string) $item->mobile(), TellWords::text($business, $item), self::PURPOSE, $item->booking->party, $row);
            } catch (Throwable $e) {
                Log::warning('travel_reminders failed', ['id' => (string) $row->getKey(), 'error' => $e->getMessage()]);
                $row->forceFill(['state' => TravelMessage::FAILED, 'reason' => 'gateway_error'])->save();
                $done['failed']++;

                continue;
            }

            if ($message->status === SmsMessage::NO_BALANCE) {
                // Nothing went out: it is tried again when there are SMS.
                $row->delete();
                self::tellEmpty($business);

                break;
            }

            $sent = in_array($message->status, [SmsMessage::SENT, SmsMessage::DELIVERED], true);
            $row->forceFill(['sms_message_id' => $message->getKey(), 'state' => $sent ? TravelMessage::SENT : TravelMessage::FAILED, 'reason' => $sent ? null : mb_substr((string) $message->error, 0, 60)])->save();
            $done[$sent ? 'sent' : 'failed']++;

            if ($sent && ReminderSettings::emptySince($business) !== null) {
                ReminderSettings::setEmpty($business, false);
            }
        }

        return $done;
    }

    /** SMS of this day and month, those that are on their way included. @return array{day: int, month: int} */
    public static function used(Business $business): array
    {
        $now = ReminderSettings::now();
        $rows = Telling::rows($business)->whereIn('state', [TravelMessage::SENT, TravelMessage::SENDING])->whereBetween('day', [$now->startOfMonth()->toDateString(), $now->endOfMonth()->toDateString()])
            ->selectRaw('COUNT(*) as month_count, COUNT(*) FILTER (WHERE day = ?) as day_count', [$now->toDateString()])->toBase()->first();

        return ['day' => (int) $rows->day_count, 'month' => (int) $rows->month_count];
    }

    /**
     * What a month can cost at most, for the page with the switch.
     *
     * @return array{messages: int, parts: int, month: int, balance: int}
     */
    public static function cost(Business $business): array
    {
        $set = ReminderSettings::of($business);
        $messages = min((int) $set['sms_month'], (int) $set['sms_day'] * 31);
        $locale = ReminderSettings::locale($business);
        $parts = max(array_map(fn (string $which) => TellWords::mostParts($business, TellWords::template($business, $which, $locale), $locale), TravelMessage::KINDS));

        return ['messages' => $messages, 'parts' => $parts, 'month' => $messages * $parts, 'balance' => (int) SmsWallet::balance($business)];
    }

    /** Takes one thing for this run, with the booking as it is now, or null: the limit is reached, it need not be said any more, or somebody was quicker. @return array{0: TravelMessage, 1: TellItem}|null */
    private static function claim(Business $business, TellItem $listed): ?array
    {
        return DB::transaction(function () use ($business, $listed) {
            // One at a time for a business, so that the limits hold.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['travel_reminders:'.$business->getKey()]);
            // As it is now: somebody may have switched the SMS off, or the customer paid, since the run began.
            $fresh = Business::query()->findOrFail($business->getKey());
            $set = ReminderSettings::of($fresh);
            $used = self::used($fresh);

            if ((int) $set['sms'] !== 1 || $used['day'] >= $set['sms_day'] || $used['month'] >= $set['sms_month']) {
                return null;
            }

            $item = Telling::find($fresh, (string) $listed->booking->getKey(), $listed->kind, $listed->about);

            return $item === null || $item->noSms !== null || ! Told::take($fresh, $item, TravelMessage::SENDING) ? null : [Told::row($fresh, $item)->sole(), $item];
        });
    }

    /** One notice in the app, not one for every SMS that could not go. */
    private static function tellEmpty(Business $business): void
    {
        if (ReminderSettings::setEmpty($business, true)) {
            Notify::send($business, null, 'travel.sms_empty', ['title_key' => 'travel_reminders.sms_empty.title', 'body_key' => 'travel_reminders.sms_empty.body', '_dedupe' => $business->getKey().':'.ReminderSettings::today()], route('panel.travel_reminders.tell', absolute: false));
        }
    }
}
