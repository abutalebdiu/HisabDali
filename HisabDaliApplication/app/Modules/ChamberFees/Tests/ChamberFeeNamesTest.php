<?php

namespace App\Modules\ChamberFees\Tests;

use App\Modules\ChamberFees\Support\VisitFees;
use App\Modules\ChamberPatients\Tests\PatientSetup;
use App\Modules\ChamberSerials\Support\Serials;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M76.02 With the gate of names open: the name stands on the paper of the receipt and nowhere else; the rule in days only proposes. Added by hand (batch 44). */
class ChamberFeeNamesTest extends TestCase
{
    use PatientSetup;
    use RefreshDatabase;

    private const NAME = 'নমুনা রহিমা';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpChamber();
    }

    public function test_the_name_is_only_on_the_paper_and_only_for_who_may_see_it(): void
    {
        $this->openGate();
        $this->rate();
        $patient = $this->patient(self::NAME);
        $serial = $this->give(['patient' => (string) $patient->getKey(), 'sure' => true]);
        Serials::step($serial, 'done', $this->by());
        $this->press($serial)->assertSessionHasNoErrors();
        $fee = VisitFees::of($serial);
        $this->whole($this->get(route('panel.chamber_fees.receipt.print', $fee)))->assertSee(self::NAME);

        foreach ([route('panel.chamber_fees.receipt', $fee), route('panel.chamber_fees.index'), route('panel.chamber_fees.unpaid'), route('panel.chamber_income.index'), route('panel.vouchers.show', $fee->voucher)] as $page) {
            $this->get($page)->assertOk()->assertDontSee(self::NAME)->assertDontSee('01711000001')->assertDontSee('০১৭১১০০০০০১');
        }

        $this->get(route('panel.chamber_patients.show', $patient))->assertOk()->assertSee('৳৮০০.০০');
        $this->assertNowhere(self::NAME, '01711000001');
        $this->asChamberStaff(without: ['health.chamber.patient.view', 'health.chamber.patient.manage']);
        $this->get(route('panel.chamber_fees.receipt.print', $fee))->assertOk()->assertDontSee(self::NAME);
        $this->asDoctor();
        $this->shutGate();
        $this->get(route('panel.chamber_fees.receipt.print', $fee))->assertOk()->assertDontSee(self::NAME);
    }

    public function test_the_rule_in_days_only_chooses_the_fee_on_the_form(): void
    {
        $this->openGate();
        $this->rate();
        $this->rate('old', 500, within: 30);
        $this->rate('report', 0, within: 5);
        $id = (string) $this->patient(self::NAME)->getKey();
        $visit = function (string $day, string $kind) use ($id) {
            return $this->give(['day' => $day, 'kind' => $kind, 'patient' => $id, 'sure' => true]);
        };
        $first = $visit('2027-01-04', 'new');
        $this->assertSame(['kind' => 'new', 'last' => null], VisitFees::propose($this->chamber, $first));
        Serials::step($first, 'done', $this->by());
        $kinds = fn (string $day) => array_map(fn (string $k) => VisitFees::propose($this->chamber, $visit($day, $k))['kind'], ['new', 'old', 'report']);
        $this->assertSame(['old', 'old', 'report'], $kinds('2027-01-09'));
        $this->assertSame(['old', 'old', 'old'], $kinds('2027-02-03'));
        $this->assertSame(['new', 'new', 'new'], $kinds('2027-02-04'));

        $today = $visit('2027-01-12', 'report');
        $this->whole($this->get(route('panel.chamber_fees.take', ['serial' => $today->getKey()])))->assertSee('শেষ দেখানো ০৪-০১-২০২৭')->assertSee('value="old" class="h-6 w-6 text-emerald-600" checked', false);
        // The desk decides otherwise.
        $this->press($today, ['kind' => 'report', 'account_id' => ''])->assertSessionHasNoErrors();
        $this->assertSame('report', VisitFees::of($today)->kind);
        // Shut: no last visit is looked at any more.
        $later = $visit('2027-02-08', 'old');
        $this->assertSame('new', VisitFees::propose($this->chamber, $later)['kind']);
        $this->shutGate();
        $this->assertSame(['kind' => 'old', 'last' => null], VisitFees::propose($this->chamber, $later));
    }
}
