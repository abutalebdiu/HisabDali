<?php

namespace App\Modules\CoopSavings\Support;

use App\Models\Business;
use App\Modules\CoopMembers\Support\CoopException;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopSavings\Models\CoopSavingReminder;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\BusinessSms;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M49.02 Kind words about savings that have not come yet: a text to copy for
 * everybody, and an SMS on the society's own balance when it switched that on
 * (off at the start). Never by itself: somebody picks the members, sees how
 * many SMS it takes and says yes. Only to who agreed to SMS (the tick of
 * M49.01), one a day, in the hours of the day. The row is taken before the
 * message goes, so nobody is told twice. Added by hand (batch 30).
 */
final class DuesSms
{
    public const PURPOSE = 'dues_reminder';

    public static function on(Business $business): bool
    {
        return (bool) (CoopSettings::of($business)['remind_sms'] ?? false);
    }

    /** May the reader of the list of SMS not see what a member saves (SmsMessage::shownBody)? */
    public static function veiled(): bool
    {
        return ! Access::allows('community.association.saving.view');
    }

    /** The words to copy into a message or to read out. */
    public static function text(Business $business, string $name, int $owed, string $day): string
    {
        return (string) __('coop_savings.dues.text', ['name' => $name, 'business' => $business->name, 'sum' => SheetList::sum($owed), 'date' => SheetList::date($day)]);
    }

    /** The SMS: short, in the language of the society's papers. */
    public static function sms(Business $business, int $owed): string
    {
        $was = app()->getLocale();
        app()->setLocale($business->setting('document_language') === 'en' ? 'en' : 'bn');

        try {
            return (string) __('coop_savings.dues.sms', ['business' => mb_substr((string) $business->name, 0, 25), 'sum' => str_replace('৳', '', SheetList::sum($owed))]);
        } finally {
            app()->setLocale($was);
        }
    }

    /** Why a member gets none, or null. @param array<string, true> $told */
    public static function block(object $row, array $told): ?string
    {
        return match (true) {
            ! $row->party->sms_ok => 'not_agreed',
            ! $row->party->canGetSms() => 'no_mobile',
            isset($told[$row->id]) => 'told',
            default => null,
        };
    }

    /** Who had one today. @return array<string, true> */
    public static function told(Business $business): array
    {
        return CoopSavingReminder::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('day', CoopSettings::today())->pluck('party_id')->mapWithKeys(fn ($id) => [(string) $id => true])->all();
    }

    /** Rows of SheetList::dues() that can get one now. @param Collection<int, object> $rows @param list<string> $pick @return Collection<int, object> */
    public static function pick(Business $business, Collection $rows, array $pick): Collection
    {
        $told = self::told($business);

        return $rows->filter(fn (object $r) => in_array($r->id, $pick, true) && self::block($r, $told) === null)->values();
    }

    /** What it takes from the balance. @param Collection<int, object> $rows @return array{count: int, segments: int, balance: int, enough: bool} */
    public static function cost(Business $business, Collection $rows): array
    {
        return BusinessSms::preview($business, $rows->map(fn (object $r) => [$r->party->mobile, self::sms($business, $r->owed)])->all());
    }

    /**
     * @param  Collection<int, object>  $rows  of pick()
     * @return array{sent: int, failed: int}
     *
     * @throws CoopException sms_off, sms_hours, sms_nobody, sms_balance
     */
    public static function send(Business $business, Collection $rows, string $userId): array
    {
        [$from, $until] = (array) CoopSettings::get('sms_hours');
        $hour = CarbonImmutable::now('Asia/Dhaka')->hour;
        self::on($business) || throw Savings::no('sms_off', [], 'pick');
        ($hour >= $from && $hour < $until) || throw Savings::no('sms_hours', ['from' => Display::number($from), 'until' => Display::number($until)], 'pick');
        $rows->isEmpty() && throw Savings::no('sms_nobody', [], 'pick');
        self::cost($business, $rows)['enough'] || throw Savings::no('sms_balance', [], 'pick');
        $done = ['sent' => 0, 'failed' => 0];

        foreach ($rows as $row) {
            $id = (new CoopSavingReminder)->newUniqueId();

            // Only the press that took the row sends it.
            if (CoopSavingReminder::query()->withoutGlobalScope('business')->toBase()->insertOrIgnore(['id' => $id, 'business_id' => $business->getKey(), 'party_id' => $row->id, 'day' => CoopSettings::today(), 'state' => CoopSavingReminder::SENDING, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]) !== 1) {
                continue;
            }

            $reminder = CoopSavingReminder::query()->withoutGlobalScope('business')->findOrFail($id);

            try {
                $message = BusinessSms::send($business, (string) $row->party->mobile, self::sms($business, $row->owed), self::PURPOSE, $row->party, $reminder, $userId);
            } catch (Throwable $e) {
                Log::warning('coop_savings.sms failed', ['id' => $id, 'error' => $e->getMessage()]);
                $reminder->forceFill(['state' => CoopSavingReminder::FAILED])->save();
                $done['failed']++;

                continue;
            }

            if ($message->status === SmsMessage::NO_BALANCE) {
                // Nothing went out: it can be tried again when there are SMS.
                $reminder->delete();
                $done['failed']++;

                continue;
            }

            $ok = in_array($message->status, [SmsMessage::SENT, SmsMessage::DELIVERED], true);
            $reminder->forceFill(['state' => $ok ? CoopSavingReminder::SENT : CoopSavingReminder::FAILED, 'sms_message_id' => $message->getKey()])->save();
            $done[$ok ? 'sent' : 'failed']++;
        }

        Audit::record('community.association.saving.reminded', $business, summary: __('coop_savings.audit.reminded', ['n' => Display::number($done['sent'])], 'bn'), meta: $done, business: $business);

        return $done;
    }

    /** The owner's account is deleted and the association closed with it: who was reminded, notes and words go. Sums stay with the books. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('coop_saving_reminders')->whereIn('business_id', clone $closed)->delete();
        DB::table('coop_saving_rows')->whereIn('business_id', clone $closed)->update(['fine_why' => null]);
        DB::table('coop_saving_sheets')->whereIn('business_id', clone $closed)->update(['note' => null, 'group_words' => null]);
        DB::table('coop_saving_backs')->whereIn('business_id', clone $closed)->update(['note' => null, 'answer_words' => null]);
    }
}
