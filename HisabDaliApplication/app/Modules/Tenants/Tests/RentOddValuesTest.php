<?php

namespace App\Modules\Tenants\Tests;

use App\Modules\Home\Tests\BreaksForms;
use App\Modules\RentBills\Tests\RentBillSetup;
use App\Modules\RentCharges\Models\RentCharge;
use App\Modules\RentCharges\Support\Charges;
use App\Modules\RentMoney\Support\RentEntries;
use App\Modules\RentRepairs\Support\Costs;
use App\Modules\RentRepairs\Support\Repairs;
use App\Modules\RentTaxes\Support\Taxes;
use App\Modules\Tenants\Support\Tenancies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M55 A form of a landlord sent with odd values is refused in words, never with an error page. Added by hand (batch 34). */
class RentOddValuesTest extends TestCase
{
    use BreaksForms;
    use RefreshDatabase;
    use RentBillSetup;

    public function test_odd_values_never_break_a_page(): void
    {
        $this->setUpRent();
        $this->assertSame([], $this->breakForms($this->pages(), '/panel/rent_'));
    }

    public function test_nothing_of_another_landlord_can_be_used(): void
    {
        $this->setUpRent();
        $theirs = $this->forms($this->pages(), '/panel/rent_');
        $this->setUpRent();
        $own = $this->forms($this->pages(), '/panel/rent_');
        $this->assertGreaterThan(30, count($own));
        // The own forms go through, so that a refusal says something.
        $this->assertGreaterThan(20, count(array_filter($own, fn (array $f) => $this->sent(...$f))));
        $this->assertSame([], $this->borrowed($theirs, $own));
    }

    public function test_every_page_has_its_words_in_english(): void
    {
        $this->setUpRent();
        $this->assertSame([], $this->wordless($this->pages(), 'rent_[a-z_]+|documents|panel|ui|reports|home|validation'));
    }

    /** One of everything, and the address of every page about it. @return list<string> */
    private function pages(): array
    {
        $by = $this->rentUserId;
        $key = fn () => (string) Str::uuid();
        $this->agree($this->tenancy, 12000_00, '2026-06-01', ['ends_on' => '2027-01-20', 'advance' => 20000_00, 'set_off' => 1000_00, 'rise_kind' => 'percent', 'rise' => 10.0, 'rise_every' => 6]);
        $bill = $this->billFor('2026-11');
        $taken = RentEntries::advance($this->tenancy, 9000_00, ['day' => '2026-11-02', 'account_id' => $this->cash()], $by);
        $charge = Charges::add($this->unit['A1'], ['kind' => 'water', 'way' => RentCharge::FIXED, 'sum' => 417_00, 'from_month' => '2026-12'], $by);
        $money = $this->pay(3001_00);
        $repair = Repairs::add($this->rent, ['place' => (string) $this->unit['A1']->getKey(), 'kind' => 'water', 'words' => 'কলের কাজ', 'asked_on' => '2026-12-20', 'state' => 'open', 'payer' => 'tenant', 'tenant_paisa' => 503_00, 'form_key' => $key()], $by);
        $cost = Costs::write($this->rent, ['kind' => 'repair', 'paisa' => 611_00, 'day' => '2026-12-21', 'account_id' => $this->cash(), 'form_key' => $key()], $by, null, $repair);
        $tax = Taxes::add($this->rent, ['house_id' => (string) $this->house->getKey(), 'kind' => 'holding', 'year' => '2026-27', 'form_key' => $key(), 'parts' => [1 => ['due_on' => '2026-12-28', 'paisa' => 7919_00]]], $by);
        $t = $this->tenancy->getKey();
        $agreement = Tenancies::query($this->rent)->findOrFail($t)->agreements()->firstOrFail()->getKey();
        $pages = [];

        foreach (Route::getRoutes() as $route) {
            if (in_array('GET', $route->methods(), true) && preg_match('#^panel/rent_(agreements|advances|bills|dues|charges|repairs|costs|profit|taxes|settings|tenants)#', $route->uri()) === 1) {
                $address = strtr($route->uri(), ['{tenancy}' => $t, '{agreement}' => $agreement, '{bill}' => $bill->getKey(), '{charge}' => $charge->getKey(), '{repair}' => $repair->getKey(), '{cost}' => $cost->getKey(), '{tax}' => $tax->getKey(), '{part}' => $tax->parts[0]->getKey(),
                    '{entry}' => $taken->getKey(), '{voucher}' => $money->getKey(), '{unit}' => $this->unit['A1']->getKey()]);
                str_contains($address, '{') || str_contains($address, 'print') || $pages[] = '/'.$address;
            }
        }

        $pages[] = '/panel/rent_bills/take?tenancy='.$t;
        $pages[] = '/panel/rent_agreements/create?tenancy='.$t;
        $pages[] = '/panel/rent_costs/create?repair='.$repair->getKey();

        return $pages;
    }
}
