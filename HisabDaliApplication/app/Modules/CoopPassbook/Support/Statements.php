<?php

namespace App\Modules\CoopPassbook\Support;

use App\Models\Business;
use App\Modules\CoopLoans\Support\MemberLoans;
use App\Modules\CoopMembers\Support\CoopException;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopPassbook\Models\CoopStatement;
use App\Modules\Ledger\Support\Money;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Parties\Models\Party;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\BusinessSms;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M49.04 The account of a member by SMS, paid from the SMS the society
 * bought (M22). Only to who agreed (the tick of M49.01), one a day, in the
 * hours of the day, after somebody saw how many SMS it takes and said yes;
 * by itself only while the setting "every month" is on (off at the start).
 * The row is taken before the message goes, so nobody gets it twice. No sum
 * stands in the change log or in a notice. Added by hand (batch 30).
 */
final class Statements
{
    public const PURPOSE = 'coop_statement';

    /** Days of a month on which the job still tries, so an empty balance can be filled up. */
    private const TRIES = 3;

    /** Short, in the language of the society's papers. @param array{saving: int, share: int, loan: int}|null $now of Passbook::many(), when many are made at once */
    public static function text(Business $business, Party $party, ?int $number, ?array $now = null): string
    {
        $was = app()->getLocale();
        $lang = $business->setting('document_language') === 'en' ? 'en' : 'bn';
        app()->setLocale($lang);

        try {
            $now ??= Passbook::now($party);
            // Short: no empty paisa, and no sign for taka in English, which would make the text three times as long.
            $sum = fn (int $paisa) => (string) preg_replace('/\.(00|০০)$/u', '', $lang === 'en' ? str_replace('৳', 'Tk ', Money::show($paisa)) : Money::show($paisa));
            $parts = array_filter([
                __('coop_passbook.sms.saving', ['sum' => $sum($now['saving'])]), $now['share'] !== 0 ? __('coop_passbook.sms.share', ['sum' => $sum($now['share'])]) : null,
                ($owed = $now['loan'] === 0 ? 0 : MemberLoans::owed($party)) !== 0 ? __('coop_passbook.sms.loan', ['sum' => $sum($owed)]) : null,
            ]);

            return (string) __($number === null ? 'coop_passbook.sms.text_plain' : 'coop_passbook.sms.text', ['business' => mb_substr((string) $business->name, 0, 25), 'number' => Display::number($number), 'parts' => implode(', ', $parts), 'date' => Display::date(CarbonImmutable::now('Asia/Dhaka'))]);
        } finally {
            app()->setLocale($was);
        }
    }

    /** Why a member gets none now, or null. @param array<string, true> $told */
    public static function block(Party $member, array $told): ?string
    {
        return match (true) {
            ! $member->sms_ok => 'not_agreed',
            BusinessSms::normalizeMobile($member->mobile) === null || ! $member->canGetSms() => 'no_mobile',
            isset($told[(string) $member->getKey()]) => 'told',
            default => null,
        };
    }

    /** Who had one today. @return array<string, true> */
    public static function told(Business $business): array
    {
        return CoopStatement::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('day', CoopSettings::today())->pluck('party_id')->mapWithKeys(fn ($id) => [(string) $id => true])->all();
    }

    /**
     * The texts for some members and what they take from the balance.
     *
     * @param  list<string>|null  $pick  null: everybody who agreed
     * @return array{ready: list<array{party: Party, body: string}>, preview: array{count: int, segments: int, balance: int, enough: bool}}
     */
    public static function plan(Business $business, ?array $pick): array
    {
        $told = self::told($business);
        $ready = Members::active($business)->filter(fn (Party $p) => ($pick === null || in_array((string) $p->getKey(), $pick, true)) && self::block($p, $told) === null)->take((int) CoopSettings::get('sms_max'))->values();
        $sums = Passbook::many((string) $business->getKey(), $ready->map(fn (Party $p) => (string) $p->getKey())->all());
        $ready = $ready->map(fn (Party $p) => ['party' => $p, 'body' => self::text($business, $p, $p->member_number, $sums[(string) $p->getKey()])])->all();

        return ['ready' => $ready, 'preview' => BusinessSms::preview($business, array_map(fn (array $r) => [(string) $r['party']->mobile, $r['body']], $ready))];
    }

    /**
     * Send what plan() showed.
     *
     * @param  array{ready: list<array{party: Party, body: string}>, preview: array<string, mixed>}  $plan
     * @return array{sent: int, failed: int, empty: bool}
     *
     * @throws CoopException sms_hours, sms_nobody, sms_balance
     */
    public static function send(Business $business, array $plan, ?string $userId, bool $monthly = false): array
    {
        [$from, $until] = (array) CoopSettings::get('sms_hours');
        self::open() || throw new CoopException('sms_hours', ['from' => Display::number($from), 'until' => Display::number($until)], 'pick', 'coop_passbook');
        $plan['ready'] === [] && throw new CoopException('sms_nobody', [], 'pick', 'coop_passbook');
        $monthly || $plan['preview']['enough'] || throw new CoopException('sms_balance', [], 'pick', 'coop_passbook');
        $done = ['sent' => 0, 'failed' => 0, 'empty' => false];

        foreach ($plan['ready'] as ['party' => $party, 'body' => $body]) {
            $id = (new CoopStatement)->newUniqueId();

            // Only the press that took the row sends it.
            if (CoopStatement::query()->withoutGlobalScope('business')->toBase()->insertOrIgnore(['id' => $id, 'business_id' => $business->getKey(), 'party_id' => $party->getKey(), 'day' => CoopSettings::today(), 'monthly' => $monthly, 'state' => CoopStatement::SENDING, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]) !== 1) {
                continue;
            }

            $row = CoopStatement::query()->withoutGlobalScope('business')->findOrFail($id);

            try {
                $message = BusinessSms::send($business, (string) $party->mobile, $body, self::PURPOSE, $party, $row, $userId);
            } catch (Throwable $e) {
                Log::warning('coop_statement failed', ['id' => $id, 'error' => $e->getMessage()]);
                $row->forceFill(['state' => CoopStatement::FAILED])->save();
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
            $row->forceFill(['state' => $ok ? CoopStatement::SENT : CoopStatement::FAILED, 'sms_message_id' => $message->getKey()])->save();
            $done[$ok ? 'sent' : 'failed']++;
        }

        $done['sent'] + $done['failed'] > 0 && Audit::record('community.association.passbook.sms', $business, summary: __('coop_passbook.audit.sms', ['n' => Display::number($done['sent'])], 'bn'), meta: array_diff_key($done, ['empty' => 1]) + ['monthly' => $monthly], business: $business);

        return $done;
    }

    /** The job: once a month, for societies that switched it on. @return int how many were sent */
    public static function run(): int
    {
        $day = CarbonImmutable::now('Asia/Dhaka');
        $first = (int) CoopSettings::get('sms_day');
        $sent = 0;

        if (! self::open() || $day->day < $first || $day->day >= $first + self::TRIES) {
            return 0;
        }

        Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereRaw("COALESCE(settings->'association'->>'sms_monthly', 'false') = 'true'")
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M49')->where('enabled', true))
            ->orderBy('id')->each(function (Business $business) use (&$sent, $day) {
                try {
                    // Who had one this month, by the job or by hand, waits for the next.
                    $had = CoopStatement::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('day', '>=', $day->startOfMonth()->toDateString())->pluck('party_id')->map(strval(...))->all();
                    $plan = self::plan($business, Members::active($business)->map(fn (Party $p) => (string) $p->getKey())->diff($had)->values()->all());

                    if ($plan['ready'] === []) {
                        return;
                    }

                    $done = self::send($business, $plan, null, true);
                    $sent += $done['sent'];
                    $done['empty'] && Notify::send($business, null, 'coop.sms_empty', ['title_key' => 'coop_passbook.sms_empty.title', 'body_key' => 'coop_passbook.sms_empty.body', '_dedupe' => $business->getKey().':'.$day->format('Y-m')], route('panel.coop_passbook.index', absolute: false));
                } catch (Throwable $e) {
                    // One society never stops the others.
                    Log::warning('coop_statement failed', ['business' => (string) $business->getKey(), 'error' => $e->getMessage()]);
                }
            });

        return $sent;
    }

    /** Is it an hour in which people get SMS? */
    public static function open(): bool
    {
        [$from, $until] = (array) CoopSettings::get('sms_hours');
        $hour = CarbonImmutable::now('Asia/Dhaka')->hour;

        return $hour >= $from && $hour < $until;
    }

    /** May the reader of the list of SMS not see what a member has (SmsMessage::shownBody)? */
    public static function veiled(): bool
    {
        return ! Access::allows('community.association.passbook.view') || ! Access::allows('community.association.loan.view');
    }

    /** The owner's account is deleted and the society closed with it. */
    public static function forget(string $userId): void
    {
        DB::table('coop_statements')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id'))->delete();
    }
}
