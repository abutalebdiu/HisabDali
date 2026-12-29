<?php

namespace App\Modules\EduMessages\Support;

use App\Models\Business;
use App\Modules\EduMessages\Models\EduMessage;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\Consents;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\Ledger\Support\Money;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Parties\Models\Party;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\BusinessSms;
use App\Modules\Sms\Support\SmsText;
use App\Modules\Sms\Support\SmsWallet;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M73.03 SMS to the guardians of a school or a coaching centre, paid from the
 * SMS it bought (M22). Only to who said yes to SMS (EduStudents\Support\
 * Consents), in the hours of the day, of one thing one a day, after somebody
 * saw to whom and how many SMS it takes, or by itself where the institution
 * switched that on. The row in edu_messages is taken before the message goes,
 * so nobody gets it twice. No name of a child or a guardian stands in a text,
 * no sum in the change log. Pattern: FlatNotices\Support\BuildingSms. Added by
 * hand (batch 43).
 */
final class GuardianSms
{
    /** Purposes in the list of SMS (M22): both say what somebody owes or paid. */
    public const DUES = 'fee_dues';

    public const RECEIPT = 'fee_receipt';

    /** Batch 44 (M74.03): a student was not in a lesson (EduDays\Support\AbsentSms). */
    public const ABSENT = 'class_absent';

    public const PURPOSES = [self::DUES, self::RECEIPT, self::ABSENT];

    /**
     * Who of these can get one now, and what it takes from the balance.
     *
     * @param  Collection<array-key, object{party: Party, students: list<string>, sms_ok: bool, body: string}>  $rows  with 'key' and 'ref' of its own a row stands for one student, not for a guardian (batch 44)
     * @param  list<string>|null  $pick  ids of parties (or keys); null = everybody who can
     * @return array{ready: list<object>, blocks: array<string, ?string>, preview: array{count: int, segments: int, balance: int, enough: bool}}
     */
    public static function plan(Business $business, string $house, string $kind, string $ref, Collection $rows, ?array $pick = null): array
    {
        $told = self::told($business, $house, $kind, $ref, $rows->map(fn (object $r) => $r->ref ?? null)->filter()->values()->all());
        [$ready, $blocks] = [[], []];

        foreach ($rows as $row) {
            $id = (string) ($row->key ?? $row->party->getKey());
            $blocks[$id] = match (true) {
                ! $row->sms_ok => 'not_agreed',
                BusinessSms::normalizeMobile($row->party->mobile) === null || ! $row->party->canGetSms() => 'no_mobile',
                isset($told[(string) ($row->ref ?? $id)]) => 'told',
                default => null,
            };

            if ($blocks[$id] === null && ($pick === null || in_array($id, $pick, true)) && count($ready) < (int) MessageSettings::get('sms_max')) {
                $ready[] = $row;
            }
        }

        return ['ready' => $ready, 'blocks' => $blocks, 'preview' => BusinessSms::preview($business, array_map(fn (object $r) => [(string) $r->party->mobile, $r->body], $ready))];
    }

    /**
     * Send what plan() showed.
     *
     * @param  array{ready: list<object>, preview: array<string, mixed>}  $plan
     * @return array{sent: int, failed: int, empty: bool}
     *
     * @throws EduMessageException hours, nobody, balance
     */
    public static function send(Business $business, string $house, string $kind, string $ref, array $plan, ?string $userId, bool $byItself = false): array
    {
        self::open() || throw new EduMessageException('hours', self::hourWords());
        $plan['ready'] === [] && throw new EduMessageException('nobody');
        $byItself || $plan['preview']['enough'] || throw new EduMessageException('balance');
        $done = ['sent' => 0, 'failed' => 0, 'empty' => false];

        foreach ($plan['ready'] as $r) {
            // A yes that is taken back while the others are being sent counts at once.
            if (in_array(false, Consents::sms($business, $house, $r->students), true)) {
                continue;
            }

            // By itself nothing is tried on an empty wallet: every few minutes one more SMS that did not go would stand in the list, with the number and the words (batch 44).
            if ($byItself && SmsWallet::balance($business) < SmsText::segments($r->body)) {
                $done['empty'] = true;

                break;
            }

            $id = (new EduMessage)->newUniqueId();

            // Only the press that took the row sends it.
            if (EduMessage::query()->withoutGlobalScope('business')->toBase()->insertOrIgnore(['id' => $id, 'business_id' => $business->getKey(), 'house' => $house, 'party_id' => $r->party->getKey(), 'students' => json_encode(array_values($r->students)), 'kind' => $kind, 'ref_id' => $r->ref ?? $ref, 'day' => MessageSettings::today(), 'by_itself' => $byItself, 'state' => EduMessage::SENDING, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]) !== 1) {
                continue;
            }

            $row = EduMessage::query()->withoutGlobalScope('business')->findOrFail($id);

            try {
                $message = BusinessSms::send($business, (string) $r->party->mobile, $r->body, match ($kind) {
                    EduMessage::DUES => self::DUES, EduMessage::ABSENT => self::ABSENT, default => self::RECEIPT
                }, $r->party, $row, $userId);
            } catch (Throwable $e) {
                Log::warning('edu_messages.sms failed', ['id' => $id, 'error' => $e::class]);
                $row->forceFill(['state' => EduMessage::FAILED])->save();
                $done['failed']++;

                continue;
            }

            if ($message->status === SmsMessage::NO_BALANCE) {
                // Nothing went out: it can be tried again when there are SMS.
                $row->delete();
                $done['empty'] = true;

                break;
            }

            $ok = in_array($message->status, [SmsMessage::SENT, SmsMessage::DELIVERED], true);
            $row->forceFill(['state' => $ok ? EduMessage::SENT : EduMessage::FAILED, 'sms_message_id' => $message->getKey()])->save();
            $done[$ok ? 'sent' : 'failed']++;
        }

        $done['empty'] && self::tellEmpty($business, $house);
        $done['sent'] + $done['failed'] > 0 && Audit::record(Houses::key($house, 'message.sms'), $business, summary: __('edu_messages.audit.sms_'.$kind, ['n' => Display::number($done['sent'])], 'bn'), meta: ['sent' => $done['sent'], 'failed' => $done['failed'], 'kind' => $kind, 'by_itself' => $byItself], business: $business);

        return $done;
    }

    /** The SMS that were bought are used up: one line in the app in a month, not one for every message that did not go. */
    public static function tellEmpty(Business $business, string $house): void
    {
        Notify::send($business, null, $house.'.sms_empty', ['title_key' => 'edu_messages.'.($house === Houses::TUTOR ? 'tutor.' : '').'sms_empty.title', 'body_key' => 'edu_messages.sms_empty.body', '_dedupe' => $business->getKey().':'.substr(MessageSettings::today(), 0, 7)], route(Houses::get($house)['route'].'messages.index', absolute: false));
    }

    /** Is it an hour in which people get SMS? */
    public static function open(): bool
    {
        [$from, $until] = (array) MessageSettings::get('sms_hours');
        $hour = CarbonImmutable::now('Asia/Dhaka')->hour;

        return $hour >= $from && $hour < $until;
    }

    /** @return array{from: string, until: string} as people say them */
    public static function hourWords(): array
    {
        [$from, $until] = (array) MessageSettings::get('sms_hours');

        return ['from' => Display::number($from), 'until' => Display::number($until > 12 ? $until - 12 : $until)];
    }

    /** Write something in the language of the papers of the institution. @param Closure(): string $do */
    public static function words(Business $business, Closure $do): string
    {
        $was = app()->getLocale();
        app()->setLocale($business->setting('document_language') === 'en' ? 'en' : 'bn');

        try {
            return trim((string) preg_replace('/ {2,}/', ' ', $do()));
        } finally {
            app()->setLocale($was);
        }
    }

    /** "ক্লাস ৫, রোল ১২; ক্লাস ২, রোল ৩": never a name. @param list<string> $who EduStudent::plain() */
    public static function who(array $who): string
    {
        $most = (int) MessageSettings::get('children');
        $more = count($who) - $most;

        return implode('; ', array_slice($who, 0, $most)).($more > 0 ? ' '.__('edu_messages.text.more', ['n' => Display::number($more)]) : '');
    }

    /** Without empty paisa and the sign of taka, which would make an English SMS three times as long. */
    public static function sum(int $paisa): string
    {
        return trim(str_replace('৳', '', (string) preg_replace('/\.(00|০০)$/u', '', Money::signed($paisa))));
    }

    /** The name of the institution, short enough to leave room. */
    public static function from(Business $business): string
    {
        return trim(mb_substr((string) $business->name, 0, 25));
    }

    /** May the reader of the list of SMS not see what a guardian owes or paid (SmsMessage::shownBody)? */
    public static function veiled(): bool
    {
        $business = CurrentBusiness::get();
        $houses = $business instanceof Business ? Houses::on($business) : [];

        foreach ($houses ?: Houses::keys() as $house) {
            if (! Access::allows(Houses::key($house, 'fee.view')) || ! Access::allows(Houses::key($house, 'student.view'))) {
                return true;
            }
        }

        return false;
    }

    /** Who had one of this: a receipt goes once, what is owed once a day. @param list<string> $refs rows with a ref of their own @return array<string, true> party id (or ref) => true */
    private static function told(Business $business, string $house, string $kind, string $ref, array $refs = []): array
    {
        if ($refs !== []) {
            return EduMessage::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('house', $house)->where('kind', $kind)->whereIn('ref_id', $refs)
                ->where(fn ($q) => $q->where('day', MessageSettings::today())->orWhere('state', '<>', EduMessage::FAILED))->pluck('ref_id')->mapWithKeys(fn ($id) => [(string) $id => true])->all();
        }

        return EduMessage::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('house', $house)->where('kind', $kind)->where('ref_id', $ref)
            ->where(fn ($q) => $q->where('day', MessageSettings::today())->when($kind === EduMessage::RECEIPT, fn ($w) => $w->orWhere('state', '<>', EduMessage::FAILED)))
            ->pluck('party_id')->mapWithKeys(fn ($id) => [(string) $id => true])->all();
    }

    /** The last SMS that were about a student. @return Collection<int, EduMessage> */
    public static function lastOf(EduStudent $student): Collection
    {
        return EduMessage::query()->withoutGlobalScope('business')->where('business_id', $student->business_id)->where('house', $student->house)->whereJsonContains('students', (string) $student->getKey())->orderByDesc('day')->orderByDesc('created_at')->limit((int) MessageSettings::get('last'))->get();
    }

    /** The owner's account is deleted and the institution closed with it: who got an SMS about whom goes. */
    public static function forget(string $userId): void
    {
        DB::table('edu_messages')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id'))->delete();
    }
}
