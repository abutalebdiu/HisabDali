<?php

namespace App\Modules\ChamberPatients\Tests;

use App\Models\AuditLog;
use App\Models\BusinessModule;
use App\Modules\ChamberPatients\Models\ChamberPatientGate;
use App\Modules\ChamberPatients\Support\PatientGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M76.01 The switch of /admin/chamber_patients: shut at the start, opened only by a super admin with a lawyer's opinion. Added by hand (batch 44). */
class PatientGateTest extends TestCase
{
    use PatientSetup;
    use RefreshDatabase;

    private const OPINION = ['lawyer' => 'অ্যাডভোকেট নমুনা', 'opinion_on' => '2027-01-02', 'words' => 'সম্মতি নিয়ে নাম রাখা যায়।', 'keep_months' => '১৮'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpChamber();
    }

    public function test_a_super_admin_opens_it_with_the_opinion_and_shuts_it_with_a_reason(): void
    {
        $this->assertFalse(PatientGate::open($this->chamber));
        $this->not('shut', fn () => PatientGate::assertOpen($this->chamber));
        $this->signInAdmin();
        $this->whole($this->get(route('admin.chamber_patients.index')))->assertSee('আইনজীবীর কোনো মত লেখা নেই')->assertSee('১৬৯২')->assertSee('৬২০');
        $this->whole($this->withSession(['locale' => 'en'])->get(route('admin.chamber_patients.index')))->assertSee('No opinion of a lawyer');
        $this->withSession(['locale' => 'bn']);

        foreach (array_keys(self::OPINION) as $box) {
            $this->post(route('admin.chamber_patients.open'), [$box => ''] + self::OPINION)->assertSessionHasErrors($box);
        }

        $this->post(route('admin.chamber_patients.open'), ['opinion_on' => '2027-01-13'] + self::OPINION)->assertSessionHasErrors('opinion_on');
        $this->post(route('admin.chamber_patients.open'), ['keep_months' => '0'] + self::OPINION)->assertSessionHasErrors('keep_months');
        $this->assertSame(0, ChamberPatientGate::query()->count());

        // Bangla digits.
        $this->post(route('admin.chamber_patients.open'), self::OPINION)->assertSessionHasNoErrors()->assertRedirect(route('admin.chamber_patients.index'));
        $this->assertSame(18, ChamberPatientGate::query()->sole()->keep_months);
        $this->assertTrue(PatientGate::open($this->chamber));
        $this->whole($this->get(route('admin.chamber_patients.index')))->assertSee('১৮ মাস')->assertSee('অ্যাডভোকেট নমুনা');

        // Only for a chamber with the module on.
        BusinessModule::query()->where('business_id', $this->chamber->id)->where('module', 'M76')->update(['enabled' => false]);
        $this->assertFalse(PatientGate::open($this->chamber->fresh()));
        BusinessModule::query()->where('business_id', $this->chamber->id)->where('module', 'M76')->update(['enabled' => true]);

        // A new opinion takes the place of the old one.
        $this->travel(5)->minutes();
        $this->post(route('admin.chamber_patients.open'), ['keep_months' => '6'] + self::OPINION);
        $this->assertSame([2, 1], [ChamberPatientGate::query()->count(), ChamberPatientGate::query()->notShut()->count()]);
        $now = ChamberPatientGate::query()->notShut()->sole();
        $this->post(route('admin.chamber_patients.shut', $now), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->travel(5)->minutes();
        $this->post(route('admin.chamber_patients.shut', $now), ['reason' => 'নতুন আইন এসেছে'])->assertSessionHasNoErrors();
        $this->assertFalse(PatientGate::open($this->chamber->fresh()));
        $this->whole($this->get(route('admin.chamber_patients.index')))->assertSee('নতুন আইন এসেছে');
        // Names that are there still go in their month.
        $this->assertSame(6, PatientGate::months());
        $this->assertSame(4, AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'admin.chamber_patient.%')->count() + 1);
    }

    public function test_others_look_or_stay_out(): void
    {
        $this->signInAdmin(['operations']);
        $this->get(route('admin.chamber_patients.index'))->assertOk()->assertDontSee('name="lawyer"', false);
        $this->post(route('admin.chamber_patients.open'), self::OPINION)->assertForbidden();
        $this->assertSame(0, ChamberPatientGate::query()->count());
    }
}
