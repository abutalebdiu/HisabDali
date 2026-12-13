<?php

namespace App\Modules\Discounts\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Sales\Support\DiscountLimits;
use Illuminate\Database\Eloquent\Builder;

/**
 * M12.05 Discount report data (BR-M12.05-03 "reports still show
 * discount_total from the voucher"): the posted sales of a period, how
 * much discount they gave (vouchers.discount_paisa) against the bill
 * before discount (subtotal_paisa), and who gave it, with each person's
 * role limit. Reads vouchers only; writes nothing. Added by hand.
 */
final class DiscountReport
{
    /** Posted sales of the period, optionally of one person, optionally only those with a discount. */
    public static function sales(string $from, string $to, ?string $userId = null, bool $onlyDiscounted = true): Builder
    {
        return Voucher::query()
            ->where('voucher_type', 'sale')->where('status', 'posted')
            ->whereBetween('voucher_date', [$from, $to])
            ->when($userId, fn ($q) => $q->where('created_by', $userId))
            ->when($onlyDiscounted, fn ($q) => $q->where('discount_paisa', '>', 0));
    }

    /**
     * Totals of the period.
     *
     * @return array{sales: int, discounted: int, subtotal: int, discount: int, percent: int}
     */
    public static function totals(string $from, string $to, ?string $userId = null): array
    {
        $all = self::sales($from, $to, $userId, false)
            ->selectRaw('COUNT(*) AS n, COALESCE(SUM(subtotal_paisa), 0) AS subtotal, COALESCE(SUM(discount_paisa), 0) AS discount, COALESCE(SUM(CASE WHEN discount_paisa > 0 THEN 1 ELSE 0 END), 0) AS discounted')
            ->toBase()->first();

        $subtotal = (int) ($all->subtotal ?? 0);
        $discount = (int) ($all->discount ?? 0);

        return [
            'sales' => (int) ($all->n ?? 0),
            'discounted' => (int) ($all->discounted ?? 0),
            'subtotal' => $subtotal,
            'discount' => $discount,
            'percent' => DiscountInput::percentHundredths($discount, $subtotal),
        ];
    }

    /**
     * Discount by person who saved the sale: count, discount, subtotal, the
     * highest percent on one sale, and the person's role limit now.
     *
     * @return list<array{user_id: ?string, name: string, sales: int, discount: int, subtotal: int, percent: int, highest: int, limit: ?float}>
     */
    public static function people(Business $business, string $from, string $to): array
    {
        $rows = self::sales($from, $to)
            ->selectRaw('created_by, COUNT(*) AS n, SUM(discount_paisa) AS discount, SUM(subtotal_paisa) AS subtotal,
                MAX(CASE WHEN subtotal_paisa > 0 THEN discount_paisa * 10000 / subtotal_paisa ELSE 0 END) AS highest')
            ->groupBy('created_by')->orderByRaw('SUM(discount_paisa) DESC')
            ->limit((int) DiscountSettings::get('report.people_max'))
            ->toBase()->get();

        $users = User::query()->whereIn('id', $rows->pluck('created_by')->filter()->all())->pluck('name', 'id');

        return $rows->map(fn ($r) => [
            'user_id' => $r->created_by,
            'name' => $r->created_by ? (string) ($users[$r->created_by] ?? '—') : (string) __('discounts.system'),
            'sales' => (int) $r->n,
            'discount' => (int) $r->discount,
            'subtotal' => (int) $r->subtotal,
            'percent' => DiscountInput::percentHundredths((int) $r->discount, (int) $r->subtotal),
            'highest' => (int) $r->highest,
            'limit' => $r->created_by ? self::limit($business, (string) $r->created_by) : null,
        ])->values()->all();
    }

    /** The person's role limit in percent (owner 100, OI-177). */
    public static function limit(Business $business, string $userId): float
    {
        $limit = DiscountLimits::limitFor($business, $userId);

        return $limit === null ? (float) DiscountSettings::get('owner_percent') : $limit;
    }

    /** People who saved sales in the business, for the filter. @return array<string, string> */
    public static function personOptions(Business $business): array
    {
        return Membership::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->whereNotNull('user_id')->with('user')->get()
            ->filter(fn (Membership $m) => $m->user !== null)
            ->mapWithKeys(fn (Membership $m) => [(string) $m->user_id => (string) $m->user->name])
            ->sort()->all();
    }
}
