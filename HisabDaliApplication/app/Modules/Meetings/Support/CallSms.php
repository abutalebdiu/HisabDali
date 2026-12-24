<?php

namespace App\Modules\Meetings\Support;

use App\Models\Business;
use App\Modules\Meetings\Models\Meeting;
use App\Modules\Meetings\Models\MeetingMessage;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\BusinessSms;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M49.06 The call to a meeting by SMS, on the balance of the business and
 * only when it switched that on (off at the start). Never by itself: somebody
 * sees how many SMS it takes and says yes. Only to who agreed to SMS, one for
 * a day and hour (a meeting that was moved can be told again), by day. The
 * row is taken before the message goes. Added by hand (batch 31).
 */
final class CallSms
{
    public const PURPOSE = 'meeting_notice';

    public static function on(Business $business): bool
    {
        return (bool) MeetingSettings::of($business)['sms'];
    }

    /** Can people still be called to it? */
    public static function open(Meeting $meeting): bool
    {
        return $meeting->state === Meeting::PLANNED && $meeting->day->toDateString() >= MeetingSettings::today();
    }

    /** Who is called, with why somebody gets none (not_agreed, no_mobile, told) or null. @return Collection<int, object{party: \App\Modules\Parties\Models\Party, post: ?string, block: ?string}> */
    public static function rows(Business $business, Meeting $meeting): Collection
    {
        $rows = Invited::rows($meeting);
        $agreed = SmsConsents::of($business, $rows->map(fn (object $r) => (string) $r->party->getKey())->all());
        $told = MeetingMessage::query()->withoutGlobalScope('business')->where('meeting_id', $meeting->getKey())->where('for_when', self::when($meeting))->pluck('party_id')->flip();
        // Two people with one telephone: when one was told, the other is too.
        $mobiles = $rows->filter(fn (object $r) => $told->has((string) $r->party->getKey()) && filled($r->party->mobile))->mapWithKeys(fn (object $r) => [(string) $r->party->mobile => true]);

        return $rows->map(fn (object $r) => (object) ['party' => $r->party, 'post' => $r->post, 'block' => match (true) {
            ! isset($agreed[(string) $r->party->getKey()]) => 'not_agreed',
            ! $r->party->canGetSms() => 'no_mobile',
            $told->has((string) $r->party->getKey()) || $mobiles->has((string) $r->party->mobile) => 'told',
            default => null,
        }]);
    }

    /** One message for each mobile, also when two people have the same one. @param Collection<int, object> $rows of rows() @return Collection<int, object> */
    public static function pick(Collection $rows): Collection
    {
        return $rows->whereNull('block')->unique(fn (object $r) => (string) $r->party->mobile)->values();
    }

    /** @param Collection<int, object> $pick @return array{count: int, segments: int, balance: int, enough: bool} */
    public static function cost(Business $business, Meeting $meeting, Collection $pick): array
    {
        $text = CallText::sms($business, $meeting);

        return BusinessSms::preview($business, $pick->map(fn (object $r) => [$r->party->mobile, $text])->all());
    }

    /**
     * @return array{sent: int, failed: int}
     *
     * @throws MeetingException sms_off, sms_past, sms_hours, sms_nobody, sms_balance
     */
    public static function send(Business $business, Meeting $meeting, string $userId): array
    {
        [$from, $until] = (array) MeetingSettings::get('sms_hours');
        $hour = CarbonImmutable::now('Asia/Dhaka')->hour;
        self::on($business) || throw new MeetingException('sms_off');
        self::open($meeting) || throw new MeetingException('sms_past');
        ($hour >= $from && $hour < $until) || throw new MeetingException('sms_hours', ['from' => Display::number($from), 'until' => Display::number($until)]);
        $pick = self::pick(self::rows($business, $meeting));
        $pick->isEmpty() && throw new MeetingException('sms_nobody');
        self::cost($business, $meeting, $pick)['enough'] || throw new MeetingException('sms_balance');
        $text = CallText::sms($business, $meeting);
        $done = ['sent' => 0, 'failed' => 0];

        foreach ($pick as $row) {
            $id = (new MeetingMessage)->newUniqueId();

            // Only the press that took the row sends it.
            if (MeetingMessage::query()->withoutGlobalScope('business')->toBase()->insertOrIgnore(['id' => $id, 'business_id' => $business->getKey(), 'meeting_id' => $meeting->getKey(), 'party_id' => $row->party->getKey(), 'for_when' => self::when($meeting), 'state' => MeetingMessage::SENDING, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]) !== 1) {
                continue;
            }

            $kept = MeetingMessage::query()->withoutGlobalScope('business')->findOrFail($id);

            try {
                $message = BusinessSms::send($business, (string) $row->party->mobile, $text, self::PURPOSE, $row->party, $kept, $userId);
            } catch (Throwable $e) {
                Log::warning('meetings.sms failed', ['id' => $id, 'error' => $e::class]);
                $kept->forceFill(['state' => MeetingMessage::FAILED])->save();
                $done['failed']++;

                continue;
            }

            if ($message->status === SmsMessage::NO_BALANCE) {
                // Nothing went out: it can be tried again when there are SMS.
                $kept->delete();
                $done['failed']++;

                continue;
            }

            $ok = in_array($message->status, [SmsMessage::SENT, SmsMessage::DELIVERED], true);
            $kept->forceFill(['state' => $ok ? MeetingMessage::SENT : MeetingMessage::FAILED, 'sms_message_id' => $message->getKey()])->save();
            $done[$ok ? 'sent' : 'failed']++;
        }

        Meetings::log('sms', $meeting, meta: $done);

        return $done;
    }

    private static function when(Meeting $meeting): string
    {
        return trim($meeting->day->toDateString().' '.$meeting->hour);
    }
}
