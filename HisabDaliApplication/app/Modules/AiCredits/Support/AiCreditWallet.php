<?php

namespace App\Modules\AiCredits\Support;

use App\Models\Business;
use App\Modules\AiCredits\Models\AiCreditEntry;
use App\Modules\AiCredits\Models\AiCreditWalletAccount;
use App\Modules\Notifications\Support\Notify;
use App\Support\Audit\Audit;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * M32.07 AI credit of a business: the only place that changes a balance.
 * Added by hand, on the pattern of the SMS balance (SmsWallet, M22.07).
 *
 *     AiCreditWallet::balance($business);                       // 120
 *     AiCreditWallet::spend($business, 'entry_draft', $userId);   // the entry, or null when there is not enough
 *     AiCreditWallet::giveBack($entryId);                       // the AI call failed
 *     AiCreditWallet::add($business, 100, AiCreditEntry::BUY, $order, $adminId, $order->number);
 *     AiCreditWallet::take($business, 20, AiCreditEntry::CORRECTION, $grant, $adminId, $reason);
 *
 * Only App\Modules\Ai\Support\AiUsage calls spend() and giveBack(): the free
 * drafts of the month go first, credit after them.
 *
 * Every change is one entry with the balance after it, made under a row lock
 * on the business's wallet, so two AI calls at the same moment cannot spend
 * the same credit and the balance never goes below 0 (also a database CHECK).
 *
 * Credit is only for HisabDali's own AI. There is no way here to pay it out
 * or to move it to another business (Plan/01 M32, G6), and it does not run
 * out by date.
 *
 * Works outside the panel too: every query names the business and skips the
 * panel's business scope.
 */
final class AiCreditWallet
{
    /** Credits left (0 when the business never had any, or before the tables exist). */
    public static function balance(Business $business): int
    {
        try {
            return (int) (AiCreditWalletAccount::withoutGlobalScope('business')->where('business_id', $business->getKey())->value('balance') ?? 0);
        } catch (Throwable) {
            return 0;
        }
    }

    public static function canPay(Business $business, ?string $feature): bool
    {
        return self::balance($business) >= AiCreditSettings::cost($feature);
    }

    /** At or below the notice limit, or used up. */
    public static function isLow(int $balance): bool
    {
        return $balance <= max(0, (int) AiCreditSettings::get('low_balance_alert'));
    }

    /** Take the credit of one AI draft. Null when there is not enough. */
    public static function spend(Business $business, ?string $feature, ?string $userId = null): ?AiCreditEntry
    {
        $cost = AiCreditSettings::cost($feature);

        // Most businesses have no credit: no lock and no new wallet row for them.
        if (self::balance($business) < $cost) {
            return null;
        }

        return DB::transaction(function () use ($business, $feature, $userId, $cost) {
            $wallet = self::locked($business);

            if ((int) $wallet->balance < $cost) {
                return null;
            }

            return self::change($business, $wallet, -$cost, AiCreditEntry::USE, ['feature' => $feature, 'created_by' => $userId]);
        });
    }

    /** The AI call failed: the credit of that "use" entry comes back, once. */
    public static function giveBack(string $entryId): bool
    {
        $entry = AiCreditEntry::withoutGlobalScope('business')->where('reason', AiCreditEntry::USE)->find($entryId);
        $business = $entry ? Business::query()->find($entry->business_id) : null;

        if ($business === null) {
            return false;
        }

        return DB::transaction(function () use ($entry, $business) {
            $wallet = self::locked($business);

            if (AiCreditEntry::withoutGlobalScope('business')->where('gives_back_id', $entry->getKey())->exists()) {
                return false;
            }

            self::change($business, $wallet, -(int) $entry->change, AiCreditEntry::GIVE_BACK, [
                'feature' => $entry->feature, 'gives_back_id' => $entry->getKey(), 'created_by' => $entry->created_by,
            ]);

            return true;
        });
    }

    /** Add credit: buy, grant or correction. Returns the new balance. */
    public static function add(Business $business, int $credits, string $reason, Model $ref, ?string $userId, ?string $note = null): int
    {
        if ($credits < 1 || ! in_array($reason, [AiCreditEntry::BUY, AiCreditEntry::GRANT, AiCreditEntry::CORRECTION], true)) {
            throw new InvalidArgumentException('AI credit to add must be 1 or more, for buy, grant or correction.');
        }

        return DB::transaction(function () use ($business, $credits, $reason, $ref, $userId, $note) {
            $entry = self::change($business, self::locked($business), $credits, $reason, self::ref($ref, $userId, $note));
            self::audit($business, $entry, $note);

            return (int) $entry->balance_after;
        });
    }

    /**
     * Take credit away: a correction (all of it, or DomainException
     * "not_enough") or a pack whose payment was not found (what is left of
     * it). Returns how many were taken.
     */
    public static function take(Business $business, int $credits, string $reason, Model $ref, ?string $userId, ?string $note = null): int
    {
        if ($credits < 1 || ! in_array($reason, [AiCreditEntry::CORRECTION, AiCreditEntry::PACK_CANCEL], true)) {
            throw new InvalidArgumentException('AI credit to take must be 1 or more, for correction or pack_cancel.');
        }

        return DB::transaction(function () use ($business, $credits, $reason, $ref, $userId, $note) {
            $wallet = self::locked($business);
            $taken = min($credits, (int) $wallet->balance);

            if ($taken < $credits && $reason === AiCreditEntry::CORRECTION) {
                throw new DomainException('not_enough');
            }

            if ($taken > 0) {
                self::audit($business, self::change($business, $wallet, -$taken, $reason, self::ref($ref, $userId, $note)), $note);
            }

            return $taken;
        });
    }

    /** The wallet row under a row lock, made with 0 when missing. Call inside a transaction. */
    private static function locked(Business $business): AiCreditWalletAccount
    {
        DB::table('ai_credit_wallets')->insertOrIgnore([
            'id' => (string) Str::uuid7(), 'business_id' => $business->getKey(), 'balance' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return AiCreditWalletAccount::withoutGlobalScope('business')->where('business_id', $business->getKey())->lockForUpdate()->firstOrFail();
    }

    /** One change of a locked wallet with its entry, and the low or empty notice when this crossed it. */
    private static function change(Business $business, AiCreditWalletAccount $wallet, int $change, string $reason, array $fill): AiCreditEntry
    {
        $after = (int) $wallet->balance + $change;
        $wallet->balance = $after;

        if ($change > 0 && $reason !== AiCreditEntry::GIVE_BACK) {
            // Credit was added: the next low balance is news again.
            $wallet->alert_level = match (true) {
                ! self::isLow($after) => null,
                $wallet->alert_level === AiCreditWalletAccount::EMPTY => AiCreditWalletAccount::LOW,
                default => $wallet->alert_level,
            };
        }

        $alert = $reason === AiCreditEntry::USE ? self::alertFor($wallet->alert_level, $after) : null;

        if ($alert !== null) {
            $wallet->alert_level = $alert;
            $wallet->alerted_at = now();
        }

        $wallet->save();

        $entry = new AiCreditEntry;
        $entry->forceFill($fill + ['business_id' => $business->getKey(), 'change' => $change, 'reason' => $reason, 'balance_after' => $after])->save();

        if ($alert !== null) {
            DB::afterCommit(fn () => self::tellLow($business, $alert, $after, (string) $entry->getKey()));
        }

        return $entry;
    }

    /** low, empty or null: the notice this balance calls for, given the last one sent. */
    public static function alertFor(?string $last, int $after): ?string
    {
        if ($after === 0) {
            return $last === AiCreditWalletAccount::EMPTY ? null : AiCreditWalletAccount::EMPTY;
        }

        return self::isLow($after) && $last === null ? AiCreditWalletAccount::LOW : null;
    }

    private static function tellLow(Business $business, string $level, int $balance, string $entryId): void
    {
        try {
            Notify::send($business, null, 'ai.credit_low', [
                'title_key' => 'ai_credits.notify.'.$level.'_title',
                'body_key' => 'ai_credits.notify.'.$level.'_body',
                'business' => (string) $business->name,
                'count' => $balance,
                '_dedupe' => $entryId,
            ], route('panel.ai_credits.index', ['business' => $business->getKey()], false));
        } catch (Throwable $e) {
            // A notice that cannot be written never stops an AI draft.
            report($e);
        }
    }

    /** @return array<string, mixed> */
    private static function ref(Model $ref, ?string $userId, ?string $note): array
    {
        return [
            'ref_type' => $ref->getMorphClass(),
            'ref_id' => (string) $ref->getKey(),
            'created_by' => $userId,
            'note' => $note !== null ? mb_substr($note, 0, 200) : null,
        ];
    }

    private static function audit(Business $business, AiCreditEntry $entry, ?string $note): void
    {
        Audit::record('core.billing.ai_credit.changed', $entry,
            summary: __('ai_credits.audit.changed', ['change' => ($entry->change > 0 ? '+' : '').$entry->change, 'reason' => __('ai_credits.reasons.'.$entry->reason, [], 'bn')], 'bn'),
            changes: ['balance' => [(int) $entry->balance_after - (int) $entry->change, (int) $entry->balance_after]],
            meta: array_filter(['reason' => $entry->reason, 'note' => $note]),
            business: $business);
    }
}
