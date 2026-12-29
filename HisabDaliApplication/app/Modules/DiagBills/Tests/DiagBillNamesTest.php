<?php

namespace App\Modules\DiagBills\Tests;

use App\Models\Role;
use App\Models\Voucher;
use App\Modules\DiagBills\Support\Bills;
use App\Modules\DiagPatients\Tests\CentreSetup;
use App\Modules\DiagReferrers\Support\Referrers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M77.02 With the gate of names open: who sees a name beside a bill, and where it never stands; the referring doctor on a bill. Added by hand (batch 45). */
class DiagBillNamesTest extends TestCase
{
    use CentreSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCentre();
    }

    public function test_the_name_stands_only_where_it_may(): void
    {
        $this->openCentreGate();
        $patient = $this->patient('নমুনা করিমা');
        $bill = $this->bill('AB', ['patient_id' => (string) $patient->getKey(), 'whole' => false, 'paid' => 10000]);
        $pages = ['panel.diag_bills.index' => [], 'panel.diag_bills.owed' => [], 'panel.diag_bills.show' => $bill, 'panel.diag_bills.print' => $bill];

        foreach ($pages as $route => $with) {
            $this->clear($this->get(route($route, $with)))->assertSee('নমুনা করিমা')->assertDontSee('01711')->assertDontSee('০১৭১১');
        }

        $this->get(route('panel.vouchers.show', Voucher::query()->firstOrFail()))->assertOk()->assertDontSee('নমুনা করিমা');
        $this->get(route('panel.diag_income.index'))->assertOk()->assertDontSee('নমুনা করিমা');
        $this->get(route('panel.diag_income.index', ['export' => 'xlsx']))->assertOk();
        $text = trim((string) preg_replace('#^.*<textarea id="bill_text"[^>]*>(.*?)</textarea>.*$#s', '$1', (string) $this->get(route('panel.diag_bills.show', $bill))->getContent()));
        $this->assertStringContainsString('বিল ১', $text);
        $this->assertStringNotContainsString('করিমা', $text);

        // Whoever writes bills and may not see names: the number, on every page and on paper, and he puts no name beside a bill.
        $this->asChamberStaffWithoutNames();

        foreach ($pages as $route => $with) {
            $this->clear($this->get(route($route, $with)))->assertDontSee('নমুনা করিমা');
        }

        $this->post(route('panel.diag_bills.store'), ['tests' => [(string) $this->tests['A']->getKey()], 'patient' => (string) $patient->getKey(), 'pay' => 'later', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->assertNull(Bills::byNumber($this->chamber, 2)->patient_id);
        $this->assertNowhereInCentre('করিমা');
    }

    private function asChamberStaffWithoutNames(): void
    {
        $user = $this->signInStaff($this->chamber, 'data_entry');
        $row = Role::query()->withoutGlobalScope('business')->where('business_id', $this->chamber->getKey())->where('key', 'data_entry')->firstOrFail();
        $row->syncPermissions([...array_diff($row->permissionKeys(), ['health.diagnostic.patient.view', 'health.diagnostic.patient.manage']), 'health.diagnostic.bill.view', 'health.diagnostic.bill.record']);
        $this->freshAccess();
        $this->openBusinessAs($user, $this->chamber);
    }

    public function test_the_referring_doctor_on_a_bill(): void
    {
        $doctor = Referrers::save($this->chamber, null, ['party_name' => 'ডা. নমুনা হাসান', 'party_mobile' => null, 'name' => 'ডা. হাসান', 'state' => 'active'], $this->by());
        $this->clear($this->get(route('panel.diag_bills.create')))->assertSee('ডা. হাসান');
        $form = fn (string $id) => ['tests' => [(string) $this->tests['A']->getKey()], 'referrer' => $id, 'pay' => 'whole', 'account_id' => $this->till(), 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.diag_bills.store'), $form((string) $doctor->getKey()))->assertSessionHasNoErrors();
        $bill = Bills::byNumber($this->chamber, 1);
        $this->assertSame((string) $doctor->getKey(), (string) $bill->referrer_id);
        $this->clear($this->get(route('panel.diag_bills.show', $bill)))->assertSee('রেফার করেছেন ডা. হাসান');
        $this->assertNull(Voucher::query()->firstOrFail()->party_id);
        // One who is not in use, or of another centre.
        $this->post(route('panel.diag_bills.store'), $form((string) Str::uuid()))->assertSessionHasErrors('referrer');
        $doctor->forceFill(['state' => 'off'])->save();
        $this->post(route('panel.diag_bills.store'), $form((string) $doctor->getKey()))->assertSessionHasErrors('referrer');
        $this->clear($this->get(route('panel.diag_bills.show', $bill)))->assertSee('ডা. হাসান');
    }
}
