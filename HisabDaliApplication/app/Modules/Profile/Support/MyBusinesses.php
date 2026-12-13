<?php

namespace App\Modules\Profile\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\AppMenu\Support\AppMenu;
use App\Modules\BusinessTypes\Support\BusinessTypeCatalog;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Receivables\Support\DuesBook;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * M01.04 The person's businesses and roles, and the read-only combined
 * summary (SRS R1 Part 2a M01.04). Added by hand. Reads only.
 *
 *  - In R1 a role comes from a membership: switching role means switching
 *    business (§1). Only active memberships of businesses that are not
 *    closed are listed (FR-M01.04-01), 25 a page (§9).
 *  - menu_version is AppMenu's version of that business for this person,
 *    so the app knows when to fetch the menu again (M31.05, M02.03).
 *  - Combined summary (FR-M01.04-04, -05, BR-M01.04-02): per business cash
 *    and bank (MoneyAccounts, M13.02), পাবো / দেবো (DuesBook, M13.04) and
 *    income, expense and profit of the period (ProfitService, M13.06). A
 *    business shows figures only where the person owns it or their role
 *    holds core.report.summary.view; the owner total adds only businesses
 *    whose owner is the person. At most 25 businesses a call (§9).
 *    Until the ledger has vouchers the figures are 0 (BR-M01.04-03).
 */
final class MyBusinesses
{
    /** Active memberships of open businesses, by business name. */
    public static function query(User $user)
    {
        // A sub-select, not a join: memberships and businesses both have "status".
        return $user->activeMemberships()
            ->with(['business', 'role'])
            ->orderBy(Business::query()->select('name')->whereColumn('businesses.id', 'memberships.business_id')->limit(1))
            ->orderBy('memberships.id');
    }

    public static function page(User $user, int $page = 1, ?int $perPage = null): LengthAwarePaginator
    {
        $perPage ??= (int) ProfileSettings::get('businesses_per_page');

        return self::query($user)->paginate($perPage, ['*'], 'page', max(1, $page));
    }

    /** Role key of a membership: the template key (owner, manager …) or "custom". */
    public static function roleKey(Membership $m): string
    {
        return (string) ($m->role?->key ?: 'custom');
    }

    /** True when the person owns the business (businesses.owner_id). */
    public static function owns(Business $business, User $user): bool
    {
        return (string) $business->owner_id === (string) $user->getKey();
    }

    /** FR-M01.04-05: may the person see this business's figures in the combined summary? */
    public static function canSeeFigures(Membership $m, User $user): bool
    {
        if ($m->business && self::owns($m->business, $user)) {
            return true;
        }

        return (bool) $m->role?->isOwner()
            || in_array((string) ProfileSettings::get('summary_key'), (array) ($m->role?->permissionKeys() ?? []), true);
    }

    public static function typeLabel(?string $type, string $locale): string
    {
        $row = $type ? BusinessTypeCatalog::find($type) : null;

        if ($row === null) {
            return (string) $type;
        }

        return $locale === 'en' ? (string) ($row->name_en ?: $row->name_bn) : (string) $row->name_bn;
    }

    /** One row of GET /me/businesses (SRS M01.04 §10), plus a few fields the web page uses. */
    public static function row(Membership $m, User $user, bool $withMenu = true): array
    {
        $business = $m->business;

        return [
            'id' => (string) $business->getKey(),
            'name' => $business->name,
            'business_type' => $business->type,
            'business_type_bn' => self::typeLabel($business->type, 'bn'),
            'business_type_en' => self::typeLabel($business->type, 'en'),
            'role_key' => self::roleKey($m),
            'role_name_bn' => (string) ($m->role?->name_bn ?? ''),
            'role_name_en' => (string) ($m->role?->name_en ?: $m->role?->name_bn ?? ''),
            'is_owner' => self::owns($business, $user),
            'status' => (string) $business->status,
            'is_current' => (string) $business->getKey() === (string) (CurrentBusiness::id() ?? session(CurrentBusiness::SESSION_KEY) ?? $user->getAttribute('last_business_id')),
            'menu_version' => $withMenu ? self::menuVersion($business, $m) : null,
        ];
    }

    /** AppMenu's menu_version of a business for this member, or null when it cannot be built. */
    public static function menuVersion(Business $business, Membership $membership): ?string
    {
        try {
            return self::inBusiness($business, $membership, fn () => AppMenu::build($business, $membership, 'app')['menu_version']);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Run $read with another business open for this request, then put the
     * open one back. Permission answers are cleared before and after, so no
     * key of one business is read for another.
     */
    public static function inBusiness(Business $business, Membership $membership, \Closure $read): mixed
    {
        $before = [CurrentBusiness::get(), CurrentBusiness::membership()];
        CurrentBusiness::set($business, $membership);
        Access::flush();

        try {
            return $read();
        } finally {
            CurrentBusiness::clear();

            if ($before[0] !== null && $before[1] !== null) {
                CurrentBusiness::set($before[0], $before[1]);
            }

            Access::flush();
        }
    }

    /** Staff invites waiting for this person's number (§9 Empty data shows them). */
    public static function invites(User $user)
    {
        return Membership::withoutGlobalScope('business')
            ->with(['business', 'role'])
            ->where('mobile', $user->mobile)
            ->where('status', Membership::INVITED)
            ->where('invite_expires_at', '>', now());
    }

    /**
     * The combined summary for a period (SRS M01.04 §10). Amounts in paisa.
     *
     * @param  array{from: string, to: string}  $period
     * @return array{rows: list<array>, owner_total: array, inter_business: array{difference: int, matched: bool}, total: int, page: int, has_more: bool}
     */
    public static function summary(User $user, array $period, int $page = 1): array
    {
        $max = max(1, (int) ProfileSettings::get('summary_max_businesses'));
        $paged = self::page($user, $page, $max);
        $memberships = collect($paged->items());
        $rows = [];
        $owned = [];
        $total = ['cash_bank' => 0, 'receivable' => 0, 'payable' => 0, 'income' => 0, 'expense' => 0, 'profit' => 0];

        ProfitService::snapshot(function () use ($memberships, $user, $period, &$rows, &$owned, &$total) {
            foreach ($memberships as $m) {
                $business = $m->business;
                $own = self::owns($business, $user);
                $figures = self::canSeeFigures($m, $user) ? self::figures($business, $period) : null;

                $rows[] = [
                    'membership' => $m,
                    'business' => $business,
                    'role_key' => self::roleKey($m),
                    'in_owner_total' => $own,
                    'figures' => $figures,
                ];

                if ($own && $figures !== null) {
                    $owned[] = (string) $business->getKey();

                    foreach ($total as $k => $v) {
                        $total[$k] = $v + $figures[$k];
                    }
                }
            }
        });

        $inter = ProfitService::interBusiness($owned, $period['to']);

        return [
            'rows' => $rows,
            'owner_total' => ['businesses' => count($owned)] + $total,
            'inter_business' => ['difference' => (int) $inter['difference'], 'matched' => (int) $inter['difference'] === 0],
            'total' => $paged->total(),
            'page' => $paged->currentPage(),
            'has_more' => $paged->hasMorePages(),
        ];
    }

    /**
     * Figures of one business (FR-M23.03-12): cash and bank now, পাবো and
     * দেবো as of the period end, income, expense and profit in the period.
     *
     * @param  array{from: string, to: string}  $period
     * @return array{cash_bank: int, receivable: int, payable: int, income: int, expense: int, profit: int}
     */
    public static function figures(Business $business, array $period): array
    {
        $id = (string) $business->getKey();
        $cash = (int) MoneyAccounts::overview($business, $period['to'])['total'];
        $dues = DuesBook::filter(DuesBook::rows($id, $period['to']), ['group' => 'all'])['totals'];
        $pl = ProfitService::totals($id, $period['from'], $period['to']);

        return [
            'cash_bank' => $cash,
            'receivable' => (int) $dues[DuesBook::RECEIVE]['amount'],
            'payable' => (int) $dues[DuesBook::PAY]['amount'],
            'income' => (int) $pl['income'],
            'expense' => (int) $pl['expense'],
            'profit' => (int) $pl['profit'],
        ];
    }

    /** "52829.00" / "-6523.00": paisa as a decimal string for the API. */
    public static function decimal(?int $paisa): ?string
    {
        if ($paisa === null) {
            return null;
        }

        return ($paisa < 0 ? '-' : '').intdiv(abs($paisa), 100).'.'.str_pad((string) (abs($paisa) % 100), 2, '0', STR_PAD_LEFT);
    }
}
