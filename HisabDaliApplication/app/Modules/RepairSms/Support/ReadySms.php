<?php

namespace App\Modules\RepairSms\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\BusinessSms;
use App\Modules\Sms\Support\SmsWallet;
use App\Modules\RepairSms\Models\RepairMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M63.03 "Your thing is ready" by SMS, the way of TailorSms with one message for a
 * ticket, paid from the SMS the business bought. Off at the start. The job of every few minutes sends to those of
 * the list (Waiting) who agreed, never between 9 PM and 9 AM, at most so many
 * a day and a month. The row is taken before the message goes, so nobody is
 * told twice. When the balance is empty the rest stays in the list for a
 * call and the owner is told once, until there are SMS again. Added by hand
 * (batch 38).
 */
final class ReadySms
{
    public const PURPOSE = 'repair_ready';

    /** The job. @return array{sent: int, failed: int} */
    public static function run(): array
    {
        $done = ['sent' => 0, 'failed' => 0];

        // Stopped half way: it may have gone out, so it is never sent again.
        RepairMessage::query()->withoutGlobalScope('business')->where('state', RepairMessage::SENDING)->where('updated_at', '<', now()->subMinutes((int) ReadySettings::get('sms_stuck_minutes')))
            ->update(['state' => RepairMessage::FAILED, 'reason' => 'interrupted', 'updated_at' => now()]);

        if (! ReadySettings::isOpenHour()) {
            return $done;
        }

        Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereRaw("COALESCE(settings->'repair_sms'->>'sms', '0') = '1'")
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M63')->where('enabled', true))
            ->orderBy('id')->each(function (Business $business) use (&$done) {
                try {
                    foreach (self::forBusiness($business) as $state => $count) {
                        $done[$state] += $count;
                    }
                } catch (Throwable $e) {
                    // One shop never stops the others.
                    Log::warning('repair_sms failed', ['business' => (string) $business->getKey(), 'error' => $e->getMessage()]);
                }
            });

        return $done;
    }

    /** @return array{sent: int, failed: int} */
    public static function forBusiness(Business $business): array
    {
        $done = ['sent' => 0, 'failed' => 0];

        foreach (Waiting::of($business)->filter(fn (WaitingItem $i) => $i->noSms === null)->take((int) ReadySettings::get('sms_batch')) as $item) {
            $body = ReadyWords::text($business, $item);

            if (! BusinessSms::preview($business, [[$item->mobile(), $body]])['enough']) {
                self::tellEmpty($business);

                break;
            }

            if (($row = self::claim($business, $item)) === null) {
                continue;
            }

            try {
                $message = BusinessSms::send($business, (string) $item->mobile(), $body, self::PURPOSE, $item->ticket->party, $row);
            } catch (Throwable $e) {
                Log::warning('repair_sms failed', ['id' => (string) $row->getKey(), 'error' => $e->getMessage()]);
                $row->forceFill(['state' => RepairMessage::FAILED, 'reason' => 'gateway_error'])->save();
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
            $row->forceFill(['sms_message_id' => $message->getKey(), 'state' => $sent ? RepairMessage::SENT : RepairMessage::FAILED, 'reason' => $sent ? null : mb_substr((string) $message->error, 0, 60)])->save();
            $done[$sent ? 'sent' : 'failed']++;

            if ($sent && ReadySettings::emptySince($business) !== null) {
                ReadySettings::setEmpty($business, false);
            }
        }

        return $done;
    }

    /** SMS of this day and month, those that are on their way included. @return array{day: int, month: int} */
    public static function used(Business $business): array
    {
        $now = ReadySettings::now();
        $rows = Waiting::rows($business)->whereIn('state', [RepairMessage::SENT, RepairMessage::SENDING])->whereBetween('day', [$now->startOfMonth()->toDateString(), $now->endOfMonth()->toDateString()])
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
        $set = ReadySettings::of($business);
        $messages = min((int) $set['sms_month'], (int) $set['sms_day'] * 31);
        $locale = ReadySettings::locale($business);
        $parts = max([1, ReadyWords::mostParts($business, ReadyWords::template($business, $locale), $locale)]);

        return ['messages' => $messages, 'parts' => $parts, 'month' => $messages * $parts, 'balance' => (int) SmsWallet::balance($business)];
    }

    /** Takes the ticket for this run, or null: the limit is reached, the ticket is not ready any more, or somebody was quicker. */
    private static function claim(Business $business, WaitingItem $item): ?RepairMessage
    {
        return DB::transaction(function () use ($business, $item) {
            // One at a time for a business, so that the limits hold.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['repair_sms:'.$business->getKey()]);
            // As it is now: somebody may have switched the SMS off since the run began.
            $fresh = Business::query()->findOrFail($business->getKey());
            $set = ReadySettings::of($fresh);
            $used = self::used($business);

            if ((int) $set['sms'] !== 1 || $used['day'] >= $set['sms_day'] || $used['month'] >= $set['sms_month'] || ! Waiting::stands($item, $fresh)
                || Consents::of($business, (string) $item->ticket->party_id) !== true || ! Told::take($business, $item->ticket, $item->kind, RepairMessage::SENDING)) {
                return null;
            }

            return Waiting::rows($business)->where('ticket_id', $item->ticket->getKey())->where('kind', $item->kind)->sole();
        });
    }

    /** One notice in the app, not one for every SMS that could not go. */
    private static function tellEmpty(Business $business): void
    {
        if (ReadySettings::setEmpty($business, true)) {
            Notify::send($business, null, 'repair.sms_empty', ['title_key' => 'repair_sms.sms_empty.title', 'body_key' => 'repair_sms.sms_empty.body', '_dedupe' => $business->getKey().':'.ReadySettings::today()], route('panel.repair_sms.index', absolute: false));
        }
    }
}
