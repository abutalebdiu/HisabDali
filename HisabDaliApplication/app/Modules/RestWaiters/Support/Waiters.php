<?php

namespace App\Modules\RestWaiters\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Modules\RestOrders\Support\OrderException;
use App\Modules\RestOrders\Support\OrderSettings;
use App\Modules\RestWaiters\Models\RestWaiter;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M82.02 The only writer of rest_waiters. A waiter is switched off, never deleted: the orders keep the name. Added by hand (batch 46). */
final class Waiters
{
    /** @return Builder<RestWaiter> */
    public static function query(Business $business): Builder
    {
        return RestWaiter::query()->withoutGlobalScope('business')->where('rest_waiters.business_id', $business->getKey());
    }

    /** @return Collection<int, RestWaiter> */
    public static function all(Business $business, bool $onlyOn = true): Collection
    {
        return self::query($business)->when($onlyOn, fn ($q) => $q->active())->orderByDesc('is_active')->orderBy('name')->get();
    }

    /** The waiter who is this user, or null. */
    public static function mine(Business $business, ?string $userId): ?RestWaiter
    {
        return $userId === null ? null : self::query($business)->active()->where('user_id', $userId)->first();
    }

    /** Users of the business a waiter may be. @return array<string, string> user id => name */
    public static function users(Business $business, ?RestWaiter $of = null): array
    {
        $taken = self::query($business)->whereNotNull('user_id')->when($of?->exists, fn ($q) => $q->whereKeyNot($of->getKey()))->pluck('user_id')->all();

        return Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Membership::ACTIVE)->whereNotNull('user_id')->whereNotIn('user_id', $taken)->with('user:id,name')->get()
            ->filter(fn ($m) => $m->user !== null)->sortBy(fn ($m) => $m->user->name)->mapWithKeys(fn ($m) => [(string) $m->user_id => (string) $m->user->name])->all();
    }

    /** @param array<string, mixed> $data name, user_id @throws OrderException name, user, waiters_max */
    public static function add(Business $business, array $data, string $userId): RestWaiter
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            self::lock($business);
            $most = (int) OrderSettings::get('waiters_max');
            self::query($business)->count() >= $most && throw new OrderException('rest_waiters.waiters_max', ['n' => Display::number($most)], 'name');
            $row = (new RestWaiter)->forceFill(['business_id' => $business->getKey(), 'created_by' => $userId]);
            self::fill($business, $row, $data);
            $row->save();
            self::log('created', $row);

            return $row;
        });
    }

    /** @param array<string, mixed> $data as add() */
    public static function update(RestWaiter $waiter, array $data): RestWaiter
    {
        return DB::transaction(function () use ($waiter, $data) {
            [$business, $row] = self::fresh($waiter);
            self::fill($business, $row, $data);

            if ($row->isDirty()) {
                $fields = array_keys($row->getDirty());
                $row->save();
                self::log('updated', $row, ['fields' => $fields]);
            }

            return $row;
        });
    }

    public static function switch(RestWaiter $waiter, bool $on): RestWaiter
    {
        return DB::transaction(function () use ($waiter, $on) {
            [, $row] = self::fresh($waiter);

            if ($row->is_active !== $on) {
                $row->forceFill(['is_active' => $on])->save();
                self::log($on ? 'on' : 'off', $row);
            }

            return $row;
        });
    }

    /** @param array<string, mixed> $data */
    private static function fill(Business $business, RestWaiter $row, array $data): void
    {
        $name = mb_substr(Str::squish((string) ($data['name'] ?? '')), 0, 80);
        $name === '' && throw new OrderException('rest_waiters.name', [], 'name');
        $user = filled($data['user_id'] ?? null) ? (string) $data['user_id'] : null;
        $user === null || $user === $row->user_id || isset(self::users($business, $row)[$user]) || throw new OrderException('rest_waiters.user', [], 'user_id');
        $row->forceFill(['name' => $name, 'user_id' => $user]);
    }

    /** @return array{0: Business, 1: RestWaiter} */
    private static function fresh(RestWaiter $waiter): array
    {
        $business = Business::query()->findOrFail($waiter->business_id);
        self::lock($business);

        return [$business, self::query($business)->lockForUpdate()->findOrFail($waiter->getKey())];
    }

    private static function lock(Business $business): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['rest.waiters:'.$business->getKey()]);
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, RestWaiter $row, array $meta = []): void
    {
        Audit::record('service.restaurant.waiter.'.$what, $row, summary: __('rest_waiters.audit.'.$what, ['name' => (string) $row->name], 'bn'), meta: $meta, business: $row->business_id);
    }
}
