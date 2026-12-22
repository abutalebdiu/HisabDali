<?php

namespace App\Modules\BigListings\Support;

use App\Models\Business;
use App\Modules\BigListings\Models\BigListing;
use App\Modules\BigListings\Models\BigListingFee;
use App\Modules\Ledger\Support\Money;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\ListingRefresh;
use App\Modules\SmsPurchases\Support\SmsOrders;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M15.14 The listing fee: the seller sends it by hand to HisabDali's own
 * number, writes the transaction ID here, and an admin looks at the
 * provider's statement and approves or refuses. The only place that makes or
 * decides big_listing_fees; like SellerPayments (M18.09). A transaction ID
 * counts once on the whole platform. Approved days wait on the listing until
 * it may be shown (BigTerms). Added by hand (batch 17).
 */
final class BigFees
{
    /** @param array{method: string, sender_account: string, txn_id: string, paid_on: string} $data @throws BigListingException */
    public static function submit(Business $business, OnlineListing $listing, array $data, ?string $userId): BigListingFee
    {
        $fee = DB::transaction(function () use ($business, $listing, $data, $userId) {
            $big = BigListing::query()->where('online_listing_id', $listing->getKey())->lockForUpdate()->firstOrFail();
            $price = BigTerms::fee();

            if ($price === null || ! BigTerms::mayPay($big)) {
                throw new BigListingException('no_pay', field: 'txn_id');
            }

            $fee = new BigListingFee;
            $fee->forceFill([
                'business_id' => $business->getKey(), 'big_listing_id' => $big->getKey(), 'fee_paisa' => $price['paisa'], 'days' => $price['days'],
                'method' => $data['method'], 'sender_account' => $data['sender_account'], 'sender_last4' => substr((string) preg_replace('/\D/', '', $data['sender_account']), -4) ?: null,
                'txn_id' => $data['txn_id'], 'paid_on' => $data['paid_on'], 'state' => BigListingFee::PENDING, 'created_by' => $userId,
            ])->save();
            Audit::record('commerce.seller.listing.fee_sent', $fee, summary: __('big_listings.audit.fee_sent', ['name' => $listing->name, 'amount' => Money::toTaka($price['paisa'])], 'bn'),
                meta: ['txn_id' => $fee->txn_id, 'fee_paisa' => $price['paisa'], 'days' => $price['days']], business: $business);

            return $fee;
        });
        BigNotices::feeSent($fee);

        return $fee;
    }

    /** @throws BigListingException decided, own_business, txn_used */
    public static function approve(BigListingFee $fee, int $receivedPaisa, ?string $note, ?string $txnCorrected, string $adminId): void
    {
        $row = DB::transaction(function () use ($fee, $receivedPaisa, $note, $txnCorrected, $adminId) {
            $row = self::pending($fee, $adminId);
            $corrected = filled($txnCorrected) && $txnCorrected !== $row->txn_id ? $txnCorrected : null;

            if ($corrected !== null && SmsOrders::txnUsed($row->method, $corrected)) {
                throw new BigListingException('txn_used', field: 'txn_id_corrected');
            }

            $row->forceFill(['state' => BigListingFee::APPROVED, 'received_paisa' => $receivedPaisa, 'note' => $note, 'decided_by' => $adminId, 'decided_at' => now()]
                + ($corrected === null ? [] : ['txn_id_claimed' => $row->txn_id, 'txn_id' => $corrected]))->save();
            BigListing::query()->whereKey($row->big_listing_id)->lockForUpdate()->firstOrFail()->increment('paid_days', (int) $row->days);
            self::note($row, 'fee_approved', ['received_paisa' => $receivedPaisa, 'note' => $note]);

            return $row;
        });

        ListingRefresh::listing($row->business, $row->big->listing);
        BigNotices::fee($row);
    }

    /** @throws BigListingException decided, own_business */
    public static function reject(BigListingFee $fee, string $reason, string $adminId): void
    {
        $row = DB::transaction(function () use ($fee, $reason, $adminId) {
            $row = self::pending($fee, $adminId);
            $row->forceFill(['state' => BigListingFee::REJECTED, 'note' => $reason, 'decided_by' => $adminId, 'decided_at' => now()])->save();
            self::note($row, 'fee_rejected', ['reason' => $reason]);

            return $row;
        });

        BigNotices::fee($row);
    }

    /** This module's side; SmsOrders::txnUsed asks it with the others. */
    public static function usedHere(string $method, string $txnId): bool
    {
        return BigListingFee::query()->where('method', $method)->where(fn ($q) => $q->where('txn_id', $txnId)->orWhere('txn_id_claimed', $txnId))->exists();
    }

    private static function pending(BigListingFee $fee, string $adminId): BigListingFee
    {
        $row = BigListingFee::query()->with(['business', 'big.listing'])->lockForUpdate()->findOrFail($fee->getKey());

        if (! $row->isPending()) {
            throw new BigListingException('decided', field: 'state');
        }

        // Nobody decides on their own business.
        if ((string) $row->business->owner_id === $adminId) {
            throw new BigListingException('own_business', field: 'state');
        }

        return $row;
    }

    private static function note(BigListingFee $row, string $what, array $meta): void
    {
        Audit::record('platform.big_listing.'.$what, $row, summary: __('big_listings.audit.'.$what, ['seller' => $row->business->name, 'amount' => Money::toTaka((int) $row->fee_paisa)], 'bn'),
            meta: array_filter($meta + ['txn_id' => $row->txn_id, 'txn_id_claimed' => $row->txn_id_claimed]), business: (string) $row->business_id);
    }
}
