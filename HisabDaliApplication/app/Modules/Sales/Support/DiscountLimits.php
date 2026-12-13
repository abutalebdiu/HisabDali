<?php

namespace App\Modules\Sales\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\Role;

/**
 * M12.05 Discount, the owner's rule: the owner sets the most discount each
 * role may give, in percent of the bill; the owner has no limit. The limit
 * counts every discount on the sale (each line's own discount and the bill
 * discount together) against the bill before discount (subtotal), and each
 * line's own discount against that line.
 *
 * Roles are keyed by their template key (manager, data_entry, viewer); a
 * custom role (no key) is keyed "role_<id>" and, when the owner set
 * nothing for it, gets discount_limit_other_roles.
 */
final class DiscountLimits
{
    /** Key the settings use for a role. */
    public static function roleKey(Role $role): string
    {
        return $role->key ?: 'role_'.$role->getKey();
    }

    /**
     * Limit in percent for a person in a business, or null for no limit
     * (owner, or no person: system and seeders).
     */
    public static function limitFor(Business $business, ?string $userId): ?float
    {
        if ($userId === null || $userId === '' || (string) $business->owner_id === (string) $userId) {
            return null;
        }

        $membership = Membership::withoutGlobalScope('business')
            ->where('business_id', $business->getKey())->where('user_id', $userId)
            ->where('status', Membership::ACTIVE)->with(['role' => fn ($q) => $q->withoutGlobalScope('business')])->first();

        $role = $membership?->role;

        if (! $role) {
            return 0.0;
        }

        if ($role->isOwner()) {
            return null;
        }

        $limits = SalesSettings::discountLimits($business);

        return (float) ($limits[self::roleKey($role)] ?? SalesSettings::get('discount_limit_other_roles') ?? 0);
    }

    /** Is $discount within $limit % of $base? Exact: discount × 10,000 ≤ base × limit(in hundredths). */
    public static function within(int $discount, int $base, float $limit): bool
    {
        if ($discount <= 0) {
            return true;
        }

        $hundredths = (int) round($limit * 100);

        return $discount * 10000 <= $base * $hundredths;
    }

    /**
     * Refuse a discount above the person's limit with a Bangla message.
     *
     * @param  list<array{amount: int, discount: int, name: string}>  $lines  each line's own discount
     *
     * @throws SalesException
     */
    public static function check(Business $business, ?string $userId, int $subtotal, int $totalDiscount, array $lines = []): void
    {
        $limit = self::limitFor($business, $userId);

        if ($limit === null) {
            return;
        }

        $show = \App\Support\Display::number(rtrim(rtrim(number_format($limit, 2, '.', ''), '0'), '.'));

        // BR-M12.05-02 counts the whole voucher; the per-line check is a
        // switch (discounts.check_each_line, off by default; batch 6).
        $eachLine = (bool) \App\Modules\Discounts\Support\DiscountSettings::get('check_each_line');

        foreach ($eachLine ? $lines : [] as $line) {
            if (! self::within($line['discount'], $line['amount'], $limit)) {
                throw new SalesException('discount_over_limit_line', ['item' => $line['name'], 'limit' => $show], 'items');
            }
        }

        if (! self::within($totalDiscount, $subtotal, $limit)) {
            throw new SalesException('discount_over_limit', ['limit' => $show], 'bill_discount_value');
        }
    }
}
