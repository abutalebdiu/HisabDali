<?php

namespace App\Modules\BookWarnings\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Billing\Support\Entitlements;
use App\Modules\BookWarnings\Models\BookWarning;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\Access;
use Illuminate\Support\Collection;

/**
 * M36.06 Who sees which warnings: only those about pages the person may
 * open anyway. A warning tells figures of that page, so this counts on the
 * list, the card, the buttons and in the notice alike. Added by hand
 * (batch 24).
 */
final class WarningAccess
{
    public const VIEW = 'core.report.warning.view';

    /** All of these are needed. */
    private const TOPICS = ['expense' => ['core.ledger.expense.view'], 'deposit' => ['transport.collection.deposit.view'], 'stock' => ['core.inventory.stock.view'], 'cash' => ['core.ledger.ledger.view']];

    /** What one kind needs besides: it shows sales, or the ledger. */
    private const KINDS = ['under_cost' => ['core.sales.sale.view'], 'stock_value' => ['core.ledger.ledger.view']];

    private const MODULES = ['expense' => null, 'deposit' => 'transport.collection', 'stock' => 'core.inventory', 'cash' => null];

    public static function moduleOn(Business $business, string $topic): bool
    {
        return self::MODULES[$topic] === null || ModuleSwitch::on($business, self::MODULES[$topic]);
    }

    /** Kinds the person on the page sees. @return list<string> */
    public static function mine(Business $business): array
    {
        return self::kinds($business, fn (string $key) => Access::allows($key));
    }

    /** Kinds a person of the business sees, whoever is signed in. @return list<string> */
    public static function of(Business $business, User $user): array
    {
        $membership = Membership::withoutGlobalScopes()->where('business_id', $business->getKey())->where('user_id', $user->getKey())->where('status', Membership::ACTIVE)->with('role')->first();

        return $membership === null ? [] : self::ofRole($business, $membership);
    }

    /** Who may see any warning at all: user id => kinds. @return Collection<string, list<string>> */
    public static function people(Business $business): Collection
    {
        return Membership::withoutGlobalScopes()->where('business_id', $business->getKey())->where('status', Membership::ACTIVE)->whereNotNull('user_id')->with('role')->get()
            ->mapWithKeys(fn (Membership $m) => [(string) $m->user_id => self::ofRole($business, $m)])->filter(fn (array $kinds) => $kinds !== []);
    }

    /** @return list<string> */
    private static function ofRole(Business $business, Membership $membership): array
    {
        $keys = array_flip($membership->role?->permissionKeys() ?? []);
        $may = fn (string $key) => isset($keys[$key]) && Entitlements::permits($business, $key);

        return $may(self::VIEW) ? self::kinds($business, $may) : [];
    }

    /** @param callable(string): bool $may @return list<string> */
    private static function kinds(Business $business, callable $may): array
    {
        $out = [];

        foreach (WarningSettings::topics($business) as $topic) {
            foreach (BookWarning::KINDS[$topic] as $kind) {
                if (collect([...self::TOPICS[$topic], ...(self::KINDS[$kind] ?? [])])->every($may)) {
                    $out[] = $kind;
                }
            }
        }

        return $out;
    }
}
