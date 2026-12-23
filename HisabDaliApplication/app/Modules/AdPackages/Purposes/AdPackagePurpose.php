<?php

namespace App\Modules\AdPackages\Purposes;

use App\Modules\AdPackages\Models\AdPackageOrder;
use App\Modules\AdPackages\Models\AdPackagePayment;
use App\Modules\AdPackages\Support\AdPackageException;
use App\Modules\AdPackages\Support\AdPackageOrders;
use App\Modules\AdPackages\Support\AdPackages;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\PlatformPay\Purposes\BillPurpose;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** M80.12 A package of ads paid online by a business: its months begin at once, or after the ones that run. Added by hand (batch 22). */
final class AdPackagePurpose extends BillPurpose
{
    /** The business first, like every other step on its packages. */
    public function lock(OnlinePayment $payment): void
    {
        $businessId = AdPackageOrder::query()->whereKey($payment->about_id)->value('business_id');
        $businessId === null || AdPackages::lock((string) $businessId);
        parent::lock($payment);
    }

    protected function bills(): Builder
    {
        return AdPackageOrder::query();
    }

    protected function rows(Model $bill): Builder
    {
        return AdPackagePayment::query()->where('order_id', $bill->getKey());
    }

    protected function isOpen(Model $bill): bool
    {
        return $bill->isOpen();
    }

    protected function isPaid(Model $bill): bool
    {
        return $bill->isPaid();
    }

    protected function make(Model $bill, OnlinePayment $payment, string $txn): Model
    {
        return AdPackageOrders::online($bill, $payment, $txn);
    }

    protected function approve(Model $row, int $paisa): bool
    {
        try {
            AdPackageOrders::approve($row, $paisa, null, null, null);
        } catch (AdPackageException) {
            return false;
        }

        return true;
    }

    protected function rowUrl(Model $row, bool $absolute = true): string
    {
        return route('admin.ad_package_orders.show', $row->order_id, $absolute);
    }

    protected function adminKey(): string
    {
        return 'admin.ad_order.update';
    }

    protected function backPath(OnlinePayment $payment, bool $absolute = false): string
    {
        return route('panel.ad_package.order', array_filter(['order' => $payment->about_id, 'business' => $payment->business_id]), $absolute);
    }
}
