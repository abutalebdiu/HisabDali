<?php

namespace App\Modules\ChamberSerials\Tests;

use App\Modules\ChamberPatients\Support\Patients;
use App\Modules\ChamberPatients\Tests\PatientSetup;
use App\Modules\ChamberSerials\Support\Hours;
use App\Modules\ChamberSerials\Support\Serials;
use App\Modules\EduStudents\Tests\PageWalk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M76.01 Walks through the pages of a chamber as its people do, with the gate of names open and shut, and sends odd values into every form. Added by hand (batch 44). */
class ChamberWalkTest extends TestCase
{
    use PageWalk;
    use PatientSetup;
    use RefreshDatabase;

    private const OWN = '#^/panel/chamber_(serials|patients|hours)#';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpChamber();
        $this->openGate();
        $this->chamber->forceFill(['name' => 'Sample Chamber'])->save();
        $this->hours(['max' => 5, 'minutes' => 10]);
        $morning = $this->hours(['from' => '10:00', 'until' => '12:00', 'ends_on' => '2027-02-28']);
        Hours::off($morning, '2027-01-14', 'Holiday');
        $one = $this->patient('Sample Rahima', '01711000001', true);
        $two = $this->patient('Sample Karim', '01711000001');
        $gone = $this->patient('Sample Salma', '01711000003');
        $seen = Serials::step($this->give(['patient' => (string) $one->getKey()]), 'done', $this->by());
        Serials::step($this->give(['patient' => (string) $two->getKey(), 'kind' => 'report']), 'in', $this->by());
        Serials::step($this->give(), 'absent', $this->by());
        Serials::cancel($this->give(), 'doctor', $this->by());
        $this->give(['patient' => (string) $gone->getKey()]);
        $this->give(['by_phone' => true, 'sure' => true]);
        $this->give(['day' => '2027-01-16', 'follows' => (string) $seen->getKey(), 'by_phone' => true, 'kind' => 'old', 'sitting' => (string) $seen->schedule_id]);
        Patients::wipe($gone, 'asked');
    }

    /** @return list<string> */
    private function starts(): array
    {
        return array_map(fn (string $r) => route('panel.chamber_'.$r), ['serials.index', 'serials.book', 'serials.coming', 'serials.screen', 'patients.index', 'hours.index']);
    }

    public function test_every_page_and_link_in_both_languages_and_for_each_role(): void
    {
        $faults = [];
        $names = ['Sample Chamber', $this->doctor->name, 'Sample Rahima', 'Sample Karim', 'Holiday'];

        foreach (['bn', 'en'] as $lang) {
            $this->chamber->forceFill(['settings' => ['document_language' => $lang] + (array) $this->chamber->fresh()->settings])->save();
            $walk = $this->walkPages($this->starts(), self::OWN, $lang, $names, 200);
            $this->assertGreaterThan(15, $walk['pages']);
            $faults[$lang] = $walk['faults'];
        }

        foreach (['data_entry', 'manager', 'viewer'] as $role) {
            $this->asChamberStaff($role);
            // From the first page on, along what this role is offered there.
            $walk = $this->walkPages([route('panel.home')], '#^/panel($|/chamber_(serials|patients|hours))#', 'bn', $names, 90);
            $this->assertGreaterThan($role === 'viewer' ? 0 : 5, $walk['pages'], $role);
            $faults[$role] = array_values(array_filter($walk['faults'], fn (string $f) => ! str_contains($f, 'English on a Bangla')));
        }

        $this->asDoctor();
        $this->shutGate();
        $this->chamber->forceFill(['settings' => ['document_language' => 'bn'] + (array) $this->chamber->fresh()->settings])->save();
        $faults['shut'] = $this->walkPages($this->starts(), self::OWN, 'bn', ['Sample Chamber', $this->doctor->name, 'Holiday'], 120)['faults'];
        $this->assertSame([], array_filter($faults));
    }

    public function test_odd_values_in_every_form(): void
    {
        $faults = $this->sendOddForms([...$this->starts(), route('panel.chamber_patients.create'), route('panel.chamber_hours.create'), route('panel.chamber_hours.day', ['day' => '2027-01-16']), route('panel.chamber_serials.show', Serials::query($this->chamber)->where('state', 'done')->firstOrFail()), route('panel.chamber_patients.show', Patients::query($this->chamber)->where('number', 2)->firstOrFail()), route('panel.chamber_hours.edit', Hours::all($this->chamber)->first())]);
        $this->assertSame([], $faults);
    }

    public function test_many_serials_take_no_more_questions(): void
    {
        $asks = function (string $url): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($url)->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $pages = [...$this->starts(), route('panel.chamber_serials.print')];
        array_map($asks, $pages);
        $few = array_map($asks, $pages);

        foreach (range(1, 15) as $i) {
            $p = (string) $this->patient('নমুনা '.$i, '017110000'.(20 + $i))->getKey();
            $seen = Serials::step($this->give(['patient' => $p, 'sure' => true]), 'done', $this->by());
            $this->give(['patient' => $p, 'sure' => true]);
            $this->give(['day' => '2027-01-17', 'follows' => (string) $seen->getKey(), 'by_phone' => true, 'sure' => true, 'sitting' => (string) $seen->schedule_id]);
        }

        $many = array_map($asks, $pages);
        $this->assertSame([], array_filter(array_map(fn (int $a, int $b) => $b > $a + 3 ? $a.' => '.$b : null, $few, $many)));
    }
}
