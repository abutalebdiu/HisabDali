<?php

namespace App\Modules\SafeDeals\Support;

use App\Models\User;
use App\Modules\Classifieds\Support\AdNotices;
use App\Modules\SafeDeals\Models\SafeDealAccount;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M80.18 Where a private seller gets the money of safe deals. Only the person
 * types it, with the password (SafeDealAccountRequest); a new one is used only
 * after account_hours, so that a stranger in the account is noticed in time.
 * Added by hand (batch 48).
 */
final class SafeDealAccounts
{
    public static function current(?string $userId): ?SafeDealAccount
    {
        return $userId === null ? null : SafeDealAccount::query()->where('user_id', $userId)->whereNull('replaced_at')->first();
    }

    /** @param array{kind: string, holder_name: string, number: string, bank_name: ?string, branch_name: ?string, routing_no: ?string} $data */
    public static function save(User $user, array $data): SafeDealAccount
    {
        return DB::transaction(function () use ($user, $data) {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['safe_deal_accounts.'.$user->getKey()]);
            $old = self::current((string) $user->getKey());
            $bank = $data['kind'] === 'bank';

            // The same one typed again does not wait anew.
            if ($old !== null && $old->kind === $data['kind'] && $old->number === $data['number'] && $old->holder_name === $data['holder_name'] && (! $bank || [$old->bank_name, $old->branch_name, $old->routing_no] === [$data['bank_name'], $data['branch_name'], $data['routing_no']])) {
                return $old;
            }

            $old?->forceFill(['replaced_at' => now()])->save();
            $row = new SafeDealAccount;
            $row->forceFill([
                'user_id' => $user->getKey(), 'kind' => $data['kind'], 'holder_name' => $data['holder_name'], 'number' => $data['number'], 'last4' => substr((string) preg_replace('/\D/', '', $data['number']), -4),
                'bank_name' => $bank ? $data['bank_name'] : null, 'branch_name' => $bank ? $data['branch_name'] : null, 'routing_no' => $bank ? $data['routing_no'] : null, 'usable_from' => now()->addHours((int) SafeDealSettings::get('account_hours')),
            ])->save();
            Audit::record('market.safe_deal.account', $row, summary: __('safe_deals_admin.audit.account', ['account' => $row->short('bn')], 'bn'), meta: ['kind' => $row->kind, 'last4' => $row->last4], business: false);
            DB::afterCommit(fn () => AdNotices::tell((string) $user->getKey(), 'safe_deals.notice.new_account', [], 'safedeal:account:'.$row->getKey(), route('account.safe_deals.account', absolute: false)));

            return $row;
        });
    }

    /** M01.05 One that money was sent to stays as a paper of that payment without name and number. */
    public static function forget(string $userId): void
    {
        SafeDealAccount::query()->where('user_id', $userId)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('safe_deal_payouts')->whereColumn('safe_deal_payouts.safe_deal_account_id', 'safe_deal_accounts.id'))->delete();

        foreach (SafeDealAccount::query()->where('user_id', $userId)->get() as $row) {
            $row->forceFill(['holder_name' => '-', 'number' => '-', 'last4' => '', 'replaced_at' => $row->replaced_at ?? now(), 'user_id' => null])->save();
        }
    }
}
