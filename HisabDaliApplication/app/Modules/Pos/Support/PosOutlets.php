<?php

namespace App\Modules\Pos\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Membership;
use App\Models\Voucher;
use App\Modules\Pos\Models\Outlet;
use App\Modules\Pos\Models\OutletStaff;
use App\Modules\Pos\Models\PosShift;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Stock\Support\Stores;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * M14.04 Outlet rules that are not plain CRUD. Written by hand (batch 9).
 *
 *  - Who may sell where: the owner at every outlet; anyone else at an
 *    outlet that lists them, or at an outlet with no staff list when
 *    open_when_no_staff is on.
 *  - The first outlet is made by itself the first time the POS opens
 *    (default store, cash account, retail price).
 *  - The outlet each person used last (pos_last_outlets).
 *  - An outlet with bills is closed, not deleted.
 */
final class PosOutlets
{
    /** Add or change an outlet. */
    public static function save(Business $business, ?Outlet $outlet, array $data, ?string $userId): Outlet
    {
        return DB::transaction(function () use ($business, $outlet, $data, $userId) {
            $creating = $outlet === null;
            $outlet ??= new Outlet;
            $outlet->fill($data);
            $outlet->business_id = $business->getKey();
            if ($creating) {
                $outlet->created_by = $userId;
            }
            $outlet->save();

            Audit::record($creating ? 'commerce.pos.outlet.created' : 'commerce.pos.outlet.updated', $outlet,
                summary: __($creating ? 'outlets.audit.created' : 'outlets.audit.updated', ['name' => $outlet->name], 'bn'),
                changes: $creating ? [] : Audit::diff($outlet),
                business: $business);

            return $outlet;
        });
    }

    /**
     * Replace the staff list of an outlet. Only active members of the
     * business who are not the owner can be listed.
     *
     * @param  list<string>  $userIds
     */
    public static function setStaff(Business $business, Outlet $outlet, array $userIds, ?string $by): int
    {
        $allowed = self::staffChoices($business)->keys()->all();
        $ids = array_values(array_intersect(array_unique(array_map('strval', $userIds)), $allowed));

        return DB::transaction(function () use ($business, $outlet, $ids, $by) {
            $before = OutletStaff::withoutGlobalScope('business')->where('pos_outlet_id', $outlet->getKey())->pluck('user_id')->map(fn ($id) => (string) $id)->sort()->values()->all();
            OutletStaff::withoutGlobalScope('business')->where('pos_outlet_id', $outlet->getKey())->delete();

            foreach ($ids as $id) {
                $row = new OutletStaff;
                $row->forceFill([
                    'business_id' => $business->getKey(),
                    'pos_outlet_id' => $outlet->getKey(),
                    'user_id' => $id,
                    'created_by' => $by,
                ])->save();
            }

            $after = $ids;
            sort($after);
            Audit::record('commerce.pos.outlet.staff_updated', $outlet,
                summary: __('outlets.audit.staff', ['name' => $outlet->name, 'count' => count($ids)], 'bn'),
                changes: $before === $after ? [] : ['staff' => [$before, $after]],
                business: $business);

            return count($ids);
        });
    }

    /**
     * Active members who are not the owner: user id => name.
     *
     * @return Collection<string, string>
     */
    public static function staffChoices(Business $business): Collection
    {
        return Membership::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('status', Membership::ACTIVE)
            ->whereNotNull('user_id')
            ->where('user_id', '!=', $business->owner_id)
            ->with(['role' => fn ($q) => $q->withoutGlobalScope('business'), 'user'])
            ->get()
            ->reject(fn (Membership $m) => $m->role?->isOwner())
            ->mapWithKeys(fn (Membership $m) => [(string) $m->user_id => trim((string) ($m->name ?: $m->user?->name)).($m->role ? ' · '.$m->role->optionLabel() : '')])
            ->sort();
    }

    /** Is the person the owner of the business (owner role or owner_id)? */
    public static function isOwner(Business $business, ?string $userId): bool
    {
        if ($userId === null || $userId === '') {
            return false;
        }

        if ((string) $business->owner_id === $userId) {
            return true;
        }

        $membership = Membership::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('user_id', $userId)->where('status', Membership::ACTIVE)
            ->with(['role' => fn ($q) => $q->withoutGlobalScope('business')])->first();

        return (bool) $membership?->role?->isOwner();
    }

    /** May this person sell at this outlet (M14.04)? A closed outlet sells nothing. */
    public static function maySell(Business $business, Outlet $outlet, ?string $userId): bool
    {
        return $outlet->isActive() && self::mayWorkAt($business, $outlet, $userId);
    }

    /**
     * maySell() without the open / closed question (Added by hand, batch 10):
     * who may close the shift of an outlet closed meanwhile (M14.05), and
     * whose bills made offline before it closed are still taken (M14.06).
     */
    public static function mayWorkAt(Business $business, Outlet $outlet, ?string $userId): bool
    {
        if ((string) $outlet->business_id !== (string) $business->getKey()) {
            return false;
        }

        if (self::isOwner($business, $userId)) {
            return true;
        }

        $listed = OutletStaff::withoutGlobalScope('business')->where('pos_outlet_id', $outlet->getKey())->pluck('user_id')->map(fn ($id) => (string) $id);

        if ($listed->isEmpty()) {
            return (bool) PosSettings::get('open_when_no_staff');
        }

        return $userId !== null && $listed->contains($userId);
    }

    /**
     * Open outlets this person may sell at, by name.
     *
     * @return Collection<int, Outlet>
     */
    public static function forUser(Business $business, ?string $userId): Collection
    {
        return Outlet::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('status', Outlet::ACTIVE)->orderBy('name')->get()
            ->filter(fn (Outlet $o) => self::maySell($business, $o, $userId))->values();
    }

    /**
     * The business's first outlet, made the first time the POS opens when
     * the business has none at all: the main store, the cash account
     * (1010), retail prices. Null when there is no cash account to use.
     */
    public static function ensureDefault(Business $business, ?string $userId): ?Outlet
    {
        $businessId = (string) $business->getKey();

        $any = Outlet::withoutGlobalScope('business')->where('business_id', $businessId)->exists();
        if ($any) {
            return null;
        }

        $cash = SalesBook::cashAccountId($business);
        if ($cash === null) {
            return null;
        }

        return DB::transaction(function () use ($business, $businessId, $cash, $userId) {
            DB::table('businesses')->where('id', $businessId)->lock(\App\Modules\Ledger\Support\BooksLock::MODE)->first();

            if (Outlet::withoutGlobalScope('business')->where('business_id', $businessId)->exists()) {
                return null;
            }

            return self::save($business, null, [
                'name' => (string) PosSettings::get('default_outlet_name'),
                'stock_location_id' => (string) Stores::ensureDefault($business)->id,
                'payment_account_id' => $cash,
                'price_kind' => 'retail',
                'receipt_paper' => (string) PosSettings::get('default_paper'),
                'status' => Outlet::ACTIVE,
            ], $userId);
        });
    }

    /** The outlet this person used last, when they may still sell there. */
    public static function last(Business $business, ?string $userId): ?Outlet
    {
        if ($userId === null) {
            return null;
        }

        $id = DB::table('pos_last_outlets')->where('business_id', $business->getKey())->where('user_id', $userId)->value('pos_outlet_id');
        $outlet = $id ? Outlet::withoutGlobalScope('business')->where('business_id', $business->getKey())->find($id) : null;

        return $outlet && self::maySell($business, $outlet, $userId) ? $outlet : null;
    }

    /** The price kind this person used last at the POS, or null. */
    public static function lastKind(Business $business, ?string $userId): ?string
    {
        if ($userId === null) {
            return null;
        }

        $kind = DB::table('pos_last_outlets')->where('business_id', $business->getKey())->where('user_id', $userId)->value('price_kind');

        return in_array($kind, PosSettings::kinds(), true) ? $kind : null;
    }

    /** Keep the outlet (and price kind) this person used. */
    public static function remember(Business $business, ?string $userId, Outlet $outlet, ?string $kind = null): void
    {
        if ($userId === null) {
            return;
        }

        $now = now();
        $row = DB::table('pos_last_outlets')->where('business_id', $business->getKey())->where('user_id', $userId)->first();

        if ($row) {
            DB::table('pos_last_outlets')->where('id', $row->id)->update([
                'pos_outlet_id' => $outlet->getKey(),
                'price_kind' => in_array($kind, PosSettings::kinds(), true) ? $kind : $row->price_kind,
                'updated_at' => $now,
            ]);

            return;
        }

        DB::table('pos_last_outlets')->insert([
            'id' => (string) Str::uuid(),
            'business_id' => $business->getKey(),
            'user_id' => $userId,
            'pos_outlet_id' => $outlet->getKey(),
            'price_kind' => in_array($kind, PosSettings::kinds(), true) ? $kind : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /** Does the outlet have POS bills (sale vouchers with its outlet_id)? */
    public static function hasBills(Outlet $outlet): bool
    {
        // Added by hand (batch 10): a shift (M14.05) is part of the outlet's history too.
        if (PosShift::withoutGlobalScope('business')->where('pos_outlet_id', $outlet->getKey())->exists()) {
            return true;
        }

        return Voucher::withoutGlobalScope('business')->where('business_id', $outlet->business_id)
            ->where('voucher_type', 'sale')->where('meta->outlet_id', (string) $outlet->getKey())->exists();
    }

    /** Delete an outlet with no bills. @throws PosException */
    public static function delete(Business $business, Outlet $outlet): void
    {
        if (self::hasBills($outlet)) {
            throw new PosException('has_bills', ['name' => $outlet->name], 'status', 'outlets');
        }

        DB::transaction(function () use ($business, $outlet) {
            $name = $outlet->name;
            $outlet->delete();
            Audit::record('commerce.pos.outlet.deleted', null,
                summary: __('outlets.audit.deleted', ['name' => $name], 'bn'),
                meta: ['pos_outlet_id' => (string) $outlet->getKey()], business: $business);
        });
    }

    /**
     * Active payment accounts of the business (cash, bKash, bank): id => label.
     *
     * @return array<string, string>
     */
    public static function accountOptions(Business $business): array
    {
        return SalesBook::paymentAccounts($business);
    }

    /** Is this an active payment account of the business? */
    public static function isPaymentAccount(Business $business, ?string $id): bool
    {
        return $id !== null && Account::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('id', $id)->where('is_payment_account', true)->where('status', Account::ACTIVE)->exists();
    }

    /**
     * M12.08 receipt designs of the business, for the outlet form, read from
     * package C's print_templates table when it is there (id => name).
     * Empty when the table or its columns are not there.
     *
     * @return array<string, string>
     */
    public static function templateOptions(Business $business): array
    {
        try {
            if (! Schema::hasTable('print_templates') || ! Schema::hasColumn('print_templates', 'name')) {
                return [];
            }

            return DB::table('print_templates')->where('business_id', $business->getKey())
                ->when(Schema::hasColumn('print_templates', 'doc_type'), fn ($q) => $q->whereIn('doc_type', ['receipt', 'all']))
                ->when(Schema::hasColumn('print_templates', 'active'), fn ($q) => $q->where('active', true))
                ->orderBy('name')->pluck('name', 'id')
                ->mapWithKeys(fn ($name, $id) => [(string) $id => (string) $name])->all();
        } catch (\Throwable) {
            return [];
        }
    }
}
