<?php

namespace App\Modules\StaffMoney\Tests;

use App\Models\Voucher;
use App\Modules\StaffLeaving\Tests\LeavingTestSetup;
use App\Modules\StaffMoney\Models\StaffAdvance;
use App\Modules\StaffMoney\Models\StaffPayment;
use App\Modules\Vouchers\Support\VoucherAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\RedirectResponse;
use ReflectionMethod;
use Tests\TestCase;

/** "Only the owner takes back" (setting of the business) on the own buttons of the pages of staff money, leaving, expenses and the rest. Added by hand (batch 28). */
class OwnerTakesBackStaffTest extends TestCase
{
    use LeavingTestSetup, RefreshDatabase, StaffMoneyTestSetup;

    private const KEYS = ['hr.employee.view', 'hr.salary.view', 'hr.salary.manage', 'hr.salary.approve', 'hr.salary.pay', 'hr.leaving.view', 'hr.leaving.manage', 'hr.leaving.approve', 'core.ledger.expense.view', 'core.ledger.expense.reverse'];

    /** Buttons that undo an entry of the books, by module; each asks the rule before anything else. */
    private const BUTTONS = [
        'AirTickets' => ['TicketChangeController@undo'], 'AssetCare' => ['AssetServiceController@undo'], 'Cashbook' => ['CashCountController@reverse'], 'CodRemits' => ['CodRemitController@takeBack'],
        'CropUses' => ['CropUseController@reverse'], 'FuelLogs' => ['FillController@undo'], 'Harvests' => ['HarvestController@reverse'], 'IncomeExpense' => ['CategoryVoucherController@reverse'],
        'Imports' => ['ImportController@undo'], 'Labour' => ['AttendanceController@cancel', 'WagePaymentController@reverse'], 'LaundryClaims' => ['LaundryClaimDecisionController@takeBack'],
        'Ledger' => ['JournalController@reverse'], 'Livestock' => ['RecordController@cancel'], 'LivestockBooks' => ['TradeController@undo'], 'Loans' => ['LoanController@reverse'],
        'Machinery' => ['MachineUseController@cancel', 'MachineCostController@cancel'], 'Operations' => ['ActivityController@cancel'], 'Payroll' => ['PayRunController@reverse'],
        'Purchases' => ['PurchaseController@reverse', 'PurchaseReturnController@reverse', 'SupplierPaymentController@reverse'], 'SalonSupplies' => ['SupplyController@undo'],
        'StaffLeaving' => ['StaffLeavingController@reverse'], 'StaffMoney' => ['StaffPaymentController@undo', 'StaffAdvanceController@cancel', 'StaffAdvanceController@undoBack'],
        'Stock' => ['StockEntryController@reverse'], 'VehicleCosts' => ['VehicleJobController@undo'],
    ];

    public function test_who_may_pay_staff_does_not_take_back_where_only_the_owner_does(): void
    {
        [$owner, $business, $karim] = $this->leaver();
        $this->clockAt('2026-12-22 10:00');
        $this->asMember($owner, $business);
        $rina = $this->employee($business, 'রিনা');
        $run = $this->salary($business, '2026-11', [[$rina, 1200000]], '2026-11-30');
        $this->paying($business, [(string) $rina->id => '2000'])->assertSessionHasNoErrors();
        $this->giving($business, $rina, '1000')->assertSessionHasNoErrors();
        [$payment, $advance] = [StaffPayment::query()->sole(), StaffAdvance::query()->sole()];
        $this->post(route('panel.staff_advances.back', $advance), ['back_amount' => '৪০০', 'account_id' => $this->account($business, '1010'), 'back_day' => '2026-12-22', 'key' => (string) \Illuminate\Support\Str::uuid7()])->assertSessionHasNoErrors();
        $entry = $advance->entries()->where('kind', 'money')->sole();
        $leaving = $this->approve($this->settle($karim));
        $owed = $this->book($business, '2020');
        $words = __('vouchers.owner_must_reverse');
        $data = ['reason' => 'ভুল করে লেখা হয়েছিল'];
        $business->forceFill(['settings' => ['reversal_needs_owner_approval' => true] + (array) $business->settings])->save();

        $this->helperWith($business, self::KEYS);
        $this->post(route('panel.staff_leaving.reverse', $leaving), $data)->assertSessionHas('error', $words);
        $this->post(route('panel.staff_payments.undo', $payment), $data)->assertSessionHas('error', $words);
        $this->post(route('panel.staff_advances.undo_back', $advance), $data + ['entry_id' => (string) $entry->id])->assertSessionHas('error', $words);
        $this->post(route('panel.staff_advances.cancel', $advance), $data)->assertSessionHas('error', $words);
        $this->post(route('panel.payroll.reverse', $run), $data)->assertSessionHas('error', $words);
        $this->assertSame(['approved', $owed], [$leaving->fresh()->state, $this->book($business, '2020')]);

        // The owner may; and where the business does not ask for it, so may who holds the right.
        $this->asMember($owner, $business);
        $this->post(route('panel.staff_leaving.reverse', $leaving), $data)->assertSessionHas('success');
        $business->refresh()->forceFill(['settings' => ['reversal_needs_owner_approval' => false] + (array) $business->settings])->save();
        $this->helperWith($business, self::KEYS);
        $this->post(route('panel.staff_payments.undo', $payment), $data)->assertSessionHas('success');
        $this->assertNull(VoucherAccess::stopTakeBack());
    }

    public function test_an_expense_is_not_taken_back_on_its_own_page_either(): void
    {
        [$owner, $business] = $this->owner();
        $this->asMember($owner, $business);
        $spent = \App\Modules\IncomeExpense\Support\CategoryVouchers::record($business, 'expense', ['voucher_date' => now('Asia/Dhaka')->toDateString(), 'notes' => 'চা', 'lines' => [['account_id' => $this->account($business, '5290'), 'amount_paisa' => 25000]], 'payments' => [['account_id' => $this->account($business, '1010'), 'amount_paisa' => 25000]]], (string) $owner->id);
        $business->forceFill(['settings' => ['reversal_needs_owner_approval' => true] + (array) $business->settings])->save();
        $this->helperWith($business, self::KEYS);
        $this->post(route('panel.expenses.reverse', $spent), ['reason' => 'ভুল করে লেখা হয়েছিল'])->assertSessionHas('error', __('vouchers.owner_must_reverse'));
        $this->assertSame(Voucher::POSTED, $spent->fresh()->status);
    }

    public function test_every_such_button_asks_the_rule(): void
    {
        foreach (self::BUTTONS as $module => $buttons) {
            foreach ($buttons as $button) {
                [$class, $method] = explode('@', $button);
                $m = new ReflectionMethod("App\\Modules\\{$module}\\Controllers\\{$class}", $method);
                $this->assertContains(RedirectResponse::class, explode('|', (string) $m->getReturnType()), $button);
                $code = implode('', array_slice(file((string) $m->getFileName()), $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1));
                $this->assertStringContainsString('VoucherAccess::stopTakeBack()', $code, $module.' '.$button);
            }
        }
    }
}
