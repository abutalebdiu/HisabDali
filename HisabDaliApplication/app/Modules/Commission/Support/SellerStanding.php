<?php

namespace App\Modules\Commission\Support;

use App\Models\Business;
use App\Modules\Commission\Models\CommissionInvoice;
use App\Modules\Commission\Models\SellerAccount;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\Listings\Support\PublicListings;
use App\Support\Audit\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M18.09 Whether a seller owes too much. At warn_percent of the limit they
 * are told; over it for limit_days, or with an invoice unpaid after its last
 * day, their products are not shown in the shop until enough is paid
 * (Sellers::whyNotPublish says "dues"), and a provider of services gets no
 * new bookings (Provider::bookable, batch 23). Orders already placed go on. The
 * admin may give one seller another limit or more time. Looked at after
 * every entry of the ledger and once a day. Added by hand (batch 14).
 */
final class SellerStanding
{
    public static function stopped(Business $business): bool
    {
        return SellerAccount::query()->where('business_id', $business->getKey())->whereNotNull('stopped_at')->exists();
    }

    /** Work it out again; the account's row is locked by the caller. */
    public static function look(SellerAccount $account): void
    {
        $today = Carbon::now('Asia/Dhaka')->toDateString();
        $limit = $account->limit();
        $balance = (int) $account->balance_paisa;
        // Commission that will be kept out of money still at the payment provider is nobody's debt (M18.04, batch 15).
        $owes = $balance - Holds::covers((string) $account->business_id);
        $over = $limit > 0 && $owes > $limit;
        $near = $limit > 0 && $owes > 0 && $owes * 100 >= $limit * (int) CommissionSettings::get('warn_percent');
        $since = $over ? ($account->over_since ?? now()) : null;
        $overdue = CommissionInvoice::query()->where('business_id', $account->business_id)->where('unpaid_paisa', '>', 0)->where('due_on', '<', $today)->exists();
        $excused = $account->extra_until !== null && $account->extra_until->toDateString() >= $today;
        $why = match (true) {
            $excused => null,
            $overdue => 'invoice',
            $over && $since->copy()->addDays((int) CommissionSettings::get('limit_days'))->lte(now()) => 'limit',
            default => null,
        };
        $was = $account->stop_reason;
        $told = $account->warned_at;
        $account->forceFill([
            'over_since' => $since,
            'warned_at' => $near ? ($told ?? now()) : null,
            'stopped_at' => $why === null ? null : ($account->stopped_at ?? now()),
            'stop_reason' => $why,
        ]);

        if (! $account->isDirty()) {
            return;
        }

        $account->save();

        if (($was === null) !== ($why === null)) {
            PublicListings::forget();
            DB::afterCommit(PublicListings::forget(...));
            Audit::record('platform.commission.seller_'.($why === null ? 'back' : 'stopped'), $account,
                summary: __('seller_dues.audit.'.($why === null ? 'back' : 'stopped'), ['seller' => $account->business?->name], 'bn'),
                meta: array_filter(['reason' => $why, 'balance_paisa' => $balance]), business: $account->business);
            CommissionNotices::tell($account, $why === null ? 'back' : 'stopped_'.$why, $why === null ? '' : now()->toIso8601String());
        } elseif ($why === null && $near && $told === null) {
            CommissionNotices::tell($account, $over ? 'over' : 'near', $account->warned_at->toIso8601String());
        }
    }

    /** Every account, once a day and after changed settings. Returns how many sellers are stopped now. */
    public static function run(): int
    {
        foreach (SellerAccount::query()->pluck('business_id') as $id) {
            try {
                DB::transaction(fn () => self::look(SellerLedger::locked((string) $id)));
            } catch (Throwable $e) {
                Log::warning('commission.standing failed', ['business_id' => (string) $id, 'error' => $e->getMessage()]);
            }
        }

        return SellerAccount::query()->whereNotNull('stopped_at')->count();
    }

    /**
     * The admin's own limit and time for one seller.
     *
     * @param  int|null  $limitPaisa  null = the general limit, 0 = none
     * @param  string|null  $until  "Y-m-d", not stopped up to and with this day
     */
    public static function allow(Business $business, ?int $limitPaisa, ?string $until, string $note): SellerAccount
    {
        return DB::transaction(function () use ($business, $limitPaisa, $until, $note) {
            $account = SellerLedger::locked((string) $business->getKey());
            $account->forceFill(['due_limit_paisa' => $limitPaisa, 'extra_until' => $until, 'limit_note' => $note])->save();
            Audit::record('platform.commission.seller_limit', $account,
                summary: __('seller_dues.audit.limit', ['seller' => $business->name], 'bn'), changes: Audit::diff($account), meta: ['reason' => $note], business: $business);
            self::look($account);

            return $account;
        });
    }
}
