<?php

namespace App\Modules\SalonBills\Tests;

use App\Models\Voucher;
use App\Modules\SalonPackages\Models\SalonPackage;
use App\Modules\SalonPackages\Support\Packages;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Batch 27: "only the owner reverses" (setting of the business) counts on the own buttons of the pages too, not only on the voucher page. */
class OwnerTakesBackTest extends TestCase
{
    use BillSetup;
    use RefreshDatabase;

    public function test_where_only_the_owner_reverses_a_manager_is_stopped_on_every_page(): void
    {
        $this->setUpBills();
        $package = $this->soldPackage();
        Packages::back($package, ['back' => '8000', 'account_id' => $this->cash, 'reason' => 'আর আসবেন না'], $this->userId);
        $bill = $this->bill([['service_id' => $this->haircut->getKey()]], ['party_id' => (string) $this->salma->getKey()]);
        $return = SalesService::createReturn($this->salon, $bill->voucher, ['voucher_date' => $bill->dayString(), 'return_reason' => 'সেবা ঠিকমতো হয়নি', 'lines' => [(string) $bill->lines[0]->voucher_line_id => ['qty' => '1']]], $this->userId);
        $other = $this->bill([['service_id' => $this->haircut->getKey()]]);
        $this->salon->forceFill(['settings' => ['reversal_needs_owner_approval' => true] + (array) $this->salon->settings])->save();
        $words = __('vouchers.owner_must_reverse');
        $data = ['reason' => 'ভুল করে লেখা হয়েছিল'];

        $this->asSalonStaff('manager');
        $this->post(route('panel.salon_packages.undo', $package), $data)->assertSessionHas('error', $words);
        $this->post(route('panel.sale_returns.reverse', $return), $data)->assertSessionHas('error', $words);
        $this->post(route('panel.sales.reverse', $other->voucher_id), $data)->assertSessionHas('error', $words);
        $this->assertSame(SalonPackage::RETURNED, $package->fresh()->state);
        $this->assertSame([Voucher::POSTED, Voucher::POSTED], [$return->fresh()->status, $other->voucher->fresh()->status]);

        try {
            VoucherAccess::assertMayTakeBack();
            $this->fail('A manager may.');
        } catch (VoucherException $e) {
            $this->assertSame($words, $e->getMessage());
        }

        $this->asSalonOwner();
        $this->post(route('panel.salon_packages.undo', $package), $data)->assertSessionHas('success');
        $this->post(route('panel.sale_returns.reverse', $return), $data)->assertSessionHas('success');
        $this->assertSame(SalonPackage::RUNNING, $package->fresh()->state);
    }
}
