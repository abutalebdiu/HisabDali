<?php

namespace App\Modules\AdBoosts\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Billing\Support\Subscriptions;
use App\Modules\BuyerEntries\Support\BuyerBooks;
use App\Modules\BuyerEntries\Support\BuyerEntryException;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * M80.09 The money of a sold ad in the poster's own book, with one press and
 * only when they want it: an ordinary income entry (M13.03) under "other
 * income" on the day of the sale. Offered are the person's own home books
 * (personal, family), and the business the ad was posted for; never one that
 * belongs to somebody else, even when they work there. An ad is written once;
 * when that entry was reversed it can be written again. Added by hand
 * (batch 20).
 */
final class AdIncome
{
    /** Types of a book kept at home (business_types). */
    private const HOME = ['personal', 'family'];

    /** The entry that stands, or null. */
    public static function voucher(Ad $ad): ?Voucher
    {
        $voucher = $ad->income_voucher_id === null ? null : Voucher::withoutGlobalScope('business')->find($ad->income_voucher_id);

        return $voucher === null || $voucher->isReversed() ? null : $voucher;
    }

    /**
     * Where it can be written, each with its cash boxes, banks and wallets.
     *
     * @return array<string, array<string, string>> name of the book => ["business id:account id" => account]
     */
    public static function choices(User $user, Ad $ad): array
    {
        if ($ad->state !== Ad::SOLD || $ad->sold_paisa === null || self::voucher($ad) !== null) {
            return [];
        }

        $out = [];

        foreach (self::books($user, $ad)->orderBy('name')->get() as $business) {
            try {
                $accounts = BuyerBooks::run((string) $business->getKey(), (string) $user->getKey(), fn (Business $b) => self::may($b) ? MoneyAccounts::options() : []);
            } catch (BuyerEntryException) {
                continue;
            }

            foreach ($accounts as $id => $name) {
                $out[$business->name][$business->getKey().':'.$id] = $name;
            }
        }

        return $out;
    }

    /**
     * @param  string  $choice  one of choices()
     *
     * @throws AdBoostException not_there, written, book (with the reason of the book)
     */
    public static function write(User $user, Ad $ad, string $choice): Voucher
    {
        [$businessId, $accountId] = array_pad(explode(':', $choice, 2), 2, '');

        if (! Str::isUuid($businessId) || ! Str::isUuid($accountId)) {
            throw new AdBoostException('not_there', field: 'income');
        }

        return DB::transaction(function () use ($user, $ad, $businessId, $accountId) {
            $row = Ad::query()->where('user_id', $user->getKey())->whereKey($ad->getKey())->lockForUpdate()->firstOrFail();

            if (self::voucher($row) !== null) {
                throw new AdBoostException('written', field: 'income');
            }

            if ($row->state !== Ad::SOLD || $row->sold_paisa === null || ! self::books($user, $row)->whereKey($businessId)->exists()) {
                throw new AdBoostException('not_there', field: 'income');
            }

            $voucher = self::plain(fn () => BuyerBooks::run($businessId, (string) $user->getKey(), function (Business $business) use ($row, $user, $accountId) {
                if (! self::may($business) || ! isset(MoneyAccounts::options()[$accountId])) {
                    throw new AdBoostException('not_there', field: 'income');
                }

                return CategoryVouchers::record($business, 'income', [
                    'voucher_date' => $row->sold_at->copy()->timezone('Asia/Dhaka')->toDateString(),
                    'receipt_no' => (string) $row->number,
                    'notes' => (string) __('ad_boosts.income.note', ['title' => $row->title, 'number' => $row->number], 'bn'),
                    'lines' => [['account_id' => BuyerBooks::heading($business, 'income', 'refund_accounts')->getKey(), 'amount_paisa' => $row->sold_paisa]],
                    'payments' => [['account_id' => $accountId, 'amount_paisa' => $row->sold_paisa]],
                ], (string) $user->getKey());
            }));
            $row->forceFill(['income_voucher_id' => $voucher->getKey()])->save();

            return $voucher;
        });
    }

    /** Own books only: the person is the owner, not staff. */
    private static function books(User $user, Ad $ad)
    {
        return Business::query()->where('owner_id', $user->getKey())->where('status', 'active')->where(fn ($q) => $q->whereIn('type', self::HOME)->when($ad->business_id !== null, fn ($w) => $w->orWhere('id', $ad->business_id)))
            ->whereIn('id', Membership::withoutGlobalScope('business')->where('user_id', $user->getKey())->where('status', Membership::ACTIVE)->select('business_id'));
    }

    /** Inside BuyerBooks::run(). A business behind with its fee gets no new entries (M32.06). */
    private static function may(Business $business): bool
    {
        return ! Subscriptions::limited($business) && Access::allows('core.ledger.income.create');
    }

    private static function plain(Closure $write): Voucher
    {
        try {
            return $write();
        } catch (AdBoostException $e) {
            throw $e;
        } catch (Throwable $e) {
            $text = $e instanceof BuyerEntryException ? $e->getMessage() : Vouchers::message($e);

            if ($text === null) {
                throw $e;
            }

            throw new AdBoostException('book', ['why' => $text], 'income');
        }
    }
}
