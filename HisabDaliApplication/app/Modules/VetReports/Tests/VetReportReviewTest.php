<?php

namespace App\Modules\VetReports\Tests;

use App\Models\Voucher;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\VetAnimals\Models\VetAnimal;
use App\Modules\VetReports\Support\ClinicBook;
use App\Modules\VetVaccines\Tests\VetSetup;
use App\Modules\VetVisits\Support\VisitBills;
use App\Modules\VetVisits\Support\Visits;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M78 The report of a clinic day by day: a sale at the counter, a bill of yesterday with medicine taken back today, medicine returned, an older bill paid. Added by hand (batch 45, review). */
class VetReportReviewTest extends TestCase
{
    use RefreshDatabase;
    use VetSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpClinic();
    }

    /** @return array<string, int> */
    private function day(string $from, ?string $until = null): array
    {
        $total = ClinicBook::total(ClinicBook::days($this->clinic, $from, $until ?? $from));
        $books = fn (string $where) => (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->clinic->id)->whereRaw($where)->whereBetween('l.entry_date', [$from, $until ?? $from])->selectRaw('coalesce(sum(l.credit - l.debit), 0) as n')->value('n');
        $this->assertSame($books("a.account_type in ('income', 'expense')"), $total['left']);
        $this->assertSame($books("a.code = '4990'"), $total['fees']);
        $this->assertSame(-$books('a.is_payment_account'), $total['taken']);

        return $total;
    }

    /** @param array<string, mixed> $more @return array{0: Voucher, 1: string} */
    private function sold(string $day, string $owner, array $more): array
    {
        $cow = $this->animal($owner, [], $owner === 'রহিমা' ? '01722222222' : '01711111111');
        $visit = Visits::save($this->clinic, null, ['form_key' => (string) Str::uuid(), 'day' => $day, 'place' => 'clinic', 'animals' => [(string) $cow->id]], $this->by);

        return [VisitBills::write($visit, $more + ['form_key' => (string) Str::uuid(), 'day' => $day], $this->by)->voucher, (string) $cow->party_id];
    }

    public function test_medicine_taken_back_on_a_later_day_and_an_older_bill_paid(): void
    {
        $good = $this->good('ওষুধ', 'medicine', buy: '80', sell: '120');
        $rows = fn (string $n) => ['fees' => [['kind' => 'clinic', 'qty' => '1', 'paisa' => 30000]], 'goods' => [['item_id' => (string) $good->item_id, 'qty' => $n, 'paisa' => 12000]]];
        [$wrong] = $this->sold('2027-01-18', 'করিম মিয়া', $rows('1') + ['pay' => 'now']);
        [$old, $party] = $this->sold('2027-01-19', 'রহিমা', $rows('2') + ['pay' => 'due']);
        $cash = (string) SalesBook::cashAccountId($this->clinic);

        // Today: 100 of the old bill, one of its two medicines comes back, the wrong bill is taken back, three are sold to somebody without a name.
        SalesService::createCollection($this->clinic, ['party_id' => $party, 'voucher_date' => '2027-01-20', 'payments' => [['account_id' => $cash, 'amount' => '100']]], $this->by);
        $line = SalesBook::lines($old, 'item')->firstWhere('item_id', $good->item_id);
        SalesService::createReturn($this->clinic, $old, ['voucher_date' => '2027-01-20', 'return_reason' => 'other', 'lines' => [(string) $line->getKey() => ['qty' => '1', 'stock_location_id' => (string) $line->stock_location_id]]], $this->by);
        Vouchers::reverse($wrong, 'ভুল করে লেখা', $this->by);
        SalesService::createSale($this->clinic, ['voucher_date' => '2027-01-20', 'items' => [['item_id' => (string) $good->item_id, 'unit_id' => (string) $good->item->base_unit_id, 'qty' => '3', 'rate' => '120', 'stock_location_id' => (string) $line->stock_location_id]], 'payments' => [['account_id' => $cash, 'amount' => '360']]], $this->by);

        // A bill that is taken back leaves its own day.
        $this->assertSame([0, 0, 0, 0], array_values(array_intersect_key($this->day('2027-01-18'), array_flip(['fees', 'goods', 'cost', 'taken']))));
        $today = $this->day('2027-01-20');
        // 360 sold; cost 240 less the 80 of what came back; 100 + 360 in hand.
        $this->assertSame(['fees' => 0, 'goods' => 36000, 'cost' => 16000, 'back' => 12000, 'other' => 0, 'taken' => 46000], array_intersect_key($today, array_flip(['fees', 'goods', 'cost', 'back', 'other', 'taken'])));
        $all = $this->day('2027-01-01', '2027-01-31');
        $this->assertSame([30000, 60000, 32000, 12000], [$all['fees'], $all['goods'], $all['cost'], $all['back']]);
        // 300 + 240 - 120 - 100
        $this->assertSame(32000, ClinicBook::owed($this->clinic, '2027-01-19', '2027-01-19'));
        $this->assertSame(['clinic' => 30000], array_map(fn (array $k) => $k['sum'], ClinicBook::kinds($this->clinic, '2027-01-01', '2027-01-31')));
        $page = $this->actingAs($this->user)->get('/panel/vet_report?period=custom&from=2027-01-20&to=2027-01-20')->assertOk();
        $this->assertStringNotContainsString('vet_report.', strip_tags((string) $page->getContent()));
    }

    public function test_a_bill_of_a_closed_time_is_taken_back_today(): void
    {
        $good = $this->good('ওষুধ', 'medicine', buy: '80', sell: '120');
        [$bill] = $this->sold('2027-01-18', 'করিম মিয়া', ['fees' => [['kind' => 'clinic', 'qty' => '1', 'paisa' => 30000]], 'goods' => [['item_id' => (string) $good->item_id, 'qty' => '1', 'paisa' => 12000]], 'pay' => 'now']);
        $late = Visits::save($this->clinic, null, ['form_key' => (string) Str::uuid(), 'day' => '2027-01-18', 'place' => 'clinic', 'animals' => [(string) VetAnimal::query()->withoutGlobalScope('business')->value('id')]], $this->by);
        $this->clinic->forceFill(['lock_date' => '2027-01-19'])->save();
        // A new bill cannot be of that time; one of today can.
        $this->actingAs($this->user);
        $post = fn (string $day) => $this->from(route('panel.vet_visits.bill', $late))->post(route('panel.vet_visits.bill.store', $late), ['form_key' => (string) Str::uuid(), 'day' => $day, 'pay' => 'now', 'fees' => [['kind' => 'clinic', 'qty' => '1', 'rate' => '300']]]);
        $post('2027-01-18')->assertRedirect(route('panel.vet_visits.bill', $late))->assertSessionHas('error');
        $this->assertNull(VisitBills::of($late));
        $post('2027-01-20')->assertSessionHasNoErrors();
        $this->assertNotNull(VisitBills::of($late));

        Vouchers::reverse($bill, 'ভুল করে লেখা', $this->by);
        $this->assertSame([30000, 12000, 8000, 42000], array_values(array_intersect_key($this->day('2027-01-18'), array_flip(['fees', 'goods', 'cost', 'taken']))));
        $this->assertSame(['fees' => 0, 'goods' => -12000, 'cost' => -8000, 'back' => 0, 'other' => 0, 'taken' => -12000], array_intersect_key($this->day('2027-01-20'), array_flip(['fees', 'goods', 'cost', 'back', 'other', 'taken'])));
    }
}
