<?php

namespace App\Modules\DailyDeposits\Support;

use App\Models\Business;
use App\Modules\DailyDeposits\Models\DailyDeposit;
use App\Modules\Notifications\Support\QuietHours;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartySms;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\BusinessSms;
use App\Modules\Sms\Support\SmsText;
use App\Modules\Sms\Support\SmsWallet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M38.02 An SMS to the driver for each deposit: how much, for which day and
 * what is still owed; paid from the SMS the business bought. Off at the
 * start. Writing a deposit only marks its row, so a slow gateway holds up
 * nobody; the job sends within a minute, or in the morning when it was
 * written at night. The row is taken before the message goes, so no
 * deposit is told twice. One that was reversed meanwhile, or is late, is
 * left out, and so is everything waiting when the switch goes off.
 * Added by hand (batch 21).
 */
final class DepositSms
{
    public const PURPOSE = 'daily_deposit';

    /** Values a new deposit starts with. @return array<string, mixed> */
    public static function start(Business $business, Party $party): array
    {
        if ((int) DailySettings::of($business)['sms'] !== 1 || ! $party->canGetSms()) {
            return [];
        }

        return ['sms_state' => DailyDeposit::SMS_WAITING, 'sms_from' => QuietHours::release(now()) ?? now()];
    }

    /** The job, every minute. @return array{sent: int, failed: int, skipped: int} */
    public static function run(): array
    {
        $done = ['sent' => 0, 'failed' => 0, 'skipped' => 0];

        // Stopped half way: it may have gone out, so it is never sent again.
        self::rows()->where('sms_state', DailyDeposit::SMS_SENDING)->where('updated_at', '<', now()->subMinutes((int) DailySettings::get('sms_stuck_minutes')))
            ->update(['sms_state' => DailyDeposit::SMS_FAILED, 'sms_reason' => 'interrupted']);

        if (QuietHours::release(now()) !== null) {
            return $done;
        }

        $ids = self::rows()->where('sms_state', DailyDeposit::SMS_WAITING)->where('sms_from', '<=', now())->orderBy('created_at')->orderBy('id')->limit((int) DailySettings::get('sms_batch'))->pluck('id');

        foreach ($ids as $id) {
            // Only the run that took the row sends it.
            if (self::rows()->whereKey($id)->where('sms_state', DailyDeposit::SMS_WAITING)->update(['sms_state' => DailyDeposit::SMS_SENDING, 'updated_at' => now()]) !== 1) {
                continue;
            }

            $deposit = self::rows()->with(['voucher', 'party', 'business', 'asset'])->findOrFail($id);

            try {
                // Batch 49 (M31.03): the owner switched the daily deposit off meanwhile.
                $result = ModuleSwitch::on($deposit->business, 'M38') ? self::send($deposit) : ['sms_state' => DailyDeposit::SMS_SKIPPED, 'sms_reason' => 'switched_off'];
            } catch (Throwable $e) {
                Log::warning('daily_deposits.sms failed', ['id' => (string) $id, 'error' => $e->getMessage()]);
                $result = ['sms_state' => DailyDeposit::SMS_FAILED, 'sms_reason' => 'gateway_error'];
            }

            $deposit->forceFill($result)->save();
            $done[$result['sms_state']]++;
        }

        return $done;
    }

    /** In the language of the business's papers, in as few words as can be. */
    public static function text(Business $business, string $day, int $amount, int $owed): string
    {
        $lang = $business->setting('document_language') === 'en' ? 'en' : 'bn';
        $digits = fn (string $v) => $lang === 'bn' ? PartySms::digits($v) : $v;
        $money = fn (int $paisa) => $digits(self::plain($paisa));

        return (string) __('daily_deposits.sms.'.($owed < 0 ? 'advance' : ($owed === 0 ? 'clear' : 'owed')), [
            'business' => mb_substr((string) $business->name, 0, 25), 'day' => $digits(substr($day, 8, 2).'/'.substr($day, 5, 2)), 'amount' => $money($amount), 'owed' => $money(abs($owed)),
        ], $lang);
    }

    /** What one costs, for the page with the switch. @return array{text: string, segments: int, balance: int} */
    public static function example(Business $business): array
    {
        $text = self::text($business, DailySettings::today(), 70000, 20000);

        return ['text' => $text, 'segments' => SmsText::segments($text), 'balance' => (int) SmsWallet::balance($business)];
    }

    /** The switch went off: nothing that waits goes out later. */
    public static function forget(Business $business): void
    {
        self::rows()->where('business_id', $business->getKey())->where('sms_state', DailyDeposit::SMS_WAITING)->update(['sms_state' => DailyDeposit::SMS_SKIPPED, 'sms_reason' => 'switched_off']);
    }

    /** @return array<string, mixed> */
    private static function send(DailyDeposit $deposit): array
    {
        $business = $deposit->business;
        $skip = fn (string $why) => ['sms_state' => DailyDeposit::SMS_SKIPPED, 'sms_reason' => $why];

        $why = match (true) {
            $business === null || in_array($business->status, ['suspended', 'closed'], true) => 'business',
            (int) DailySettings::of($business)['sms'] !== 1 => 'switched_off',
            ! $deposit->counts() => 'reversed',
            $deposit->party === null || ! $deposit->party->canGetSms() => 'no_mobile',
            // Not when it had to wait for the morning: that time does not count.
            max($deposit->created_at, $deposit->sms_from)->copy()->addHours((int) DailySettings::get('sms_late_hours'))->isPast() => 'late',
            default => null,
        };

        if ($why !== null) {
            return $skip($why);
        }

        $body = self::text($business, $deposit->day->toDateString(), $deposit->amount_paisa, DriverMoney::after($deposit));
        $message = BusinessSms::send($business, (string) $deposit->party->mobile, $body, self::PURPOSE, $deposit->party, $deposit, $deposit->created_by === null ? null : (string) $deposit->created_by);

        return ['sms_message_id' => $message->getKey()] + (in_array($message->status, [SmsMessage::SENT, SmsMessage::DELIVERED], true)
            ? ['sms_state' => DailyDeposit::SMS_SENT, 'sms_reason' => null]
            : ['sms_state' => DailyDeposit::SMS_FAILED, 'sms_reason' => $message->status === SmsMessage::NO_BALANCE ? 'no_balance' : mb_substr((string) $message->error, 0, 60)]);
    }

    /** "700" or "700.50", South Asian commas left out: every letter costs. */
    private static function plain(int $paisa): string
    {
        return $paisa % 100 === 0 ? (string) intdiv($paisa, 100) : intdiv($paisa, 100).'.'.str_pad((string) ($paisa % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function rows(): Builder
    {
        return DailyDeposit::query()->withoutGlobalScope('business');
    }
}
