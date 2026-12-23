<?php

namespace App\Modules\SalonReminders\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Modules\SalonReminders\Models\SalonReminder;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\BusinessSms;
use App\Modules\Sms\Support\SmsWallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M42.06 The reminders of a salon by SMS, paid from the SMS the business
 * bought. Off at the start. The job of every few minutes sends to those of
 * the list (DueList) who agreed, never between 9 PM and 9 AM, at most so
 * many a day and a month. The row is taken before the message goes, so
 * nobody is told twice. When the balance is empty the rest stays in the list
 * for a call and the owner is told once, until there are SMS again. Added by
 * hand (batch 26).
 */
final class ReminderSms
{
    public const PURPOSE = 'salon_reminder';

    /** The job. @return array{sent: int, failed: int} */
    public static function run(): array
    {
        $done = ['sent' => 0, 'failed' => 0];

        // Stopped half way: it may have gone out, so it is never sent again.
        SalonReminder::query()->withoutGlobalScope('business')->where('state', SalonReminder::SENDING)->where('updated_at', '<', now()->subMinutes((int) ReminderSettings::get('sms_stuck_minutes')))
            ->update(['state' => SalonReminder::FAILED, 'reason' => 'interrupted', 'updated_at' => now()]);

        if (! ReminderSettings::isOpenHour()) {
            return $done;
        }

        Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereRaw("COALESCE(settings->'salon_reminders'->>'sms', '0') = '1'")
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M42')->where('enabled', true))
            ->orderBy('id')->each(function (Business $business) use (&$done) {
                try {
                    foreach (self::forBusiness($business) as $state => $count) {
                        $done[$state] += $count;
                    }
                } catch (Throwable $e) {
                    // One salon never stops the others.
                    Log::warning('salon_reminders.sms failed', ['business' => (string) $business->getKey(), 'error' => $e->getMessage()]);
                }
            });

        return $done;
    }

    /** @return array{sent: int, failed: int} */
    public static function forBusiness(Business $business): array
    {
        $done = ['sent' => 0, 'failed' => 0];

        foreach (DueList::of($business)->whereNull('noSms')->take((int) ReminderSettings::get('sms_batch')) as $item) {
            $body = ReminderWords::text($business, $item);

            if (! BusinessSms::preview($business, [[$item->mobile, $body]])['enough']) {
                self::tellEmpty($business);

                break;
            }

            if (($row = self::claim($business, $item)) === null) {
                continue;
            }

            try {
                $message = BusinessSms::send($business, (string) $item->mobile, $body, self::PURPOSE, $item->party, $row);
            } catch (Throwable $e) {
                Log::warning('salon_reminders.sms failed', ['id' => (string) $row->getKey(), 'error' => $e->getMessage()]);
                $row->forceFill(['state' => SalonReminder::FAILED, 'reason' => 'gateway_error'])->save();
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
            $row->forceFill(['sms_message_id' => $message->getKey(), 'state' => $sent ? SalonReminder::SENT : SalonReminder::FAILED, 'reason' => $sent ? null : mb_substr((string) $message->error, 0, 60)])->save();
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
        $rows = Reminders::rows($business)->whereIn('state', [SalonReminder::SENT, SalonReminder::SENDING])->whereBetween('day', [$now->startOfMonth()->toDateString(), $now->endOfMonth()->toDateString()])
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
        $parts = ReminderRules::mostParts($business) ?: (int) ReminderSettings::get('sms_segments');

        return ['messages' => $messages, 'parts' => $parts, 'month' => $messages * $parts, 'balance' => (int) SmsWallet::balance($business)];
    }

    /** Takes the thing for this run, or null: the limit is reached, the visit has changed, or somebody was quicker. */
    private static function claim(Business $business, DueItem $item): ?SalonReminder
    {
        return DB::transaction(function () use ($business, $item) {
            // One at a time for a business, so that the limits hold.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['salon_reminders:'.$business->getKey()]);
            // As it is now: somebody may have switched the SMS off since the run began.
            $set = ReminderSettings::of(Business::query()->findOrFail($business->getKey()));
            $used = self::used($business);

            if ($set['sms'] !== 1 || $used['day'] >= $set['sms_day'] || $used['month'] >= $set['sms_month'] || ! DueList::stands($item)
                || (! $item->isBooking() && DueList::heard($business, [(string) $item->party?->getKey()]) !== []) || ! Reminders::take($business, $item, SalonReminder::SENDING)) {
                return null;
            }

            return Reminders::rows($business)->where('told_key', $item->key)->sole();
        });
    }

    /** One notice in the app, not one for every SMS that could not go. */
    private static function tellEmpty(Business $business): void
    {
        if (ReminderSettings::setEmpty($business, true)) {
            Notify::send($business, null, 'salon.sms_empty', ['title_key' => 'salon_reminders.sms_empty.title', 'body_key' => 'salon_reminders.sms_empty.body', '_dedupe' => $business->getKey().':'.ReminderSettings::today()], route('panel.salon_reminders.index', absolute: false));
        }
    }
}
