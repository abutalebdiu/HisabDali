<?php

namespace App\Modules\Vouchers\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Membership;
use App\Models\Voucher;
use App\Modules\Ledger\Support\PostingException;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M13.09 Money sent from one business to another of the same owner (SRS
 * R1 Part 4b FR-M13.09-05 to -09, BR-M13.09-04): one inter_business
 * voucher in each business, the same pair_id, written in one transaction.
 *
 *     [$sent, $received] = InterBusiness::send($farm, $nurseryId, $userId, '2026-12-20',
 *         1000000, $farmCashId, $nurseryCashId, 'চারা তৈরির খরচের জন্য');
 *
 * Allowed only when the person is the owner (businesses.owner_id and an
 * active owner membership) of both, both are active and they differ. A
 * date on or before either business's lock date is refused for both, with
 * the business named (MSG-M13.09-11). Each voucher gets its own number in
 * its own business. Reversing either reverses both (Vouchers::reverse).
 */
final class InterBusiness
{
    /** Businesses, other than this one, the person owns and may send to. @return list<Business> */
    public static function otherBusinesses(string $userId, string $exceptBusinessId): array
    {
        return Business::query()->where('owner_id', $userId)->where('status', 'active')->whereKeyNot($exceptBusinessId)
            ->orderBy('name')->get()
            ->filter(fn (Business $b) => self::ownsBoth($userId, $exceptBusinessId, $b->getKey()))
            ->values()->all();
    }

    /** Is the person the owner of both businesses (FR-M13.09-05)? */
    public static function ownsBoth(?string $userId, string $a, string $b): bool
    {
        if ($userId === null) {
            return false;
        }

        foreach ([$a, $b] as $id) {
            $business = Business::query()->find($id);

            if (! $business || $business->owner_id !== $userId) {
                return false;
            }

            $membership = Membership::withoutGlobalScopes()->with('role')
                ->where('business_id', $id)->where('user_id', $userId)->where('status', Membership::ACTIVE)->first();

            if (! $membership?->isOwner()) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{0: Voucher, 1: Voucher} the sent voucher (this business) and the received one (the other)
     */
    public static function send(Business $from, string $toBusinessId, string $userId, string $date, int $amountPaisa,
        string $fromAccountId, string $toAccountId, ?string $notes = null, string $origin = 'web'): array
    {
        if ($toBusinessId === $from->getKey()) {
            throw new VoucherException('same_business', __('owner_money.errors.same_business'), ['field' => 'counterpart_business_id']);
        }

        // Another person's business or one that does not exist gets the same answer (no hint it exists, OI-126).
        $to = Business::query()->find($toBusinessId);
        if (! $to || ! self::ownsBoth($userId, $from->getKey(), $to->getKey())) {
            throw new VoucherException('not_owner_of_both', __('owner_money.errors.not_owner_of_both'), ['field' => 'counterpart_business_id']);
        }

        if ($to->status !== 'active') {
            throw new VoucherException('counterpart_suspended', __('owner_money.errors.counterpart_suspended', ['business' => $to->name]), ['field' => 'counterpart_business_id']);
        }

        $toAccount = Account::withoutGlobalScope('business')->where('business_id', $to->getKey())->find($toAccountId);
        if (! $toAccount || ! $toAccount->is_payment_account || ! $toAccount->isActive()) {
            throw new VoucherException('not_payment_account', __('vouchers.errors.not_payment_account'), ['field' => 'counterpart_account_id']);
        }

        foreach ([$from, $to] as $business) {
            $lock = $business->getAttribute('lock_date');
            if ($lock && $date <= substr((string) $lock, 0, 10)) {
                throw new VoucherException('period_locked', __('owner_money.errors.period_locked', ['business' => $business->name, 'date' => Display::date(\Carbon\Carbon::parse($lock))]), ['field' => 'voucher_date']);
            }
        }

        return DB::transaction(function () use ($from, $to, $userId, $date, $amountPaisa, $fromAccountId, $toAccountId, $notes, $origin) {
            // Both business rows, in a fixed order, so two pairs at once never wait on each other.
            $ids = [$from->getKey(), $to->getKey()];
            sort($ids);
            Business::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();

            $pair = (string) Str::uuid7();

            try {
                $sent = Vouchers::create($from, 'inter_business', [
                    'voucher_date' => $date, 'notes' => $notes, 'pair_id' => $pair, 'counterpart_business_id' => $to->getKey(),
                    'meta' => ['direction' => 'sent'],
                ], [['line_kind' => 'payment', 'account_id' => $fromAccountId, 'amount_paisa' => $amountPaisa]], $userId, $origin);

                $received = Vouchers::create($to, 'inter_business', [
                    'voucher_date' => $date, 'notes' => $notes, 'pair_id' => $pair, 'counterpart_business_id' => $from->getKey(),
                    'meta' => ['direction' => 'received'],
                ], [['line_kind' => 'payment', 'account_id' => $toAccountId, 'amount_paisa' => $amountPaisa]], $userId, $origin);
            } catch (PostingException $e) {
                if ($e->reason === PostingException::PERIOD_LOCKED) {
                    throw new VoucherException('period_locked', __('owner_money.errors.period_locked_plain'), ['field' => 'voucher_date']);
                }

                throw $e;
            }

            Audit::record('core.ledger.inter_business.sent', $received,
                summary: __('owner_money.audit.pair', ['from' => $from->name, 'to' => $to->name, 'number' => $sent->number], 'bn'),
                meta: ['pair_id' => $pair, 'from_business_id' => $from->getKey(), 'to_business_id' => $to->getKey(), 'amount_paisa' => $amountPaisa],
                business: $to);

            return [$sent, $received];
        });
    }

    /**
     * Net money this business has sent to each other business (balance of
     * 3040 by counterpart, from posted vouchers): counterpart id => paisa,
     * positive = sent more than received.
     *
     * @return array<string, int>
     */
    public static function netByCounterpart(string $businessId): array
    {
        $rows = Voucher::withoutGlobalScope('business')->where('business_id', $businessId)->ofType('inter_business')->posted()
            ->get(['counterpart_business_id', 'total_paisa', 'meta']);

        $net = [];
        foreach ($rows as $v) {
            $sign = $v->metaValue('direction') === 'sent' ? 1 : -1;
            $net[$v->counterpart_business_id] = ($net[$v->counterpart_business_id] ?? 0) + $sign * (int) $v->total_paisa;
        }

        return $net;
    }
}
