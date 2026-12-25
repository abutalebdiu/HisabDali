<?php

namespace App\Modules\RentProfit\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Properties\Support\Houses;
use App\Modules\Properties\Support\Units;
use App\Modules\Properties\Tests\RentSetup;
use App\Modules\RentMoney\Support\RentEntries;
use App\Modules\RentProfit\Support\EmptyDays;
use App\Modules\RentProfit\Support\HouseProfit;
use App\Modules\RentRepairs\Support\Costs;
use App\Modules\RentTaxes\Support\Taxes;
use App\Modules\Tenants\Support\Tenancies;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M55.06 Profit and loss by house. Added by hand (batch 34). */
class RentProfitTest extends TestCase
{
    use RefreshDatabase;
    use RentSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRent();
    }

    private function account(string $code = '1010'): string
    {
        return (string) Account::query()->where('code', $code)->value('id');
    }

    private function key(): string
    {
        return (string) Str::uuid();
    }

    private function cost(string $kind, string $place, int $taka, string $day = '2026-12-10'): Voucher
    {
        return Costs::write($this->rent, ['kind' => $kind, 'place' => $place, 'paisa' => $taka * 100, 'day' => $day, 'account_id' => $this->account(), 'form_key' => $this->key()], $this->rentUserId);
    }

    /** December: a bill of 9000 + 1200, 5000 taken, an advance of 18000, repair 850 in A1, guard 3500, tax 1800, and 400 that names no house. */
    private function someEntries(): Voucher
    {
        RentEntries::advance($this->tenancy, 18000_00, ['day' => '2026-12-01', 'account_id' => $this->account(), 'form_key' => $this->key()], $this->rentUserId);
        RentEntries::bill($this->tenancy, [['kind' => 'rent', 'paisa' => 9000_00], ['kind' => 'power', 'paisa' => 1200_00]], ['day' => '2026-12-01', 'form_key' => $this->key()], $this->rentUserId);
        $taken = RentEntries::take($this->tenancy, 5000_00, ['day' => '2026-12-05', 'account_id' => $this->account(), 'form_key' => $this->key()], $this->rentUserId);
        $this->cost('repair', (string) $this->unit['A1']->getKey(), 850);
        $this->cost('guard', (string) $this->house->getKey(), 3500);
        $this->cost('paint', (string) $this->house->getKey(), 77, '2026-11-10');
        $tax = Taxes::add($this->rent, ['house_id' => (string) $this->house->getKey(), 'kind' => 'holding', 'year' => '2026-27', 'parts' => [1 => ['due_on' => null, 'paisa' => 1800_00]]], $this->rentUserId);
        Taxes::pay($tax->parts[0], ['paisa' => 1800_00, 'day' => '2026-12-20', 'account_id' => $this->account(), 'form_key' => $this->key()], $this->rentUserId);
        CategoryVouchers::record($this->rent, 'expense', ['voucher_date' => '2026-12-12', 'lines' => [['account_id' => $this->account('5120'), 'amount_paisa' => 400_00]], 'payments' => [['account_id' => $this->account(), 'amount_paisa' => 400_00]]], $this->rentUserId);

        return $taken;
    }

    /** @return array<string, mixed> */
    private function december(?Business $business = null): array
    {
        return HouseProfit::of($business ?? $this->rent, '2026-12-01', '2026-12-25');
    }

    private function agrees(string $from, string $until): void
    {
        $mine = HouseProfit::of($this->rent, $from, $until)['total'];
        $books = ProfitService::totals((string) $this->rent->getKey(), $from, $until);
        $this->assertSame([$books['income'], $books['expense'], $books['profit']], [$mine['got'], $mine['cost'], $mine['left']]);
    }

    public function test_a_house_its_units_and_what_names_no_house(): void
    {
        $taken = $this->someEntries();
        $r = $this->december();
        $house = $r['houses'][0];
        $this->assertSame(['rent' => 9000_00, 'bills' => 1200_00, 'income' => 0, 'repairs' => 850_00, 'other' => 3500_00, 'tax' => 1800_00, 'let_off' => 0, 'got' => 10200_00, 'cost' => 6150_00, 'left' => 4050_00, 'in_hand' => 5000_00], $house['sums']);
        $units = collect($house['units'])->keyBy('name');
        $this->assertSame([10200_00, 850_00, 9350_00, 5000_00, 5200_00, 18000_00], [...array_values(Arr::only($units['A১']['sums'], ['got', 'cost', 'left', 'in_hand'])), $units['A১']['owed'], $units['A১']['advance']]);
        $this->assertSame([3500_00 + 1800_00], [$house['whole']['cost']]);
        $this->assertSame([400_00, 0], [$r['none']['sums']['cost'], $r['none']['sums']['got']]);
        // The advance is no income; what is owed is said apart.
        $this->assertSame([10200_00, 5200_00, 0, 18000_00], [$r['total']['got'], $r['owed'], $r['ahead'], $r['advance']]);
        $this->agrees('2026-12-01', '2026-12-25');
        $this->agrees('2026-01-01', '2026-12-25');

        // Taken back: nothing in hand, the whole bill is owed.
        Vouchers::reverse($taken, 'ভুল করে লেখা হয়েছিল', $this->rentUserId);
        $r = $this->december();
        $this->assertSame([0, 10200_00], [$r['houses'][0]['sums']['in_hand'], $r['owed']]);
        // Something let off is a cost of that unit.
        RentEntries::letOff($this->tenancy, 200_00, ['day' => '2026-12-22', 'form_key' => $this->key()], $this->rentUserId);
        $this->assertSame([200_00, 6350_00], array_values(Arr::only($this->december()['houses'][0]['sums'], ['let_off', 'cost'])));
        $this->agrees('2026-12-01', '2026-12-25');
        $this->assertSame(0, $this->december($this->signInOwner('landlord')['business'])['total']['got']);
    }

    public function test_empty_days(): void
    {
        $of = fn (string $n, string $from = '2026-12-01', string $until = '2026-12-31') => EmptyDays::of($this->unitNow($n)->load('tenancies'), $from, $until);
        // A1 is let, B1 is the owner's own; A2 is empty since 1 December and 12,345 is asked: 25 of 31 days.
        $this->assertSame([['days' => 0, 'lost' => null], ['days' => 0, 'lost' => null], ['days' => 25, 'lost' => 9956_00]], [$of('A1'), $of('B1'), $of('A2')]);
        $this->assertSame(25, $of('A2', '2026-01-01')['days'], 'not before HisabDali knows of it');
        $t = Tenancies::moveIn($this->unit['A2'], ['name' => 'নতুন জন', 'from' => '2026-12-11', 'people' => 1], $this->rentUserId);
        $this->assertSame(10, $of('A2')['days']);
        Tenancies::leave($t, '2026-12-20', null);
        $this->assertSame([15, 5], [$of('A2')['days'], $of('A2', '2026-12-15', '2026-12-25')['days']]);
        Tenancies::leave($this->tenancy, '2026-12-24', null);
        $this->assertSame(['days' => 1, 'lost' => null], $of('A1'));
    }

    public function test_the_page_the_paper_and_the_files(): void
    {
        $this->get('/panel/rent_profit')->assertOk()->assertSee('শাপলা ভবন');
        $this->someEntries();
        $page = $this->get('/panel/rent_profit')->assertOk();
        foreach (['৳৪,০৫০', '৳১০,২০০', '৳৫,০০০', '৳৫,২০০', '৳১৮,০০০', '৳৪০০', '৯,৯৫৬', __('rent_profit.none.title'), __('rent_profit.how.count')] as $words) {
            $page->assertSee($words);
        }
        $page->assertDontSee('মালেকা বানু');
        $this->get('/panel/rent_profit?period=custom&from=2026-11-01&to=2026-11-30')->assertOk()->assertSee('৳৭৭')->assertDontSee('৳১০,২০০');
        $this->get('/panel/rent_profit?period=this_fy')->assertOk()->assertSee('৳৯২৭');
        foreach (['pdf', 'xlsx', 'csv'] as $format) {
            $this->get('/panel/rent_profit?export='.$format)->assertOk();
        }
        $this->assertStringContainsString('A১', (string) $this->get('/panel/rent_profit?export=pdf')->getContent());
        $this->get('/panel/reports')->assertOk()->assertSee('বাড়ি ধরে লাভ-ক্ষতি');

        $this->withSession(['locale' => 'en']);
        foreach (['/panel/rent_profit', '/panel/rent_profit?export=pdf'] as $url) {
            $this->assertDoesNotMatchRegularExpression('/\b(rent_profit|rent_repairs)\.[a-z_]+/', strip_tags((string) $this->get($url)->assertOk()->getContent()));
        }
        $keys = fn (string $l) => array_keys(Arr::dot(require app_path("Modules/RentProfit/lang/$l/rent_profit.php")));
        $this->assertSame($keys('bn'), $keys('en'));
    }

    public function test_who_may_see_it(): void
    {
        // Without the key that writes the rent asked for, nobody is told what an empty unit would have brought.
        $this->asRentStaff(['home.rent.report.view']);
        $this->get('/panel/rent_profit')->assertOk()->assertDontSee('৯,৯৫৬')->assertDontSee(route('panel.rent_repairs.index'));
        $this->get('/panel/rent_profit?export=xlsx')->assertForbidden();
        $this->asRentStaff(['home.rent.unit.view', 'home.rent.bill.view', 'home.rent.bill.record', 'home.rent.repair.view']);
        $this->get('/panel/rent_profit')->assertForbidden();
        $this->signInOwner('landlord');
        $this->get('/panel/rent_profit')->assertOk()->assertSee(__('rent_profit.no_house'))->assertDontSee('শাপলা');
    }

    public function test_two_houses_and_one_put_away(): void
    {
        $this->someEntries();
        $river = Houses::add($this->rent, ['name' => 'নদীর বাড়ি', 'kind' => 'house'], $this->rentUserId);
        $room = Units::add($river, ['number' => 'রুম ১', 'kind' => 'room'], $this->rentUserId);
        $this->cost('cleaning', (string) $room->getKey(), 60);
        Units::putAway($room);
        Houses::putAway($river);
        $r = $this->december();
        $this->assertSame([['নদীর বাড়ি', -60_00], ['শাপলা ভবন', 4050_00]], collect($r['houses'])->map(fn ($h) => [$h['name'], $h['sums']['left']])->sortBy(0)->values()->all());
        $this->agrees('2026-12-01', '2026-12-25');
        $this->assertCount(1, HouseProfit::of($this->rent, '2026-10-01', '2026-10-31')['houses']);
    }
}
