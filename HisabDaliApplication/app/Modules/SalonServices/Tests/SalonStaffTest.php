<?php

namespace App\Modules\SalonServices\Tests;

use App\Models\Membership;
use App\Modules\Hr\Support\Employees;
use App\Modules\HrLeave\Models\HrLeaveDay;
use App\Modules\HrLeave\Models\HrLeaveKind;
use App\Modules\HrLeave\Support\Leaves;
use App\Modules\HrLeave\Support\LeaveKinds;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyRoles;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Modules\SalonServices\Support\SalonSettings;
use App\Modules\SalonServices\Support\Staff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M42.01 Staff of a salon: the person behind, what they do, their hours, days off, leave of employees, and the hours of the salon. Added by hand (batch 26). */
class SalonStaffTest extends TestCase
{
    use RefreshDatabase;
    use SalonSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSalon();
    }

    private function form(array $over = []): array
    {
        return $over + ['name' => 'নাজমা বেগম', 'mobile' => '০১৯১১২২৩৩৪৪', 'colour' => '#16A34A', 'all_services' => '1', 'sort' => '', 'hours' => []];
    }

    /** @return list<string> "10:00-20:00" */
    private function on(SalonStaff $staff, string $day): array
    {
        return array_map(fn (array $t) => $t['from'].'-'.$t['to'], Staff::times($staff->fresh(), $day));
    }

    private function week(array $over = []): array
    {
        return array_replace(array_fill(0, 7, ['from' => '11:00', 'to' => '18:00', 'break_from' => '', 'break_to' => '']), $over);
    }

    public function test_somebody_is_added_with_a_worker_party(): void
    {
        $this->post(route('panel.salon_services.staff.store'), $this->form())->assertSessionHasNoErrors()->assertRedirect(route('panel.salon_services.staff.index'));
        $staff = SalonStaff::query()->latest('created_at')->get()->firstWhere('name', 'নাজমা বেগম');
        $this->assertSame('+8801911223344', $staff->party->mobile);
        $this->assertSame(['worker'], $staff->party->roleKeys());
        $this->assertTrue(Staff::can($staff, $this->bridal));
        $this->assertSame(3, Staff::active($this->salon)->count());
        $staff->party->roles()->create(['role_key' => 'customer']);
        $this->assertStringContainsString('কর্মী ও সময়', (string) PartyRoles::closeRefusal($staff->party->fresh(), 'worker')?->getMessage());
        $this->assertContains('worker', Party::offeredRoles($this->salon->fresh()));
        $this->assertStringNotContainsString('1911223344', (string) \Illuminate\Support\Facades\DB::table('audit_logs')->where('event', 'like', 'service.salon.%')->get()->toJson());
    }

    public function test_a_known_number_means_that_person(): void
    {
        $this->post(route('panel.salon_services.staff.store'), $this->form(['mobile' => '01711223344']))->assertSessionHasErrors('same_person');
        $this->post(route('panel.salon_services.staff.store'), $this->form(['mobile' => '01711223344', 'same_person' => '1']))->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['customer', 'worker'], $this->salma->fresh()->roleKeys());
        $this->assertSame('সালমা আক্তার', $this->salma->fresh()->name);
        $this->post(route('panel.salon_services.staff.store'), $this->form(['mobile' => '01711223344', 'same_person' => '1']))->assertSessionHasErrors('mobile');
        $this->put(route('panel.salon_services.staff.update', $this->mitu), $this->form(['name' => 'মিতু রানী', 'mobile' => '01811223344']))->assertSessionHasErrors('mobile');
    }

    public function test_a_form_sent_twice_adds_one_person(): void
    {
        $this->post(route('panel.salon_services.staff.store'), $this->form(['mobile' => '']))->assertSessionHasNoErrors();
        $this->post(route('panel.salon_services.staff.store'), $this->form(['mobile' => '']))->assertSessionHasErrors('name');
        $this->assertCount(3, Staff::active($this->salon));
    }

    public function test_only_what_they_can_do(): void
    {
        $this->put(route('panel.salon_services.staff.update', $this->mitu), $this->form(['name' => 'মিতু রানী', 'mobile' => '01811223355', 'all_services' => null, 'services' => []]))->assertSessionHasErrors('services');
        $this->put(route('panel.salon_services.staff.update', $this->mitu), $this->form(['name' => 'মিতু রানী', 'mobile' => '01811223355', 'all_services' => null, 'services' => [(string) $this->haircut->getKey()]]))->assertSessionHasNoErrors();
        $mitu = $this->mitu->fresh();
        $this->assertSame([true, false, false], [Staff::can($mitu, $this->haircut), Staff::can($mitu, $this->facial), Staff::can($mitu, $this->bridal->fresh())]);
        // Every part of a package: the package too.
        Staff::change($mitu, ['name' => 'মিতু রানী', 'mobile' => '+8801811223355', 'all_services' => false, 'services' => [(string) $this->haircut->getKey(), (string) $this->facial->getKey()]]);
        $this->assertTrue(Staff::can($mitu->fresh(), $this->bridal->fresh()));
    }

    public function test_hours_breaks_and_days_off(): void
    {
        $this->assertSame(['10:00-20:00'], $this->on($this->mitu, '2026-12-24'));

        $hours = $this->week([4 => ['from' => '১২:০০', 'to' => '২১:৩০', 'break_from' => '১৪:০০', 'break_to' => '১৪:৩০'], 5 => ['off' => '1', 'from' => '', 'to' => '']]);
        $this->put(route('panel.salon_services.staff.update', $this->mitu), $this->form(['name' => 'মিতু রানী', 'mobile' => '01811223355', 'own_hours' => '1', 'hours' => $hours]))->assertSessionHasNoErrors();
        // Thursday, inside the hours of the salon; Friday free; Saturday as the week says.
        $this->assertSame(['12:00-14:00', '14:30-20:00'], $this->on($this->mitu, '2026-12-24'));
        $this->assertSame([], $this->on($this->mitu, '2026-12-25'));
        $this->assertSame(['11:00-18:00'], $this->on($this->mitu, '2026-12-26'));

        $this->post(route('panel.salon_services.staff.days.store', $this->mitu), ['from_on' => '2026-12-26', 'to_on' => '2026-12-28'])->assertSessionHasNoErrors();
        $this->assertSame([], $this->on($this->mitu, '2026-12-27'));
        $this->assertSame(['10:00-20:00'], $this->on($this->shirin, '2026-12-27'));
        $this->post(route('panel.salon_services.staff.days.store', $this->mitu), ['from_on' => '2026-12-28'])->assertSessionHasErrors('from_on');
        $this->post(route('panel.salon_services.staff.days.store', $this->mitu), ['from_on' => '2026-12-21'])->assertSessionHasErrors('from_on');
        $this->post(route('panel.salon_services.staff.days.store', $this->mitu), ['from_on' => '2027-01-01', 'to_on' => '2027-06-01'])->assertSessionHasErrors('to_on');

        $off = $this->mitu->offs()->first();
        $this->get(route('panel.salon_services.staff.edit', $this->mitu))->assertOk()->assertSee('২৬');
        $this->delete(route('panel.salon_services.staff.days.destroy', [$this->shirin, $off]))->assertNotFound();
        $this->delete(route('panel.salon_services.staff.days.destroy', [$this->mitu, $off]))->assertSessionHas('success');
        $this->assertSame(['11:00-18:00'], $this->on($this->mitu, '2026-12-27'));
    }

    public function test_hours_that_make_no_sense_are_refused(): void
    {
        $send = fn (array $row) => $this->put(route('panel.salon_services.staff.update', $this->mitu), $this->form(['name' => 'মিতু রানী', 'mobile' => '01811223355', 'own_hours' => '1', 'hours' => $this->week([1 => $row])]));
        $send(['from' => '18:00', 'to' => '10:00'])->assertSessionHasErrors('hours.1.from');
        $send(['from' => '10:00', 'to' => '18:00', 'break_from' => '13:00', 'break_to' => ''])->assertSessionHasErrors('hours.1.break_from');
        $send(['from' => '10:00', 'to' => '18:00', 'break_from' => '17:00', 'break_to' => '19:00'])->assertSessionHasErrors('hours.1.break_from');
        $send(['from' => 'সকাল', 'to' => '18:00'])->assertSessionHasErrors('hours.1.from');
        $this->assertNull($this->mitu->fresh()->hours);
    }

    public function test_the_salon_sets_its_hours_and_rules(): void
    {
        $week = array_fill(0, 7, ['open' => '1', 'from' => '09:30', 'to' => '21:00']);
        unset($week[5]['open']);
        $form = ['hours' => $week, 'closed' => ['2026-12-10', '2026-12-31'], 'closed_from' => '2027-01-02', 'closed_to' => '2027-01-03', 'slot_minutes' => '30', 'ahead_days' => '৬০', 'grace_minutes' => '১০', 'chairs' => '৪'];
        $this->put(route('panel.salon_services.settings.save'), $form)->assertSessionHasNoErrors();
        $set = SalonSettings::of($this->salon->fresh());
        $this->assertSame([30, 60, 10, 4, ['2026-12-31', '2027-01-02', '2027-01-03']], [$set['slot_minutes'], $set['ahead_days'], $set['grace_minutes'], $set['chairs'], $set['closed']]);
        $this->assertNull(SalonSettings::open($this->salon->fresh(), '2026-12-25'));
        $this->assertNull(SalonSettings::open($this->salon->fresh(), '2027-01-03'));
        $this->assertSame(['09:30-21:00'], $this->on($this->mitu, '2026-12-24'));
        $this->assertSame([], $this->on($this->mitu, '2026-12-25'));
        $this->assertDatabaseHas('audit_logs', ['event' => 'service.salon.settings.updated']);

        $this->put(route('panel.salon_services.settings.save'), ['slot_minutes' => '7', 'chairs' => '-1', 'hours' => array_replace($week, [1 => ['open' => '1', 'from' => '20:00', 'to' => '09:00']])] + $form)->assertSessionHasErrors(['slot_minutes', 'chairs', 'hours.1.from']);
        $this->get(route('panel.salon_services.settings'))->assertOk()->assertSee('09:30');
    }

    public function test_other_parts_keep_their_own_settings(): void
    {
        config(['hisabdali.salon.defaults.some_key' => 'ask']);
        SalonSettings::save($this->salon, ['some_key' => 'off', 'nobody_knows' => 1]);
        SalonSettings::save($this->salon, ['chairs' => 2]);
        $saved = $this->salon->fresh()->settings['salon'];
        $this->assertSame(['some_key' => 'off', 'chairs' => 2], ['some_key' => $saved['some_key'], 'chairs' => $saved['chairs']]);
        $this->assertArrayNotHasKey('nobody_knows', $saved);
        $this->assertArrayNotHasKey('hours', $saved);
        $this->assertFalse(SalonSettings::isSet($this->salon));
    }

    public function test_who_leaves_is_no_longer_offered(): void
    {
        $this->post(route('panel.salon_services.staff.off', $this->mitu))->assertSessionHas('success');
        $this->assertSame(['শিরিন আক্তার'], Staff::active($this->salon)->pluck('name')->all());
        $this->assertCount(2, Staff::all($this->salon));
        $this->post(route('panel.salon_services.staff.store'), $this->form(['name' => 'মিতু রানী', 'mobile' => '01811223355']))->assertSessionHasErrors('mobile');
        $this->post(route('panel.salon_services.staff.on', $this->mitu))->assertSessionHas('success');
        $this->assertCount(2, Staff::active($this->salon));
    }

    public function test_an_employee_is_taken_over_with_one_press_and_leave_counts(): void
    {
        $this->salonModule('M79');
        $by = (string) $this->salonOwner->getKey();
        $new = Employees::create($this->salon, ['name' => 'কাজল রেখা', 'mobile' => '+8801811223366', 'joined_on' => '2026-01-01', 'pay_kind' => 'monthly'], null, $by);
        // Already staff here: only linked.
        $mitu = Employees::create($this->salon, ['name' => 'মিতু রানী', 'mobile' => '+8801811223355', 'joined_on' => '2026-01-01', 'pay_kind' => 'monthly'], null, $by, true);

        $this->get(route('panel.salon_services.staff.index'))->assertOk()->assertSee('কাজল রেখা');
        $this->post(route('panel.salon_services.staff.take', $new))->assertSessionHas('success');
        $this->post(route('panel.salon_services.staff.take', $mitu))->assertSessionHas('success');
        $this->post(route('panel.salon_services.staff.take', $mitu))->assertNotFound();
        $this->assertCount(3, Staff::active($this->salon));
        $this->assertSame($mitu->getKey(), $this->mitu->fresh()->employee_id);

        LeaveKinds::ensure($this->salon);
        $kind = HrLeaveKind::query()->firstOrFail();
        Leaves::ask($mitu, $kind, ['from' => '2026-12-24', 'to' => '2026-12-24', 'half_part' => null, 'reason' => 'কাজ আছে'], null, $by, false, ['note' => null, 'paper_seen' => true]);
        Leaves::ask($mitu, $kind, ['from' => '2026-12-26', 'to' => '2026-12-26', 'half_part' => 'first', 'reason' => 'কাজ আছে'], null, $by, false, ['note' => null, 'paper_seen' => true]);
        $this->assertSame(2, HrLeaveDay::query()->where('live', true)->count());
        $this->assertSame([], $this->on($this->mitu, '2026-12-24'));
        $this->assertSame(['15:00-20:00'], $this->on($this->mitu, '2026-12-26'));

        Employees::move($new, 'left', '2026-12-22', 'অন্য কাজ', $by);
        $kajol = SalonStaff::query()->where('employee_id', $new->getKey())->firstOrFail();
        $this->assertSame([], $this->on($kajol, '2026-12-23'));

        // While M79 is off its leave does not count.
        $this->salonModule('M79', false);
        $this->assertSame(['10:00-20:00'], $this->on($this->mitu, '2026-12-24'));
    }

    public function test_the_login_behind_somebody(): void
    {
        $user = $this->asSalonStaff('data_entry');
        $login = Membership::query()->withoutGlobalScope('business')->where('user_id', $user->getKey())->firstOrFail();
        $this->asSalonOwner();
        $this->put(route('panel.salon_services.staff.update', $this->mitu), $this->form(['name' => 'মিতু রানী', 'mobile' => '01811223355', 'membership_id' => (string) $login->getKey()]))->assertSessionHasNoErrors();
        $this->assertTrue(Staff::behind($login)->is($this->mitu));
        $this->assertTrue(Staff::login($this->mitu->fresh())->is($login));
        $this->put(route('panel.salon_services.staff.update', $this->shirin), $this->form(['name' => 'শিরিন আক্তার', 'mobile' => '01811223344', 'membership_id' => (string) $login->getKey()]))->assertSessionHasErrors('membership_id');

        Staff::forget((string) $user->getKey());
        $this->assertNull(Staff::behind($login));
    }

    public function test_rights_and_another_salon(): void
    {
        $this->asSalonStaff('viewer');
        $html = $this->get(route('panel.salon_services.staff.index'))->assertOk()->assertSee('মিতু রানী')->getContent();
        $this->assertStringNotContainsString('1811223355', $html);
        $this->get(route('panel.salon_services.staff.edit', $this->mitu))->assertForbidden();
        $this->post(route('panel.salon_services.staff.off', $this->mitu))->assertForbidden();
        $this->post(route('panel.salon_services.staff.days.store', $this->mitu), ['from_on' => '2026-12-26'])->assertForbidden();

        $this->signInOwner('salon');
        $this->get(route('panel.salon_services.staff.index'))->assertOk()->assertDontSee('মিতু রানী');
        $this->get(route('panel.salon_services.staff.edit', $this->mitu))->assertNotFound();
        $this->put(route('panel.salon_services.staff.update', $this->mitu), $this->form())->assertNotFound();
        $this->assertTrue($this->mitu->fresh() === null || SalonStaff::query()->withoutGlobalScope('business')->findOrFail($this->mitu->getKey())->active);
    }
}
