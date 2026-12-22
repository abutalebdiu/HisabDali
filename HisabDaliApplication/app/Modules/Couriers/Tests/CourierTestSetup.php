<?php

namespace App\Modules\Couriers\Tests;

use App\Modules\CodRemits\Support\CodRemitSettings;
use App\Modules\Commission\Support\CommissionSettings;
use App\Modules\Couriers\Database\Seeders\CourierSeeder;
use App\Modules\Couriers\Models\Courier;
use App\Modules\Couriers\Models\Parcel;
use App\Modules\Couriers\Models\SellerCourier;
use App\Modules\Couriers\Support\CourierException;
use App\Modules\Couriers\Support\Parcels;
use App\Modules\Couriers\Support\SellerAccounts;
use App\Modules\Delivery\Database\Seeders\DeliveryClassSeeder;
use App\Modules\Delivery\Support\DeliveryClasses;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\ShopOrders\Tests\ShopOrderTestSetup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * The seller of ShopOrderTestSetup (Savar, Dhaka) with the couriers of the
 * seeder and a Steadfast account. No real server is ever called. Five kilos
 * cost ৳550 and ৳50 delivery: ৳600. Added by hand (batch 17).
 */
trait CourierTestSetup
{
    use ShopOrderTestSetup {
        setUp as setUpShop;
        tearDown as tearDownShop;
    }

    private const STEADFAST = 'portal.packzy.com/api/v1';

    private const PATHAO = 'courier-api-sandbox.pathao.com/aladdin/api/v1';

    protected function setUp(): void
    {
        $this->setUpShop();
        Http::preventStrayRequests();
        CodRemitSettings::fake();
        CommissionSettings::fake(['enabled' => false]);
        $this->seed([DeliveryClassSeeder::class, CourierSeeder::class]);
        DeliveryClasses::forget();
    }

    protected function tearDown(): void
    {
        CodRemitSettings::fake(null);
        CommissionSettings::fake(null);
        $this->travelBack();
        $this->tearDownShop();
    }

    private function courier(string $key, array $over = []): Courier
    {
        $row = Courier::query()->where('key', $key)->firstOrFail();
        $row->fill($over)->save();

        return $row;
    }

    private function account(string $key = 'steadfast', array $switches = []): SellerCourier
    {
        $keys = $key === 'steadfast' ? ['api_key' => 'ak-111', 'secret_key' => 'sk-222'] : ['client_id' => 'cid', 'client_secret' => 'cs', 'username' => 'shop@example.com', 'password' => 'pw-333', 'store_id' => '77'];

        return SellerAccounts::save($this->business, $this->courier($key), array_replace(['enabled' => true, 'sandbox' => $key === 'pathao', 'auto_finish' => false], $switches), $keys, $this->ownerId);
    }

    /** Packed and waiting. */
    private function packed(int $kg = 5, array $buyer = [], array $over = []): SellerOrder
    {
        $order = $this->order($kg, $over + ['buyer' => array_replace(['name' => 'করিম মিয়া', 'mobile' => '01712345678', 'district' => 'dhaka', 'upazila' => 'ধামরাই', 'address' => 'বাসা ৫, কলেজ রোড', 'note' => null], $buyer)]);
        SellerOrders::accept($this->business, $order, $this->ownerId);

        return SellerOrders::pack($this->business, $order, $this->ownerId);
    }

    /** Written by hand and given. */
    private function byHand(?SellerOrder $order = null, string $key = 'sundarban', array $data = ['tracking_no' => 'SB-901']): Parcel
    {
        return Parcels::give($this->business, $order ?? $this->packed(), $this->courier($key), $data, $this->ownerId);
    }

    /** Booked at the pretended Steadfast. */
    private function booked(?SellerOrder $order = null, string $id = '1424107'): Parcel
    {
        SellerAccounts::of($this->business, $this->courier('steadfast')) ?? $this->account();
        Http::fake([self::STEADFAST.'/create_order' => Http::response(['status' => 200, 'message' => 'Consignment has been created successfully.', 'consignment' => ['consignment_id' => (int) $id, 'invoice' => 'x', 'tracking_code' => 'TC'.$id, 'cod_amount' => 600, 'status' => 'in_review']])]);

        return Parcels::book($this->business, $order ?? $this->packed(), $this->courier('steadfast'), ['grams' => 5200, 'note' => null], $this->ownerId);
    }

    private function given(Parcel $parcel): Parcel
    {
        return Parcels::give($this->business, $parcel->order, null, [], $this->ownerId);
    }

    /** What Steadfast says from now on. */
    private function says(string $status): void
    {
        Http::fake([self::STEADFAST.'/status_by_*' => Http::response(['status' => 200, 'delivery_status' => $status])]);
    }

    private function heard(string $userId, string $type): int
    {
        return DB::table('notifications')->where('user_id', $userId)->where('type', $type)->where('channel', 'in_app')->count();
    }

    private function why(callable $do): ?string
    {
        try {
            $do();
        } catch (CourierException|SellerOrderException $e) {
            return $e->reason;
        }

        return null;
    }
}
