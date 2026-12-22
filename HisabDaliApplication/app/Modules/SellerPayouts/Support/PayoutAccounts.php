<?php

namespace App\Modules\SellerPayouts\Support;

use App\Models\Business;
use App\Modules\SellerPayouts\Models\SellerPayoutAccount as Account;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M18.11 The account a seller's money goes to: the only place that writes
 * seller_payout_accounts. An admin looks at each one (the name against the
 * seller's own papers, M15.01), and money goes there only wait_hours after
 * that. Until a new one is approved the old one stays. Added by hand (batch 16).
 */
final class PayoutAccounts
{
    public static function current(Business|string $business): ?Account
    {
        return self::of($business)->where('state', Account::APPROVED)->first();
    }

    public static function waiting(Business|string $business): ?Account
    {
        return self::of($business)->where('state', Account::WAITING)->first();
    }

    /** @param array{kind: string, holder_name: string, number: string, bank_name: ?string, branch_name: ?string, routing_no: ?string} $data */
    public static function submit(Business $business, array $data, ?string $userId): Account
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            self::of($business)->where('state', Account::WAITING)->update(['state' => Account::REPLACED, 'updated_at' => now()]);
            $bank = $data['kind'] === 'bank';
            $row = new Account;
            $row->forceFill([
                'business_id' => $business->getKey(), 'kind' => $data['kind'], 'holder_name' => $data['holder_name'], 'number' => $data['number'],
                'last4' => substr((string) preg_replace('/\D/', '', $data['number']), -4),
                'bank_name' => $bank ? $data['bank_name'] : null, 'branch_name' => $bank ? $data['branch_name'] : null, 'routing_no' => $bank ? $data['routing_no'] : null, 'created_by' => $userId,
            ])->save();
            Audit::record('commerce.seller.payout_account.sent', $row, summary: __('seller_payout.audit.account_sent', ['account' => $row->short()], 'bn'), meta: ['kind' => $row->kind, 'last4' => $row->last4], business: $business);
            // Everybody of the business hears it: a stranger in the account is noticed.
            PayoutNotices::tell($business, 'account_sent', (string) $row->getKey(), ['account' => $row->short()]);

            return $row;
        });
    }

    /** @throws PayoutException account_state */
    public static function decide(Account $account, bool $yes, ?string $note, ?string $adminId): Account
    {
        return DB::transaction(function () use ($account, $yes, $note, $adminId) {
            Business::query()->whereKey($account->business_id)->lockForUpdate()->first();
            $row = Account::query()->lockForUpdate()->findOrFail($account->getKey());

            if ($row->state !== Account::WAITING) {
                throw new PayoutException('account_state');
            }

            if ($yes) {
                self::of((string) $row->business_id)->where('state', Account::APPROVED)->update(['state' => Account::REPLACED, 'updated_at' => now()]);
            }

            $row->forceFill([
                'state' => $yes ? Account::APPROVED : Account::REFUSED, 'note' => $note, 'decided_by' => $adminId, 'decided_at' => now(),
                'usable_from' => $yes ? now()->addHours((int) PayoutSettings::get('wait_hours')) : null,
            ])->save();
            Audit::record('platform.payout.account_'.($yes ? 'approved' : 'refused'), $row,
                summary: __('seller_payout.audit.account_'.($yes ? 'approved' : 'refused'), ['account' => $row->short(), 'seller' => $row->business?->name], 'bn'), meta: array_filter(['reason' => $note]), business: (string) $row->business_id);
            PayoutNotices::tell($row->business, $yes ? 'account_approved' : 'account_refused', (string) $row->getKey(), ['account' => $row->short(), 'reason' => (string) $note]);

            return $row;
        });
    }

    private static function of(Business|string $business): \Illuminate\Database\Eloquent\Builder
    {
        return Account::query()->where('business_id', $business instanceof Business ? $business->getKey() : $business);
    }
}
