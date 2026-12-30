<?php

namespace App\Modules\Sms\Support;

use App\Models\Business;
use App\Modules\Parties\Models\Party;
use App\Modules\Sms\Models\SmsMessage;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * M22.06 Business SMS: the cost preview, sending with the charge to the
 * business's SMS balance, and delivery reports with the refund (SRS R1
 * Part 7 §7.7, BR-M22.06-01 to -03, BR-M22.07-02). Part of the batch-5 SMS
 * contract; M10.05 (statements and dues reminders) and later modules send
 * through here only. Written by hand.
 *
 *     $preview = BusinessSms::preview($business, [['01712345678', $text], ...]);
 *     // ['count' => 2, 'segments' => 2, 'balance' => 120, 'enough' => true]
 *
 *     $sms = BusinessSms::send($business, $party->mobile, $text, 'dues_reminder', $party, $voucher, $userId);
 *     $sms->status; // sent, failed or no_balance
 *
 * A message that cannot go is still logged, with nothing taken:
 *  - status no_balance when the balance holds fewer segments than the text
 *    needs (stop at zero, BR-M22.07-02); the caller shows its in-app list;
 *  - status failed with error invalid_mobile, body_length (1 to 1,000
 *    characters), too_long (more than 15 segments) or opt_out (the party
 *    said no SMS, M10.05 parties.sms_opt_out).
 * Otherwise the segments are taken in one transaction (wallet entry
 * "send"), then the gateway is called outside the transaction; a failure
 * gives the segments back at once (wallet entry "refund").
 */
final class BusinessSms
{
    /**
     * Cost preview for a list of [mobile, body] (or ['mobile' => …, 'body' => …]):
     * ['count'=>n, 'segments'=>total, 'balance'=>b, 'enough'=>bool].
     */
    public static function preview(Business $business, array $messages): array
    {
        $count = 0;
        $segments = 0;

        foreach ($messages as $message) {
            $message = (array) $message;
            $body = (string) ($message['body'] ?? $message[1] ?? '');
            $count++;
            $segments += SmsText::segments(self::cleanBody($body));
        }

        $balance = SmsWallet::balance($business);

        return ['count' => $count, 'segments' => $segments, 'balance' => $balance, 'enough' => $balance >= $segments];
    }

    /**
     * Sends one business-paid SMS: refuses (status 'no_balance', nothing
     * deducted) when balance < segments or SMS is stopped at zero; otherwise
     * deducts in one transaction (wallet entry reason 'send'), stores the
     * sms_messages row, hands it to the gateway; a failed send refunds the
     * segments (reason 'refund'). Returns the SmsMessage.
     */
    public static function send(Business $business, string $mobile, string $body, string $purpose, ?Party $party = null, ?Model $ref = null, ?string $userId = null): SmsMessage
    {
        if (preg_match('/^[a-z][a-z0-9_]{1,29}$/', $purpose) !== 1) {
            throw new InvalidArgumentException('SMS purpose must be 2 to 30 lower-case letters, digits or _.');
        }

        $number = self::normalizeMobile($mobile);
        $body = self::cleanBody($body);
        $segments = SmsText::segments($body);

        $message = new SmsMessage;
        $message->forceFill([
            'business_id' => $business->getKey(),
            'party_id' => $party?->getKey(),
            'mobile' => $number ?? mb_substr(trim($mobile), 0, 20),
            'body' => $body,
            'segments' => $segments,
            'unicode' => $body !== '' && SmsText::isUnicode($body),
            'purpose' => $purpose,
            'status' => SmsMessage::QUEUED,
            'charged' => false,
            'ref_type' => $ref?->getMorphClass(),
            'ref_id' => $ref ? (string) $ref->getKey() : null,
            'created_by' => $userId,
        ]);

        $problem = match (true) {
            $number === null => 'invalid_mobile',
            $body === '' || mb_strlen($body) > (int) SmsSettings::get('max_body') => 'body_length',
            $segments > (int) SmsSettings::get('max_segments') => 'too_long',
            self::optedOut($party) => 'opt_out',
            default => null,
        };

        if ($problem !== null) {
            $message->forceFill(['status' => SmsMessage::FAILED, 'error' => $problem])->save();

            return $message;
        }

        $alert = $before = null;
        $left = 0;
        $charged = DB::transaction(function () use ($business, $message, $segments, $userId, &$alert, &$before, &$left) {
            $wallet = SmsWallet::lockedAccount($business);

            if ((int) $wallet->balance < $segments) {
                $message->forceFill(['status' => SmsMessage::NO_BALANCE, 'error' => 'no_balance'])->save();

                return false;
            }

            $message->forceFill(['charged' => true])->save();
            $before = $wallet->alert_level;
            $left = SmsWallet::take($business, $wallet, $segments, $message, $userId);
            $alert = $wallet->alert_level === $before ? null : $wallet->alert_level;

            return true;
        });

        if (! $charged) {
            return $message;
        }

        $gateway = SmsGateways::current();

        try {
            $result = $gateway->send($number, $body, SmsSettings::get('sender_id'));
        } catch (\Throwable $e) {
            report($e);
            $result = ['ok' => false, 'provider_ref' => null, 'error' => 'gateway_error'];
        }

        $message->gateway = SmsGateways::name($gateway);

        if ((bool) ($result['ok'] ?? false)) {
            $message->forceFill([
                'status' => SmsMessage::SENT,
                'provider_ref' => isset($result['provider_ref']) ? mb_substr((string) $result['provider_ref'], 0, 100) : null,
                'sent_at' => now(),
            ])->save();
            // BR-M22.07-03, only for an SMS that went: "used up" is not true of one that comes back.
            $alert !== null && DB::afterCommit(fn () => SmsWallet::tellOwner($business, $alert, $left));

            return $message;
        }

        $message->forceFill([
            'status' => SmsMessage::FAILED,
            'error' => mb_substr((string) ($result['error'] ?? 'gateway_failed'), 0, 250),
        ])->save();

        self::refund($message, $userId);
        $alert !== null && SmsWallet::unmark($business, $before);

        return $message->refresh();
    }

    /**
     * A delivery report, from the gateway or set by the owner on the log
     * page: delivered, or failed with a reason. A failure within 24 hours
     * of sending gives the segments back (BR-M22.06-02); after that the
     * message stays charged. Only a queued or sent message takes a report.
     * Returns true when segments were given back.
     *
     * @throws SmsException not_open (the message already has its final status)
     */
    public static function report(SmsMessage $message, string $status, ?string $error = null, ?string $userId = null, bool $byHand = false): bool
    {
        if (! in_array($status, [SmsMessage::DELIVERED, SmsMessage::FAILED], true)) {
            throw new InvalidArgumentException('A delivery report is delivered or failed.');
        }

        return DB::transaction(function () use ($message, $status, $error, $userId, $byHand) {
            $row = SmsMessage::withoutGlobalScope('business')->whereKey($message->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($row->status, [SmsMessage::QUEUED, SmsMessage::SENT], true)) {
                throw new SmsException('not_open');
            }

            $old = $row->status;
            $refunded = false;

            if ($status === SmsMessage::DELIVERED) {
                $row->forceFill(['status' => SmsMessage::DELIVERED, 'delivered_at' => now()])->save();
            } else {
                $row->forceFill(['status' => SmsMessage::FAILED, 'error' => mb_substr((string) ($error ?: 'failed'), 0, 250)])->save();
                $refunded = self::withinRefundWindow($row) && self::refund($row, $userId);
            }

            if ($byHand) {
                Audit::record(
                    'core.notification.sms.status_set',
                    $row,
                    summary: __($refunded ? 'sms.audit.status_refunded' : 'sms.audit.status_set', ['status' => __('sms.options.status.'.$status, [], 'bn'), 'count' => $row->segments], 'bn'),
                    changes: ['status' => [$old, $status]],
                    meta: array_filter(['error' => $status === SmsMessage::FAILED ? $row->error : null, 'refunded' => $refunded]),
                    business: (string) $row->business_id,
                );
            }

            $message->setRawAttributes($row->getAttributes(), true);

            return $refunded;
        });
    }

    /** Was the message sent (or made) less than refund_hours ago? */
    public static function withinRefundWindow(SmsMessage $message): bool
    {
        $from = $message->sent_at ?? $message->created_at;

        return $from === null || Carbon::parse($from)->addHours((int) SmsSettings::get('refund_hours'))->isFuture();
    }

    /** Gives a charged message's segments back once (wallet entry "refund"). True when it did. */
    public static function refund(SmsMessage $message, ?string $userId = null): bool
    {
        return DB::transaction(function () use ($message, $userId) {
            $row = SmsMessage::withoutGlobalScope('business')->whereKey($message->getKey())->lockForUpdate()->firstOrFail();

            if (! $row->charged || $row->refunded_at !== null || $row->segments < 1) {
                return false;
            }

            $row->forceFill(['refunded_at' => now()])->save();
            $business = $row->business()->firstOrFail();
            SmsWallet::credit($business, (int) $row->segments, 'refund', $row, $userId);
            $message->setRawAttributes($row->getAttributes(), true);

            return true;
        });
    }

    /** "০১৭১২-৩৪৫৬৭৮" or "01712345678" → "+8801712345678"; null when it is not a Bangladeshi mobile (BR-TXT-04). */
    public static function normalizeMobile(?string $mobile): ?string
    {
        $value = BanglaInput::mobile((string) $mobile);

        return is_string($value) && preg_match('/^\+8801[3-9]\d{8}$/', $value) === 1 ? $value : null;
    }

    /** Line breaks made plain and the ends trimmed, so the count matches what is sent. */
    private static function cleanBody(string $body): string
    {
        return trim(str_replace("\r\n", "\n", $body));
    }

    /** M10.05: a party that asked for no SMS gets none, whatever else says (sms_opt_out, when that column exists). */
    private static function optedOut(?Party $party): bool
    {
        return $party !== null && (bool) $party->getAttribute('sms_opt_out');
    }
}
