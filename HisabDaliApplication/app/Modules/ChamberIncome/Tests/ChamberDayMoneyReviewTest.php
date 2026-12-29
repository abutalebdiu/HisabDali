<?php

namespace App\Modules\ChamberIncome\Tests;

use App\Modules\ChamberFees\Models\ChamberFee;
use App\Modules\ChamberFees\Support\VisitFees;
use App\Modules\ChamberFees\Tests\ChamberSetup;
use App\Modules\ChamberIncome\Support\IncomeBook;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M76.02, M76.03 Review of the money: fees taken, less, free and taken back from both pages over three days; every day and the month are what the ledger says. Added by hand (batch 44). */
class ChamberDayMoneyReviewTest extends TestCase
{
    use ChamberSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpChamber();
    }

    public function test_any_row_of_fees_and_takings_back(): void
    {
        $this->rate();
        $this->rate('old', 500);
        $this->rate('report', 0);
        mt_srand(76);
        $whole = ['new' => '৮০০', 'old' => '৫০০', 'report' => ''];
        $some = ['new' => '৬২৫.৫০', 'old' => '০', 'report' => ''];

        foreach (['2027-01-12', '2027-01-13', '2027-01-14'] as $day) {
            Carbon::setTestNow(Carbon::parse($day.' 18:00', 'Asia/Dhaka')->utc());

            for ($i = 0; $i < 12; $i++) {
                $kind = ['new', 'old', 'report'][mt_rand(0, 2)];
                $serial = $this->serial($kind, 'done', $day);
                $less = mt_rand(0, 2) === 0;
                mt_rand(0, 5) && $this->press($serial, ['day' => $day, 'taken' => $less ? $some[$kind] : $whole[$kind], 'why' => $less && $kind !== 'report' ? 'poor' : ''])->assertSessionHasNoErrors();
                $fee = ChamberFee::query()->standing()->orderBy('number')->offset(mt_rand(0, 9))->first();

                if ($fee !== null && mt_rand(0, 3) === 0) {
                    $fee->voucher_id !== null && mt_rand(0, 1) ? Vouchers::reverse($fee->voucher, 'ভুল হয়েছে', $this->by()) : VisitFees::undo($fee, 'given_back', $this->by());
                }
            }
        }

        $books = fn (string $from, string $until, string $code) => (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->chamber->getKey())->where('a.code', $code)->whereBetween('l.entry_date', [$from, $until])->selectRaw('coalesce(sum(l.credit - l.debit), 0) as n')->value('n');
        $standing = (int) ChamberFee::query()->standing()->sum('paid_paisa');
        $this->assertGreaterThan(0, $standing);
        $this->assertSame([$standing, -$standing], [$books('2027-01-01', '2027-01-31', '4998'), $books('2027-01-01', '2027-01-31', '1010')]);
        $total = IncomeBook::total(IncomeBook::days($this->chamber, '2027-01-01', '2027-01-31'));
        $this->assertSame([$standing, $standing, (int) ChamberFee::query()->standing()->sum('less_paisa'), 36], [$total['fees'], $total['left'], $total['less'], $total['patients']]);

        foreach (IncomeBook::days($this->chamber, '2027-01-01', '2027-01-31') as $row) {
            $kinds = IncomeBook::kinds($this->chamber, $row['day'], $row['day']);
            $this->assertSame([$books($row['day'], $row['day'], '4998'), $books($row['day'], $row['day'], '4998')], [$row['fees'], array_sum(array_column($kinds, 'fees'))], $row['day']);
            $this->assertSame($row['fees'], array_sum(IncomeBook::places($this->chamber, $row['day'], $row['day'])));
        }
    }
}
