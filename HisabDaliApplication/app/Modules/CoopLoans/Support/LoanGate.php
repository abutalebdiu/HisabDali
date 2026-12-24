<?php

namespace App\Modules\CoopLoans\Support;

use App\Models\Business;
use App\Modules\CoopLoans\Models\CoopLoanPermit;
use App\Modules\CoopMembers\Support\CoopException;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\Loans\Models\Loan;
use App\Modules\Loans\Support\LoanException;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Facades\DB;

/**
 * M49.03 May this association lend to its members? The plan forbids it before
 * a legal check, so the answer is no for everybody until a platform admin has
 * written down two papers on /admin/coop_loans (LoanPermits): the legal
 * opinion for the platform, and the paper of this very association. A paper
 * whose last day is over shuts new loans by itself.
 *
 * Asked by every service that lends, not only by the pages: LoanRequests,
 * MemberLoans, and Loans of M13.05 (guard() and guardVoucher()), which any
 * business could otherwise use for the same thing. Money coming back on loans
 * that exist never asks. Nothing is remembered between two questions: what an
 * admin shut a second ago is shut.
 *
 * Also while it is open nothing is lent past the request and the yes of the
 * committee: M13.05 gives a member no money, only MemberLoans does. Added by
 * hand (batch 30).
 */
final class LoanGate
{
    public static function open(Business $business): bool
    {
        return self::closed($business) === null;
    }

    /** In plain words why it is shut; '' when it is open. */
    public static function why(Business $business): string
    {
        $reason = self::closed($business);

        return $reason === null ? '' : (string) __('coop_loans.shut.why.'.$reason);
    }

    /** platform, none, ended or shut; null = open. */
    public static function closed(Business $business): ?string
    {
        // Papers count only while the module is on: those from the time when it was an association open nothing for a shop.
        if (! in_array('M49', $business->enabledModules(), true)) {
            return 'none';
        }

        $today = CoopSettings::today();
        // Inside a transaction the papers are held until it ends, so shutting waits for a payment that has begun, and one that begins later sees it shut.
        $not = fn () => CoopLoanPermit::query()->notShut()->when(DB::transactionLevel() > 0, fn ($q) => $q->sharedLock());
        $platform = $not()->whereNull('business_id')->first();

        if ($platform === null || ! $platform->counts($today)) {
            return 'platform';
        }

        $own = $not()->where('business_id', $business->getKey())->first();

        return match (true) {
            $own !== null && $own->counts($today) => null,
            $own !== null => 'ended',
            CoopLoanPermit::query()->where('business_id', $business->getKey())->exists() => 'shut',
            default => 'none',
        };
    }

    /** @throws CoopException shut */
    public static function assertOpen(Business $business): void
    {
        if (($why = self::why($business)) !== '') {
            throw new CoopException('shut', ['why' => $why], 'coop', 'coop_loans');
        }
    }

    /** Would money given to this person be a loan of an association to its member? Somebody who was one until yesterday counts too. */
    public static function concerns(Business $business, Party $party): bool
    {
        return self::isAssociation($business) && $party->allRoles()->where('role_key', 'member')->exists();
    }

    /** Also while the module is off for a time. */
    public static function isAssociation(Business $business): bool
    {
        return $business->type === 'cooperative' || in_array('M49', $business->enabledModules(), true);
    }

    /**
     * M13.05: a new loan given, or one from before. $fine: it is paid out by
     * MemberLoans, or it is from an old book, so that no money goes out now.
     *
     * @throws LoanException
     */
    public static function guard(Business $business, Party $party, bool $fine = false): void
    {
        if (! self::concerns($business, $party)) {
            return;
        }

        if (($why = self::why($business)) !== '') {
            throw new LoanException('coop_loans.shut.loans', ['why' => $why], 'party_id');
        }

        if (! $fine) {
            throw new LoanException('coop_loans.by_request', [], 'party_id');
        }
    }

    /** The same for the voucher itself, whoever makes it (the app's sync, more money on an old loan): only the first voucher of a loan of MemberLoans. @throws VoucherException */
    public static function guardVoucher(string $businessId, ?string $partyId, ?string $operationId = null): void
    {
        $business = Business::query()->find($businessId);
        $party = $partyId === null ? null : Party::query()->withoutGlobalScope('business')->where('business_id', $businessId)->find($partyId);

        if ($business === null || $party === null || ! self::concerns($business, $party)) {
            return;
        }

        if (($why = self::why($business)) !== '') {
            throw new VoucherException('coop_loans_shut', (string) __('coop_loans.shut.loans', ['why' => $why]), ['field' => 'party_id']);
        }

        if ($operationId === null || ! Loan::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('operation_id', $operationId)->whereNotNull('charge_account')->whereNull('first_voucher_id')->exists()) {
            throw new VoucherException('coop_loans_by_request', (string) __('coop_loans.by_request'), ['field' => 'party_id']);
        }
    }
}
