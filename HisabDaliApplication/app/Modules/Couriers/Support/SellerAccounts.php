<?php

namespace App\Modules\Couriers\Support;

use App\Models\Business;
use App\Modules\Couriers\Models\Courier;
use App\Modules\Couriers\Models\SellerCourier;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M19.04 A seller's own account with a courier that has a server. The money
 * at the door and the courier's bill stay between the two of them; HisabDali
 * only books and asks with the seller's keys. The only place that writes
 * seller_couriers. Added by hand (batch 17).
 */
final class SellerAccounts
{
    public static function of(Business $business, Courier $courier): ?SellerCourier
    {
        return SellerCourier::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('courier_id', $courier->getKey())->with('courier')->first();
    }

    /**
     * A key left empty stays as it was. It can only be on with every key.
     *
     * @param  array{enabled: bool, sandbox: bool, auto_finish: bool}  $data
     * @param  array<string, ?string>  $keys
     *
     * @throws CourierException keys_missing, no_server
     */
    public static function save(Business $business, Courier $courier, array $data, array $keys, ?string $userId): SellerCourier
    {
        $driver = Couriers::driverClass($courier) ?? throw new CourierException('no_server');

        return DB::transaction(function () use ($business, $courier, $data, $keys, $userId, $driver) {
            $row = SellerCourier::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('courier_id', $courier->getKey())->lockForUpdate()->first()
                ?? (new SellerCourier)->forceFill(['business_id' => $business->getKey(), 'courier_id' => $courier->getKey(), 'notice_key' => Str::random(40)]);
            $typed = array_filter(array_intersect_key($keys, $driver::fields()), filled(...));
            $row->forceFill(['enabled' => $data['enabled'], 'sandbox' => $data['sandbox'] && $driver::hasSandbox(), 'auto_finish' => $data['auto_finish'], 'updated_by' => $userId]);

            if ($typed !== []) {
                $row->credentials = array_replace((array) $row->credentials, $typed);
                $row->forceFill(['checked_at' => null, 'check_ok' => null, 'check_note' => null]);
            }

            if ($row->enabled && array_filter(array_keys($driver::fields()), fn (string $f) => $row->secret($f) === '') !== []) {
                throw new CourierException('keys_missing', field: 'enabled');
            }

            $row->save();
            $changes = array_diff_key(Audit::diff($row), array_flip(['credentials', 'notice_key', 'updated_by', 'checked_at', 'check_ok', 'check_note']));
            Audit::record('commerce.seller.courier.updated', $row->setRelation('courier', $courier), summary: __('parcel.audit.account', ['name' => $courier->name_bn], 'bn'),
                // Which keys were typed again, never what they are.
                changes: $changes, meta: array_filter(['keys_changed' => array_keys($typed)]), business: $business);

            return $row;
        });
    }

    /** Ask the courier whether it lets us in. */
    public static function check(SellerCourier $account): SellerCourier
    {
        $note = null;

        try {
            Couriers::driver($account)->check();
        } catch (CourierException $e) {
            $note = $e;
        }

        $account->forceFill(['checked_at' => now(), 'check_ok' => $note === null, 'check_note' => $note === null ? null : mb_substr($note->userMessage(), 0, 200)])->save();

        return $account;
    }

    /** The keys are gone; parcels already on their way are followed by hand from now on. */
    public static function forget(Business $business, Courier $courier): void
    {
        $row = self::of($business, $courier);

        if ($row !== null) {
            DB::transaction(function () use ($business, $courier, $row) {
                Audit::record('commerce.seller.courier.deleted', $row, summary: __('parcel.audit.forgot', ['name' => $courier->name_bn], 'bn'), business: $business);
                $row->delete();
            });
        }
    }
}
