<?php

namespace App\Modules\MessMoney\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\MessException;
use App\Modules\Mess\Support\MessSettings;
use App\Modules\MessMoney\Models\MessMessage;
use App\Modules\MessMoney\Models\MessMonth;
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
 * M54.06 The account of a finished month by SMS, paid from the SMS the mess
 * bought (M22): off until the mess switches it on, only to who agreed, each
 * only his own, once for a month, in the hours of the day, after somebody saw
 * how many SMS it takes and said yes. Nothing goes by itself. Pattern:
 * CoopPassbook\Support\Statements. Added by hand (batch 33).
 */
final class AccountSms
{
    public const PURPOSE = 'mess_account';

    /** @param array<string, mixed> $row of figures.people */
    public static function text(Business $business, MessMonth $month, array $row): string
    {
        $was = app()->getLocale();
        $lang = $business->setting('document_language') === 'en' ? 'en' : 'bn';
        app()->setLocale($lang);

        try {
            // No empty paisa, and no sign for taka in English, which would make the text three times as long.
            $sum = fn (int $paisa) => (string) preg_replace('/\.(00|০০)$/u', '', $lang === 'en' ? str_replace('৳', 'Tk ', Money::show($paisa)) : Money::show($paisa));
            $rate = $month->figures['rate_paisa'];
            $balance = (int) $row['balance'];

            return (string) __($rate === null || $row['units'] === 0 ? 'mess_money.sms.text_no_rate' : 'mess_money.sms.text', ['mess' => mb_substr((string) $business->name, 0, 20), 'month' => Months::label(trim($month->month)), 'meals' => MemberAccount::meals($row['units']), 'rate' => $rate === null ? '' : $sum($rate),
                'balance' => __($balance === 0 ? 'mess_money.sms.even' : ($balance > 0 ? 'mess_money.sms.gets' : 'mess_money.sms.owes'), ['sum' => $sum($balance)])]);
        } finally {
            app()->setLocale($was);
        }
    }

    /**
     * Everybody on the paper of the month and why somebody gets none now.
     *
     * @return list<array{member: MessMember, row: array<string, mixed>, block: ?string}>
     */
    public static function people(Business $business, MessMonth $month): array
    {
        $told = MessMessage::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('month', $month->month)->pluck('party_id')->flip();
        $rows = collect($month->figures['people'])->whereNotNull('member_id')->keyBy('member_id');
        // His word of today counts, given on the newest time he belongs to the mess.
        $members = MessMember::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('party_id', $rows->pluck('party_id')->all())->with('party')->orderBy('joined_on')->get()->keyBy('party_id');

        return $rows->map(function (array $row) use ($members, $told) {
            $m = $members[$row['party_id']] ?? null;

            return $m === null ? null : ['member' => $m, 'row' => $row, 'block' => match (true) {
                isset($told[$row['party_id']]) => 'told',
                ! $m->sms_ok => 'not_agreed',
                BusinessSms::normalizeMobile($m->party?->mobile) === null || ! $m->party->canGetSms() => 'no_mobile',
                default => null,
            }];
        })->filter()->values()->all();
    }

    /**
     * The texts and what they take from the balance.
     *
     * @param  list<string>|null  $pick  member ids; null: everybody who can get one
     * @return array{ready: list<array{member: MessMember, body: string}>, preview: array<string, mixed>}
     */
    public static function plan(Business $business, MessMonth $month, ?array $pick = null): array
    {
        $ready = [];

        foreach (self::people($business, $month) as $p) {
            if ($p['block'] === null && ($pick === null || in_array((string) $p['member']->getKey(), $pick, true))) {
                $ready[] = ['member' => $p['member'], 'body' => self::text($business, $month, $p['row'])];
            }
        }

        return ['ready' => $ready, 'preview' => BusinessSms::preview($business, array_map(fn (array $r) => [(string) $r['member']->party->mobile, $r['body']], $ready))];
    }

    /**
     * @param  array{ready: list<array{member: MessMember, body: string}>, preview: array<string, mixed>}  $plan
     * @return array{sent: int, failed: int, empty: bool}
     */
    public static function send(Business $business, MessMonth $month, array $plan, string $userId): array
    {
        self::on($business) || throw new MessException('mess_money.errors.sms_off', 'pick');
        self::open() || throw new MessException('mess_money.errors.sms_hours', 'pick');
        $plan['ready'] === [] && throw new MessException('mess_money.errors.sms_nobody', 'pick');
        $plan['preview']['enough'] || throw new MessException('mess_money.errors.sms_balance', 'pick');
        $done = ['sent' => 0, 'failed' => 0, 'empty' => false];

        foreach ($plan['ready'] as ['member' => $member, 'body' => $body]) {
            $id = (new MessMessage)->newUniqueId();

            // Only the press that took the row sends it.
            if (MessMessage::query()->withoutGlobalScope('business')->toBase()->insertOrIgnore(['id' => $id, 'business_id' => $business->getKey(), 'member_id' => $member->getKey(), 'party_id' => $member->party_id, 'month' => $month->month, 'state' => MessMessage::SENDING, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]) !== 1) {
                continue;
            }

            $row = MessMessage::query()->withoutGlobalScope('business')->findOrFail($id);

            try {
                $message = BusinessSms::send($business, (string) $member->party->mobile, $body, self::PURPOSE, $member->party, $row, $userId);
            } catch (Throwable $e) {
                Log::warning('mess_account sms failed', ['id' => $id, 'error' => $e->getMessage()]);
                $row->forceFill(['state' => MessMessage::FAILED])->save();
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
            $row->forceFill(['state' => $ok ? MessMessage::SENT : MessMessage::FAILED, 'sms_message_id' => $message->getKey()])->save();
            $done[$ok ? 'sent' : 'failed']++;
        }

        $done['sent'] + $done['failed'] > 0 && Audit::record('home.mess.account.sms', $business, summary: __('mess_money.audit.sms', ['n' => Display::number($done['sent'])], 'bn'), meta: ['sent' => $done['sent'], 'failed' => $done['failed'], 'month' => trim($month->month)], business: $business);

        return $done;
    }

    public static function on(Business $business): bool
    {
        return (bool) MessSettings::of($business)['sms_close'];
    }

    /** Is it an hour in which people get SMS? */
    public static function open(): bool
    {
        [$from, $until] = self::hours();
        $hour = CarbonImmutable::now('Asia/Dhaka')->hour;

        return $hour >= $from && $hour < $until;
    }

    /** @return array{0: int, 1: int} */
    public static function hours(): array
    {
        return (array) config('hisabdali.mess.sms_hours', [9, 20]);
    }

    /** May the reader of the list of SMS not see what a member gets or owes (SmsMessage::shownBody)? */
    public static function veiled(): bool
    {
        return ! Access::allows('home.mess.account.view');
    }

    /** The owner's account is deleted and the mess closed with it. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('mess_messages')->whereIn('business_id', clone $closed)->delete();
        DB::table('mess_costs')->whereIn('business_id', clone $closed)->delete();

        foreach (MessMonth::query()->withoutGlobalScope('business')->whereIn('business_id', clone $closed)->get() as $row) {
            $row->forceFill(['figures' => ['people' => array_map(fn (array $p) => ['name' => '', 'seat' => ''] + $p, $row->figures['people'])] + $row->figures])->save();
        }
    }
}
