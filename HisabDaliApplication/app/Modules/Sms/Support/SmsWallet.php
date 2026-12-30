<?php

namespace App\Modules\Sms\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Models\SmsWalletAccount;
use App\Modules\Sms\Models\SmsWalletEntry;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * M22.07 SMS balance of a business, in segments (SRS R1 Part 7 §7.8).
 * Part of the batch-5 SMS contract. Written by hand.
 *
 *     SmsWallet::balance($business);                                     // 120
 *     SmsWallet::credit($business, 500, 'purchase', $order, $userId);    // 620
 *     SmsWallet::lowLimit($business);                                    // 50 (owner's setting)
 *     SmsWallet::isLow($business);                                       // false
 *
 * The balance changes only here and in BusinessSms::send (which takes
 * segments through take()), every change with one sms_wallet_entries row
 * keeping the balance after it, under a row lock on the business's wallet.
 * It never goes below 0 (BR-M22.07-01, also a database CHECK).
 *
 * Alerts (BR-M22.07-03): one when the balance falls to the owner's limit or
 * below, one when it reaches 0; no new alert until a purchase or grant
 * lifts it above the limit. The alert is a notice in the app (Notify, types
 * sms.balance_low and sms.balance_empty) with the page to buy SMS, and shows
 * on the balance page and on the dashboard card (alert_level).
 *
 * Works outside the panel too (jobs, admin grants): every query names the
 * business and skips the panel's business scope.
 */
final class SmsWallet
{
    /** Segments left (0 when the business never had SMS). */
    public static function balance(Business $business): int
    {
        return (int) (SmsWalletAccount::withoutGlobalScope('business')
            ->where('business_id', $business->getKey())->value('balance') ?? 0);
    }

    /** The wallet row (made with 0 when missing), not locked. */
    public static function account(Business $business): SmsWalletAccount
    {
        self::ensure($business);

        return SmsWalletAccount::withoutGlobalScope('business')->where('business_id', $business->getKey())->firstOrFail();
    }

    /**
     * Adds segments (reason: purchase|grant|refund|adjust); writes a wallet
     * entry with balance_after; Audit::record. Returns new balance.
     */
    public static function credit(Business $business, int $segments, string $reason, ?Model $ref = null, ?string $userId = null, ?string $note = null): int
    {
        if (! in_array($reason, SmsWalletEntry::CREDIT_REASONS, true)) {
            throw new InvalidArgumentException("SMS credit reason must be one of: ".implode(', ', SmsWalletEntry::CREDIT_REASONS));
        }

        if ($segments < 1 || $segments > (int) SmsSettings::get('max_credit')) {
            throw new InvalidArgumentException('SMS credit must be 1 to '.SmsSettings::get('max_credit').' segments.');
        }

        return DB::transaction(function () use ($business, $segments, $reason, $ref, $userId, $note) {
            $wallet = self::lockedAccount($business);
            $before = (int) $wallet->balance;
            $after = $before + $segments;

            $wallet->balance = $after;
            // BR-M22.07-03: only a purchase or a grant opens the way for a new alert.
            if (in_array($reason, [SmsWalletEntry::PURCHASE, SmsWalletEntry::GRANT], true)) {
                $limit = self::lowLimit($business);
                if ($after > $limit) {
                    $wallet->alert_level = null;
                } elseif ($wallet->alert_level === SmsWalletAccount::EMPTY) {
                    // Above 0 again but still low: the low alert was given already.
                    $wallet->alert_level = SmsWalletAccount::LOW;
                }
            }
            $wallet->save();

            $entry = self::entry($business, $segments, $reason, $after, $ref, $userId, $note);

            Audit::record(
                'core.notification.sms.credited',
                $entry,
                summary: __('sms.audit.credited', ['count' => $segments, 'reason' => __('sms.reasons.'.$reason, [], 'bn')], 'bn'),
                changes: ['balance' => [$before, $after]],
                meta: array_filter(['reason' => $reason, 'note' => $note, 'ref_type' => $ref?->getMorphClass(), 'ref_id' => $ref ? (string) $ref->getKey() : null]),
                business: $business,
            );

            return $after;
        });
    }

    /** The owner's "কত SMS বাকি থাকলে জানাবে" (businesses.settings sms.low_balance_alert), default from config. 0 = no alert. */
    public static function lowLimit(Business $business): int
    {
        $own = data_get((array) ($business->settings ?? []), 'sms.low_balance_alert');
        $limit = is_numeric($own) ? (int) $own : (int) SmsSettings::get('low_balance_alert');

        return max(0, min($limit, (int) SmsSettings::get('low_balance_alert_max')));
    }

    /** At or below the owner's limit, or used up (0 is always low, even with no alert set). */
    public static function isLow(Business $business): bool
    {
        $balance = self::balance($business);
        $limit = self::lowLimit($business);

        return $balance === 0 || ($limit > 0 && $balance <= $limit);
    }

    /**
     * The wallet row under a row lock. Call inside a DB::transaction.
     *
     * @internal BusinessSms and this class only.
     */
    public static function lockedAccount(Business $business): SmsWalletAccount
    {
        self::ensure($business);

        return SmsWalletAccount::withoutGlobalScope('business')
            ->where('business_id', $business->getKey())->lockForUpdate()->firstOrFail();
    }

    /**
     * Takes the segments of one SMS from a locked wallet that holds enough
     * (BR-M22.06-01, wallet entry reason "send") and marks the low or empty
     * alert when this crossed it ($wallet->wasChanged('alert_level')); the
     * notice itself is tellOwner(), once the SMS really went. Call inside the
     * same transaction as lockedAccount(). Returns the new balance.
     *
     * @internal BusinessSms only.
     */
    public static function take(Business $business, SmsWalletAccount $wallet, int $segments, SmsMessage $message, ?string $userId): int
    {
        if ($segments < 1 || $wallet->balance < $segments) {
            throw new InvalidArgumentException('Not enough SMS balance to take '.$segments.' segments.');
        }

        $after = (int) $wallet->balance - $segments;
        $wallet->balance = $after;

        $alert = self::alertFor($business, $wallet, $after);
        if ($alert !== null) {
            $wallet->alert_level = $alert;
            $wallet->alerted_at = now();
        }
        $wallet->save();

        self::entry($business, -$segments, SmsWalletEntry::SEND, $after, $message, $userId, null);

        return $after;
    }

    /** The SMS that crossed the limit did not go and came back: as if it had never been marked. @internal BusinessSms only. */
    public static function unmark(Business $business, ?string $level): void
    {
        SmsWalletAccount::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('balance', '>', 0)->update(['alert_level' => $level]);
    }

    /** low, empty or null: the alert this new balance calls for, given the last one sent (BR-M22.07-03). */
    private static function alertFor(Business $business, SmsWalletAccount $wallet, int $after): ?string
    {
        if ($after === 0) {
            return $wallet->alert_level === SmsWalletAccount::EMPTY ? null : SmsWalletAccount::EMPTY;
        }

        $limit = self::lowLimit($business);

        return $limit > 0 && $after <= $limit && $wallet->alert_level === null ? SmsWalletAccount::LOW : null;
    }

    /**
     * MSG-M22.07-01 or -02 in the app (and a push), to the owner and whoever
     * may buy SMS (the type's permission), with the page to buy. Never an SMS.
     *
     * @internal BusinessSms only.
     */
    public static function tellOwner(Business $business, string $alert, int $balance): void
    {
        $key = $alert === SmsWalletAccount::EMPTY ? 'empty' : 'low';

        Notify::send($business, null, 'sms.balance_'.$key, ['count' => $balance, 'title_key' => 'sms.alert.'.$key.'_title', 'body_key' => 'sms.alert.'.$key],
            route('panel.sms_purchases.index', absolute: false));
    }

    private static function entry(Business $business, int $change, string $reason, int $after, ?Model $ref, ?string $userId, ?string $note): SmsWalletEntry
    {
        $entry = new SmsWalletEntry;
        $entry->forceFill([
            'business_id' => $business->getKey(),
            'change' => $change,
            'reason' => $reason,
            'ref_type' => $ref?->getMorphClass(),
            'ref_id' => $ref ? (string) $ref->getKey() : null,
            'balance_after' => $after,
            'note' => $note !== null ? mb_substr($note, 0, 200) : null,
            'created_by' => $userId,
        ])->save();

        return $entry;
    }

    /** Makes the wallet row with 0 when the business has none (safe when two requests race). */
    private static function ensure(Business $business): void
    {
        DB::table('sms_wallets')->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'business_id' => $business->getKey(),
            'balance' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
