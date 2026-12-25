<?php

namespace App\Modules\RentAdvances\Tests;

use App\Modules\RentAdvances\Support\MonthlySetOff;
use App\Modules\RentAdvances\Support\Settlement;
use App\Modules\RentBills\Support\RentBills;
use App\Modules\RentBills\Tests\RentBillSetup;
use App\Modules\RentMoney\Support\RentBooks;
use App\Modules\RentMoney\Support\RentEntries;
use App\Modules\Tenants\Support\Tenancies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M55.05 The last account when a bill of the whole month was made before somebody left, and the part of a month from the advance that is pressed twice. Added by hand (batch 34, review). */
class SettlementReviewTest extends TestCase
{
    use RefreshDatabase;
    use RentBillSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBills();
    }

    public function test_a_bill_of_the_whole_month_is_named_when_somebody_left_within_it(): void
    {
        $november = $this->billFor('2026-11');
        $december = $this->billFor('2026-12');
        $page = route('panel.rent_advances.settle', $this->tenancy);
        $this->get($page)->assertOk()->assertDontSee('পুরো মাসের ভাড়া');
        Tenancies::leave($this->tenancy, '2026-11-20', null);
        $t = $this->tenancy->fresh();
        $this->assertSame([['2026-11', 20, 8000_00], ['2026-12', 0, 0]], array_map(fn (array $l) => [$l['month'], $l['days'], $l['part']], Settlement::of($t)['longer']));
        $this->get($page)->assertOk()->assertSee('পুরো মাসের ভাড়া')->assertSee('৮,০০০')->assertSee(route('panel.rent_bills.show', $november))->assertSee(route('panel.rent_bills.show', $december));
        RentBills::undo($december, 'আগেই চলে গেছেন', $this->rentUserId);
        RentBills::undo($november, 'আগেই চলে গেছেন', $this->rentUserId);
        // By days, as it is proposed now, nothing is left to say.
        $this->assertSame(8000_00, $this->billFor('2026-11', $t)->paisa());
        $this->assertSame([], Settlement::of($t)['longer']);
        $this->app->setLocale('en');
        $this->assertStringNotContainsString('rent_advances.', (string) __('rent_advances.settle.longer').__('rent_advances.settle.after_bill'));
    }

    public function test_the_part_of_a_month_from_the_advance_goes_once(): void
    {
        $this->agree($other = Tenancies::moveIn($this->unit['A2'], ['name' => 'রহিম মিয়া', 'from' => '2026-12-01'], $this->rentUserId), 9000_00, '2026-12-01', ['set_off' => 2000_00]);
        RentEntries::advance($other, 30000_00, ['account_id' => $this->cash()], $this->rentUserId);
        $bill = $this->billFor('2026-12', $other);
        $key = (string) Str::uuid();
        $url = route('panel.rent_bills.set_off', $bill);
        $this->post($url, ['form_key' => $key])->assertSessionHasNoErrors();
        // The same press twice is no fault; another one finds nothing to take.
        $this->post($url, ['form_key' => $key])->assertSessionHasNoErrors();
        $this->post($url, ['form_key' => (string) Str::uuid()])->assertSessionHasErrors('form');
        $this->assertSame([28000_00, 7000_00, 0], [RentBooks::advance($other), RentBooks::due($other), MonthlySetOff::due($other, '2026-12')]);
    }
}
