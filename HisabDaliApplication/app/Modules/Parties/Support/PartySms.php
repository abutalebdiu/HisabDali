<?php

namespace App\Modules\Parties\Support;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyReminderLog;
use App\Modules\Sms\Support\BusinessSms;
use App\Modules\Sms\Support\SmsText;
use App\Modules\Sms\Support\SmsWallet;
use App\Modules\Templates\Models\NotificationTemplate;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M10.05 SMS to parties, paid from the business's SMS balance (SRS R1
 * Part 7 §7.1). Sends through the SMS contract of the Sms module
 * (BusinessSms, SmsText, SmsWallet; M22.06, M22.07) and writes one
 * party_reminder_logs row per try.
 *
 *  - Statement after a posted sale, collection or sale return of a party
 *    with sms_statement on (BR-M10.05-05). Sales calls afterPost() after
 *    its voucher is saved; the SMS goes after the database commit, so a
 *    sale that fails sends nothing. A reversal sends nothing.
 *  - Dues reminder and month-end statement (DuesReminder job, "send now").
 *
 * The text holds only the business name, the party's due at sending time,
 * the date and the business's contact number, in Bangla digits
 * (BR-M10.05-03, BR-NUM-04). The templates party.dues_reminder and
 * party.statement (M22.03) are used when active; otherwise the texts in
 * lang/bn/parties.php "sms".
 *
 * Without the Sms module nothing is sent and the try is logged as
 * skipped (reason no_sms), so a sale never fails because of SMS.
 */
final class PartySms
{
    private const BN = ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯'];

    /** Is the Sms module (Agent G's contract) installed? */
    public static function available(): bool
    {
        return class_exists(BusinessSms::class) && class_exists(SmsText::class) && class_exists(SmsWallet::class);
    }

    /**
     * Hook for Sales: queue the statement SMS of a voucher just saved. It
     * runs after the surrounding transaction commits (at once when there
     * is none) and never throws into the sale.
     */
    public static function afterPost(Voucher $voucher, ?string $userId = null): void
    {
        $id = (string) $voucher->getKey();

        DB::afterCommit(function () use ($id, $userId) {
            try {
                self::statement($id, $userId);
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    /** Send the statement SMS of one posted voucher, once. Null when none is due. */
    public static function statement(string $voucherId, ?string $userId = null): ?PartyReminderLog
    {
        $voucher = Voucher::withoutGlobalScope('business')->find($voucherId);

        if ($voucher === null || $voucher->status !== 'posted' || ! $voucher->party_id
            || ! in_array($voucher->voucher_type, (array) PartiesSettings::get('sms.statement_types'), true)) {
            return null;
        }

        if ($voucher->voucher_type === 'sale' && (int) $voucher->due_paisa <= 0 && ! PartiesSettings::get('sms.statement_on_paid_sale')) {
            return null;
        }

        $party = Party::withoutGlobalScope('business')->where('business_id', $voucher->business_id)->find($voucher->party_id);

        if ($party === null || ! $party->sms_statement || ! $party->canGetSms()) {
            return null;
        }

        $already = PartyReminderLog::withoutGlobalScope('business')->where('business_id', $voucher->business_id)
            ->where('kind', 'statement')->where('voucher_id', $voucher->getKey())->where('status', PartyReminderLog::SENT)->exists();

        if ($already) {
            return null;
        }

        $business = Business::findOrFail($voucher->business_id);
        $balance = PartyBalances::receivable((string) $business->getKey(), (string) $party->id);
        $body = self::statementText($business, $voucher, $balance);

        return self::deliver($business, $party, $body, 'statement', 'statement', $voucher, $userId, $balance, null, (string) $voucher->getKey());
    }

    /**
     * Send one SMS to a party and log what came of it. A party without a
     * mobile, or who said no to SMS, gets nothing (logged as skipped).
     */
    public static function deliver(Business $business, Party $party, string $body, string $kind, string $purpose, ?Model $ref = null, ?string $userId = null, int $due = 0, ?string $oldest = null, ?string $voucherId = null): PartyReminderLog
    {
        $log = new PartyReminderLog;
        $log->forceFill([
            'business_id' => $business->getKey(),
            'party_id' => $party->getKey(),
            'kind' => $kind,
            'due_paisa' => $due,
            'oldest_on' => $oldest,
            'voucher_id' => $voucherId,
            'run_on' => now('Asia/Dhaka')->toDateString(),
            'created_by' => $userId,
        ]);

        if (! $party->mobile) {
            return self::finish($log, PartyReminderLog::SKIPPED, 'no_mobile');
        }
        if ($party->sms_opt_out) {
            return self::finish($log, PartyReminderLog::SKIPPED, 'opt_out');
        }
        if (! self::available()) {
            return self::finish($log, PartyReminderLog::SKIPPED, 'no_sms');
        }

        $log->segments = SmsText::segments($body);
        $message = BusinessSms::send($business, (string) $party->mobile, $body, $purpose, $party, $ref, $userId);
        $log->sms_message_id = $message->getKey();

        return match ((string) $message->status) {
            'no_balance' => self::finish($log, PartyReminderLog::NO_BALANCE, 'no_balance'),
            'failed' => self::finish($log, PartyReminderLog::FAILED, 'failed'),
            default => self::finish($log, PartyReminderLog::SENT, null),
        };
    }

    /** Text of a dues reminder (template party.dues_reminder). */
    public static function reminderText(Business $business, int $due): string
    {
        $values = ['business' => $business->name, 'amount' => self::amount($due), 'phone' => self::contact($business)];

        return self::template('party.dues_reminder', $values) ?? self::text('reminder', $values);
    }

    /** Text of the month-end statement; with the link to the party's account when there is one (StatementLinks, batch 50). */
    public static function monthlyText(Business $business, int $due, DateTimeInterface $date, ?string $link = null): string
    {
        return self::text($link === null ? 'monthly' : 'monthly_link', ['link' => (string) $link, 'business' => $business->name, 'amount' => self::amount($due), 'date' => self::date($date), 'phone' => self::contact($business)]);
    }

    /** Text of the statement after a voucher. */
    public static function statementText(Business $business, Voucher $voucher, int $balance): string
    {
        $values = [
            'business' => $business->name,
            'date' => self::date($voucher->voucher_date),
            'balance' => self::amount(abs($balance)),
            'phone' => self::contact($business),
        ];

        if ($voucher->voucher_type === 'sale') {
            $values['amount'] = self::amount((int) $voucher->due_paisa);

            // The template says "মোট বাকি"; an advance (balance below zero) uses the module's own text.
            return ($balance >= 0 ? self::template('party.statement', $values) : null)
                ?? self::text($balance >= 0 ? 'sale' : 'sale_advance', $values);
        }

        $values['amount'] = self::amount((int) $voucher->total_paisa);
        $key = $voucher->voucher_type === 'collection' ? 'collection' : 'sale_return';

        return self::text($balance >= 0 ? $key : $key.'_advance', $values);
    }

    /** 250000 paisa → "২,৫০০.০০" (South Asian grouping, Bangla digits, no ৳ sign). */
    public static function amount(int $paisa): string
    {
        $paisa = abs($paisa);
        $whole = (string) intdiv($paisa, 100);
        $last3 = substr($whole, -3);
        $rest = substr($whole, 0, -3);
        $grouped = $rest === '' ? $last3 : preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).','.$last3;

        return self::digits($grouped.'.'.str_pad((string) ($paisa % 100), 2, '0', STR_PAD_LEFT));
    }

    /** A date as ১৩/১২/২০২৬. */
    public static function date(mixed $date): string
    {
        $date = $date instanceof DateTimeInterface ? $date : Carbon::parse((string) $date);

        return self::digits($date->format('d/m/Y'));
    }

    /** English digits to Bangla when SMS are in Bangla. */
    public static function digits(string $value): string
    {
        return PartiesSettings::get('sms.locale') === 'bn' ? strtr($value, self::BN) : $value;
    }

    /**
     * The business's contact number: the memo phone the owner set
     * (M12.04), else the owner's mobile, as 01XXXXXXXXX.
     */
    public static function contact(Business $business): string
    {
        $phone = ($business->settings ?? [])['memo_phone'] ?? null;
        $phone = $phone ?: User::query()->whereKey($business->owner_id)->value('mobile');
        $phone = (string) $phone;

        if (str_starts_with($phone, '+88')) {
            $phone = substr($phone, 3);
        }

        return self::digits($phone);
    }

    private static function template(string $key, array $values): ?string
    {
        if (! class_exists(NotificationTemplate::class)) {
            return null;
        }

        $rendered = NotificationTemplate::render($key, 'sms', (string) PartiesSettings::get('sms.locale'), $values);

        return $rendered['body'] ?? null;
    }

    private static function text(string $key, array $values): string
    {
        return (string) __('parties.sms.'.$key, $values, (string) PartiesSettings::get('sms.locale'));
    }

    private static function finish(PartyReminderLog $log, string $status, ?string $reason): PartyReminderLog
    {
        $log->forceFill(['status' => $status, 'reason' => $reason])->save();

        return $log;
    }
}
