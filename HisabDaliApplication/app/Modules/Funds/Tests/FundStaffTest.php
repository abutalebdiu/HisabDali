<?php

namespace App\Modules\Funds\Tests;

use App\Models\Business;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\FundBook;
use App\Modules\Funds\Support\Funds;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\StaffMoney\Models\StaffAdvance;
use App\Modules\StaffMoney\Models\StaffPayment;
use App\Modules\StaffMoney\Tests\StaffMoneyTestSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M48.05 Pay and advances of staff (M79) out of a fund. Added by hand (batch 30). */
class FundStaffTest extends TestCase
{
    use RefreshDatabase;
    use StaffMoneyTestSetup;

    private Business $business;

    private Fund $fund;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->clockAt('2026-12-22 12:00');
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class]);
        ModuleCatalog::flush();
        [, $this->business] = $this->owner('mosque');
        SystemAccounts::ensure($this->business, '3050');
        $this->fund = FundBook::add($this->business, ['name' => 'বেতন ফান্ড', 'kind' => 'other'], (string) auth()->id());
        CategoryVouchers::record($this->business, 'income', ['voucher_date' => '2026-12-20', 'lines' => [['account_id' => $this->account($this->business, '4090'), 'amount_paisa' => 1000000]], 'payments' => [['account_id' => $this->account($this->business, '1010'), 'amount_paisa' => 1000000]], 'fund_id' => (string) $this->fund->getKey()], (string) auth()->id());
    }

    /** @return array{0: int, 1: int} the fund and the general one, in taka */
    private function has(): array
    {
        $id = (string) $this->business->getKey();

        return [intdiv(Funds::money($id, (string) $this->fund->getKey()), 100), intdiv(Funds::money($id, null), 100)];
    }

    public function test_salary_leaves_the_fund_and_comes_back(): void
    {
        $karim = $this->employee($this->business);
        $id = (string) $karim->id;
        $this->salary($this->business, '2026-11', [[$karim, 1800000]]);
        $this->get(route('panel.staff_payments.create'))->assertOk()->assertSee('name="fund_id"', false);
        $with = ['fund_id' => (string) $this->fund->getKey()];
        $this->paying($this->business, [$id => '৬০০০'], $with)->assertSessionHasNoErrors();
        $this->assertSame([4000, 0], $this->has());
        $this->paying($this->business, [$id => '৪০০১'], $with)->assertSessionHasErrors('fund_id');
        $this->assertSame([[4000, 0], 1], [$this->has(), StaffPayment::query()->count()]);
        $this->post(route('panel.staff_payments.undo', StaffPayment::query()->sole()), ['reason' => 'টাকা আসলে দেওয়া হয়নি'])->assertSessionHasNoErrors();
        $this->assertSame([10000, 0], $this->has());
    }

    public function test_an_advance_leaves_the_fund_and_what_is_paid_back_goes_there(): void
    {
        $karim = $this->employee($this->business);
        $this->get(route('panel.staff_advances.create'))->assertOk()->assertSee('name="fund_id"', false);
        $this->giving($this->business, $karim, '3000', ['fund_id' => (string) $this->fund->getKey()])->assertSessionHasNoErrors();
        $this->assertSame([7000, 0], $this->has());
        $this->giving($this->business, $karim, '7001', ['fund_id' => (string) $this->fund->getKey()])->assertSessionHasErrors('fund_id');

        $advance = StaffAdvance::query()->sole();
        $this->post(route('panel.staff_advances.back', $advance), ['back_amount' => '1000', 'account_id' => $this->account($this->business, '1010'), 'back_day' => '2026-12-22', 'key' => (string) Str::uuid7()])->assertSessionHasNoErrors();
        $this->assertSame([8000, 0], $this->has());
    }
}
