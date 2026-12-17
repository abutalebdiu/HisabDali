<?php

namespace App\Modules\Parties\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesException;

/**
 * M10.06 Credit limit (SRS R1 Part 7 §7.2, BR-M10.06-01, -02).
 *
 * The party's due after a sale = its balance on 1100 before the sale +
 * this sale's due. When that is above parties.credit_limit_paisa:
 *  - on the web form (strict) a user without core.party.credit_limit.approve
 *    cannot save the sale with a due (MSG-M10.06-01; take full payment
 *    instead); a user with it must give a reason (3–200 characters) and
 *    the voucher gets the flag over_credit_limit;
 *  - from the phone app, sync, AI or a seeder (not strict) the sale is
 *    never refused for the limit, it only gets the flag (BR-M10.06-02).
 * vouchers.flags is a list of words, so the reason and figures go to
 * vouchers.meta.over_credit_limit.
 *
 * Called by App\Modules\Sales\Support\SalesService::createSale.
 */
final class CreditLimit
{
    public const FLAG = 'over_credit_limit';

    public const APPROVE_KEY = 'core.party.credit_limit.approve';

    /** The due a sale's lines leave: Σ (item amount − its discount) − Σ money received, in paisa. */
    public static function dueOfLines(array $lines): int
    {
        $total = 0;
        $paid = 0;

        foreach ($lines as $line) {
            $kind = data_get($line, 'line_kind');
            if ($kind === 'item') {
                $total += (int) data_get($line, 'amount_paisa') - (int) data_get($line, 'discount_paisa', 0);
            } elseif ($kind === 'payment') {
                $paid += (int) data_get($line, 'amount_paisa');
            } elseif ($kind === 'account' && data_get($line, 'meta.vat_line') === 'output') {
                // M13.18 (batch 9, added by hand): VAT added on top of the price is due too.
                $total += (int) data_get($line, 'amount_paisa');
            }
        }

        return max(0, $total - $paid);
    }

    /**
     * Check a sale's due against the party's limit.
     *
     * Returns the voucher meta when the sale goes over the limit, null when it does not.
     *
     * @return array{reason: ?string, before_paisa: int, due_paisa: int, after_paisa: int, limit_paisa: int, approved_by: ?string, strict: bool}|null
     *
     * @throws SalesException
     */
    public static function check(Business $business, ?string $partyId, int $due, ?string $userId, ?string $reason, bool $strict = true): ?array
    {
        if ($due <= 0 || $partyId === null || $partyId === '') {
            return null;
        }

        $party = Party::withoutGlobalScope('business')->where('business_id', $business->getKey())->find($partyId);
        $limit = $party?->creditLimit();

        if ($party === null || $limit === null) {
            return null;
        }

        $before = PartyBalances::receivable((string) $business->getKey(), (string) $party->id);
        $after = $before + $due;

        if ($after <= $limit) {
            return null;
        }

        $values = ['name' => $party->name, 'due' => Money::show($after), 'limit' => Money::show($limit)];
        $reason = trim((string) $reason);
        [$min, $max] = PartiesSettings::range('credit.reason');

        if ($strict) {
            if (! self::mayApprove($business, $userId)) {
                throw new SalesException('credit_limit_blocked', $values, 'override_reason', 'parties');
            }
            if ($reason === '') {
                throw new SalesException('credit_limit_reason', $values, 'override_reason', 'parties');
            }
            if (mb_strlen($reason) < $min || mb_strlen($reason) > $max) {
                throw new SalesException('credit_limit_reason_length', ['min' => $min, 'max' => $max], 'override_reason', 'parties');
            }
        }

        return [
            'reason' => $reason === '' ? null : mb_substr($reason, 0, $max),
            'before_paisa' => $before,
            'due_paisa' => $due,
            'after_paisa' => $after,
            'limit_paisa' => $limit,
            'approved_by' => $strict ? $userId : null,
            'strict' => $strict,
        ];
    }

    /** May this person go over a party's limit (core.party.credit_limit.approve; the owner always)? */
    public static function mayApprove(Business $business, ?string $userId): bool
    {
        if ($userId === null || $userId === '') {
            return false;
        }

        if ((string) $business->owner_id === (string) $userId) {
            return true;
        }

        $membership = Membership::withoutGlobalScope('business')
            ->where('business_id', $business->getKey())->where('user_id', $userId)
            ->where('status', Membership::ACTIVE)->with(['role' => fn ($q) => $q->withoutGlobalScope('business')])->first();

        return $membership?->role !== null && in_array(self::APPROVE_KEY, $membership->role->permissionKeys(), true);
    }

    /**
     * What the party page and the sale form show: limit, due now, room
     * left, and the age of the oldest unpaid part with the late mark.
     *
     * @return array{limit: ?int, days: ?int, due: int, room: ?int, over: bool, oldest_age: ?int, late: bool}
     */
    public static function summary(Party $party): array
    {
        $due = PartyBalances::receivable((string) $party->business_id, (string) $party->id);
        $limit = $party->creditLimit();
        $age = DuesAge::oldestAge((string) $party->business_id, (string) $party->id);

        return [
            'limit' => $limit,
            'days' => $party->credit_days,
            'due' => $due,
            'room' => $limit === null ? null : $limit - max(0, $due),
            'over' => $limit !== null && $due > $limit,
            'oldest_age' => $age,
            'late' => $age !== null && $party->credit_days !== null && $age > (int) $party->credit_days,
        ];
    }
}
