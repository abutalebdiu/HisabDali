<?php

namespace App\Modules\ChamberSerials\Tests;

use App\Modules\ChamberFees\Models\ChamberFee;
use App\Modules\ChamberPatients\Tests\PatientSetup;
use App\Modules\ChamberSerials\Models\ChamberSerial;
use App\Modules\ChamberSerials\Support\Hours;
use App\Modules\ChamberSerials\Support\Serials;
use App\Modules\EduStudents\Tests\PageWalk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M76 A chamber on an ordinary evening, as the doctor and the assistant use the phone: thirty serials, a serial sent twice, a day with two sittings, midnight, and what each of them may open from the home page. Review of batch 44. */
class ChamberWalkReviewTest extends TestCase
{
    use PageWalk;
    use PatientSetup;
    use RefreshDatabase;

    /** The home page is walked too, its menu and tiles lead to the rest. */
    private const ALL = '#^/panel($|/chamber_)#';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpChamber();
    }

    /** @param array<string, mixed> $more */
    private function send(array $more = [], string $from = 'panel.chamber_serials.index'): TestResponse
    {
        return $this->from(route($from))->post(route('panel.chamber_serials.store'), $more + ['form_key' => (string) Str::uuid(), 'day' => '2027-01-12', 'kind' => 'new', 'came' => 'here']);
    }

    /** @return array<string, string> the last refusal, by field */
    private function said(): array
    {
        $e = session('errors');

        return array_map(fn (array $words) => implode(' ', $words), is_object($e) ? $e->getBag('default')->messages() : ($e['default']['messages'] ?? []));
    }

    private function given(string $day = '2027-01-12'): int
    {
        return Serials::query($this->chamber)->where('day', $day)->count();
    }

    public function test_from_the_home_page_everyone_reaches_only_what_opens(): void
    {
        $faults = [];
        $people = ['Sample Chamber', $this->doctor->name];
        $this->chamber->forceFill(['name' => 'Sample Chamber'])->save();
        $faults['first day'] = $this->walkPages([route('panel.home')], self::ALL, 'bn', $people, 80);
        $this->hours(['max' => 30, 'minutes' => 8]);
        $this->rate();
        $seen = $this->serial();
        $this->serial('new', 'in');
        $this->give();
        $this->serial('new', 'absent');
        $this->post(route('panel.chamber_fees.take.store'), ['serial' => (string) $seen->getKey(), 'kind' => 'new', 'taken' => '৫০০', 'why' => 'poor', 'account_id' => $this->till(), 'day' => '2027-01-12', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();

        foreach (['shut', 'open'] as $gate) {
            if ($gate === 'open') {
                $this->openGate();
                $this->give(['patient' => (string) $this->patient('নমুনা রহিমা', '01711000001', true)->getKey()]);
            }

            foreach (['doctor', 'manager', 'data_entry', 'viewer'] as $role) {
                $role === 'doctor' ? $this->asDoctor() : $this->asChamberStaff($role);
                $faults[$gate.' '.$role] = $this->walkPages([route('panel.home')], self::ALL, 'bn', [...$people, (string) auth()->user()->name], 110);
            }
        }

        $this->assertSame([], array_filter(array_map(fn (array $w) => array_values(array_filter($w['faults'], fn (string $f) => ! str_contains($f, '/lang/'))), $faults)));

        // Who only looks at the books sees nothing of the patients: the home page is all.
        foreach ($faults as $who => $walk) {
            $this->assertGreaterThan(str_ends_with($who, 'viewer') ? 0 : 4, $walk['pages'], $who);
        }
    }

    public function test_thirty_serials_and_one_more(): void
    {
        $this->hours(['max' => 30, 'minutes' => 8]);

        foreach (range(1, 30) as $i) {
            $this->send()->assertSessionHasNoErrors();
        }

        $this->send()->assertRedirect(route('panel.chamber_serials.index'));
        $this->assertSame(30, $this->given());
        $this->assertStringContainsString('৩০', implode(' ', $this->said()));
        $this->get(route('panel.chamber_serials.index'))->assertOk()->assertSee('হ্যাঁ, জেনেশুনে করছি');
        $this->send(['sure' => 1])->assertSessionHasNoErrors();
        $this->assertSame(31, (int) Serials::query($this->chamber)->max('number'));
    }

    public function test_a_form_sent_twice_gives_one_serial_and_next_pressed_twice_calls_one(): void
    {
        $this->hours();
        $key = (string) Str::uuid();
        $this->send(['form_key' => $key]);
        $this->send(['form_key' => $key])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->given());
        $this->send();
        $this->send();

        foreach ([1, 2] as $press) {
            $this->post(route('panel.chamber_serials.next'), ['day' => '2027-01-12', 'from' => '17:00', 'seen' => ''])->assertSessionHasNoErrors();
        }

        $this->assertSame([1], Serials::query($this->chamber)->where('state', 'in')->pluck('number')->all());
        $this->assertSame(0, Serials::query($this->chamber)->where('state', 'done')->count());
    }

    public function test_who_was_absent_comes_after_all(): void
    {
        $this->hours();
        $serial = $this->give(['by_phone' => true]);
        $this->post(route('panel.chamber_serials.step', $serial), ['to' => 'absent'])->assertSessionHasNoErrors();
        $this->get(route('panel.chamber_serials.show', $serial))->assertOk();
        $this->post(route('panel.chamber_serials.step', $serial), ['to' => 'waiting'])->assertSessionHasNoErrors();
        $this->assertSame(ChamberSerial::WAITING, $serial->refresh()->state);
        $this->assertSame(1, $serial->number);
    }

    public function test_a_day_with_two_sittings_is_shown_after_the_refusal_and_can_be_chosen(): void
    {
        $this->hours();
        $morning = $this->hours(['from' => '10:00', 'until' => '12:00']);
        $this->send(['day' => '2027-01-16', 'came' => 'phone', 'kind' => 'old'], 'panel.chamber_serials.book')->assertRedirect(route('panel.chamber_serials.book'));
        $this->assertSame(0, $this->given('2027-01-16'));
        $this->get(route('panel.chamber_serials.book'))->assertOk()->assertSee((string) $morning->getKey())->assertSee('value="2027-01-16"', false);
        $this->send(['day' => '2027-01-16', 'came' => 'phone', 'sitting' => (string) $morning->getKey()], 'panel.chamber_serials.book')->assertSessionHasNoErrors();
        $this->assertSame(1, $this->given('2027-01-16'));
    }

    public function test_a_day_off_and_the_first_minutes_after_midnight(): void
    {
        $hours = $this->hours();
        Hours::off($hours, '2027-01-13', 'ঈদ');
        $this->send(['day' => '2027-01-13', 'came' => 'phone'], 'panel.chamber_serials.book');
        $this->assertStringContainsString('ঈদ', implode(' ', $this->said()));
        $this->assertSame(0, $this->given('2027-01-13'));
        $late = $this->give();
        $this->clock('2027-01-13 00:10');
        // Yesterday's last one is still finished and paid for on its own day.
        $this->get(route('panel.chamber_serials.index', ['day' => '2027-01-12']))->assertOk()->assertSee('সিরিয়াল');
        $this->post(route('panel.chamber_serials.step', $late), ['to' => 'done'])->assertSessionHasNoErrors();
        $this->assertSame('2027-01-12', $late->refresh()->day->toDateString());
        $this->get(route('panel.chamber_serials.index'))->assertOk()->assertSee('ঈদ');
        $this->clock('2027-01-31 23:50');
        $this->get(route('panel.chamber_serials.index'))->assertOk();
        $this->get(route('panel.chamber_income.index', ['by' => 'month', 'month' => '2027-01']))->assertOk();
    }

    public function test_the_hint_about_the_list_of_fees_is_there_only_without_a_list(): void
    {
        $this->hours();
        $serial = $this->serial('report');
        $at = route('panel.chamber_fees.take', ['serial' => $serial->getKey()]);
        $this->get($at)->assertOk()->assertSee(__('chamber_fees.take.set_first'));
        $this->rate();
        $this->get($at)->assertOk()->assertDontSee(__('chamber_fees.take.set_first'));
        $this->post(route('panel.chamber_fees.take.store'), ['serial' => (string) $serial->getKey(), 'kind' => 'report', 'taken' => '২০০', 'account_id' => $this->till(), 'day' => '২০২৭-০১-১২', 'form_key' => $key = (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->post(route('panel.chamber_fees.take.store'), ['serial' => (string) $serial->getKey(), 'kind' => 'report', 'taken' => '২০০', 'account_id' => $this->till(), 'day' => '২০২৭-০১-১২', 'form_key' => $key])->assertSessionHasNoErrors();
        $this->assertSame([20000], ChamberFee::query()->pluck('paid_paisa')->map(fn ($p) => (int) $p)->all());
    }

    public function test_a_long_name_and_an_empty_one_come_back_as_typed(): void
    {
        $this->openGate();
        $this->hours();
        $this->send(['name' => str_repeat('রহিমা ', 60), 'mobile' => '০১৭১১০০০০০১', 'agreed' => 1, 'how' => 'present', 'given_by' => 'patient']);
        $this->assertArrayHasKey('name', $this->said());
        $this->assertSame(0, $this->given());
        $this->get(route('panel.chamber_serials.index'))->assertOk()->assertSee('০১৭১১০০০০০১');
        $this->send(['name' => '', 'mobile' => '০১৭১১০০০০০১', 'agreed' => 1, 'how' => 'present', 'given_by' => 'patient']);
        $this->assertNotSame([], $this->said());
        $this->assertSame(0, $this->given());
    }
}
