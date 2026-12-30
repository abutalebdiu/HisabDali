<?php

namespace App\Modules\ConLabour\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\ConLabour\Models\ConLabourAdvance;
use App\Modules\ConLabour\Models\ConWageRun;
use App\Modules\ConLabour\Support\WageRuns;
use App\Modules\ConLabour\Support\Wages;
use App\Modules\ConLabour\Support\WorkerAdvances;
use App\Modules\ConLabour\Support\Workers;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Modules\ConProjects\Support\StillOpen;
use App\Modules\Hr\Models\Employee;
use App\Modules\Labour\Models\WagePayment;
use App\Modules\Labour\Models\Worker;
use App\Modules\StaffMoney\Support\Advances;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M45.03 Money given to day workers before the work, and taken off their wages. Added by hand (batch 29). */
class WorkerAdvanceTest extends TestCase
{
    use LabourSetup;
    use RefreshDatabase;

    private function give(Worker $worker, int $taka, ?ConProject $site = null, string $day = '2026-12-20', ?string $key = null): ConLabourAdvance
    {
        return WorkerAdvances::give($worker, ['amount' => $taka * 100, 'account_id' => $this->conCash, 'day' => $day, 'key' => $key ?? (string) Str::uuid(), 'project' => $site], $this->conUserId);
    }

    private function left(Worker $worker): int
    {
        return intdiv(WorkerAdvances::left((string) $this->contractor->getKey(), [(string) $worker->party_id])[(string) $worker->party_id] ?? 0, 100);
    }

    /** @param array<int, array{0: Worker, 1: int, 2: int}> $people worker, taka in money, taka off the advance */
    private function payOff(array $people, string $day = '2026-12-23', ?string $key = null): ConWageRun
    {
        $id = fn (Worker $w) => (string) $w->party_id;

        return WageRuns::pay($this->contractor, collect($people)->mapWithKeys(fn ($p) => [$id($p[0]) => $p[1] * 100])->all(), ['account_id' => $this->conCash, 'day' => $day, 'key' => $key ?? (string) Str::uuid()], $this->conUserId, collect($people)->mapWithKeys(fn ($p) => [$id($p[0]) => $p[2] * 100])->all());
    }

    public function test_an_advance_is_given_taken_off_the_wages_and_undone(): void
    {
        $cash = $this->contractorBalance('1010');
        $key = (string) Str::uuid();
        $first = $this->give($this->karim, 1000, $this->school, key: $key);
        $this->assertTrue($first->is($this->give($this->karim, 1000, $this->school, key: $key)));
        $this->give($this->karim, 500, $this->house, '2026-12-21');
        $this->assertSame([1500, 0, $cash - 150000, 150000], [$this->left($this->karim), $this->owed($this->karim), $this->contractorBalance('1010'), $this->contractorBalance('1110', null, (string) $this->karim->party_id)]);
        $this->assertSame([0, 0, 100000], array_values(Wages::figures($this->school) + WorkerAdvances::figures($this->school)));
        $this->assertSame(100000, StillOpen::of($this->school)['labour_advance']);

        $this->sheet([[$this->karim, 'full'], [$this->rafiq, 'full']]);
        // Money and advance together never more than the wage; never more than the advance; not on a day before it.
        $this->refused('more_than_owed', fn () => $this->payOff([[$this->karim, 500, 401]]));
        $this->refused('more_than_advance', fn () => $this->payOff([[$this->rafiq, 0, 1]]));
        $this->refused('more_than_advance', fn () => $this->payOff([[$this->karim, 0, 900]], '2026-12-19'));
        $this->assertSame([1500, 900, 0], [$this->left($this->karim), $this->owed($this->karim), ConWageRun::query()->count()]);

        $run = $this->payOff([[$this->karim, 200, 700], [$this->rafiq, 600, 0]], key: $key = (string) Str::uuid());
        $this->assertTrue($run->is($this->payOff([[$this->karim, 200, 700]], key: $key)));
        $this->assertSame([800, 0, 0, $cash - 150000 - 80000], [$this->left($this->karim), $this->owed($this->karim), $this->owed($this->rafiq), $this->contractorBalance('1010')]);
        // The cost of the site is the wage alone, and the oldest advance is worked off first.
        $this->assertSame([150000, 0, 30000], array_values(Wages::figures($this->school) + WorkerAdvances::figures($this->school)));
        $this->assertSame(50000, WorkerAdvances::figures($this->house)['advance']);

        $this->refused('advance_used', fn () => WorkerAdvances::undo($first, 'ভুল লেখা হয়েছিল', $this->conUserId));
        $this->assertSame(2, WageRuns::undoAll($run, 'সব ভুল ছিল'));
        $this->refused('payment_undone', fn () => WageRuns::undoAll($run, 'সব ভুল ছিল'));
        $this->assertSame([1500, 900, 600], [$this->left($this->karim), $this->owed($this->karim), $this->owed($this->rafiq)]);
        WorkerAdvances::undo($first, 'ভুল লেখা হয়েছিল', $this->conUserId);
        $this->refused('advance_undone', fn () => WorkerAdvances::undo($first, 'ভুল লেখা হয়েছিল', $this->conUserId));
        $this->assertSame([500, $cash - 50000], [$this->left($this->karim), $this->contractorBalance('1010')]);

        // Only taken off, no money: a time of paying without a wage payment.
        $alone = $this->payOff([[$this->karim, 0, 500]]);
        $this->assertSame([0, 0, 1, 400, 0], [WagePayment::query()->where('status', WagePayment::POSTED)->count(), $alone->rows()->count(), $alone->advances()->count(), $this->owed($this->karim), $this->left($this->karim)]);
    }

    public function test_money_comes_back_and_nobody_leaves_with_an_advance(): void
    {
        $this->give($this->jobbar, 2000);
        $back = fn (int $taka, string $day = '2026-12-23') => WorkerAdvances::payBack($this->jobbar, ['amount' => $taka * 100, 'account_id' => $this->conCash, 'day' => $day, 'key' => (string) Str::uuid()], $this->conUserId);
        $this->refused('more_than_advance', fn () => $back(2001));
        $this->refused('more_than_advance', fn () => $back(100, '2026-12-19'));
        $this->refused('has_advance', fn () => Workers::archive($this->jobbar, true));
        $row = $back(2000);
        $this->assertSame(0, $this->left($this->jobbar));
        WorkerAdvances::undo($row, 'টাকা আসেনি', $this->conUserId);
        $this->assertSame(2000, $this->left($this->jobbar));
        $back(2000);
        Workers::archive($this->jobbar, true);
        $this->refused('worker_left', fn () => $this->give($this->jobbar->refresh(), 100));
        $this->refused('account', fn () => WorkerAdvances::give($this->karim, ['amount' => 100, 'account_id' => (string) Str::uuid(), 'day' => '2026-12-20', 'key' => (string) Str::uuid()], $this->conUserId));
    }

    public function test_an_employee_has_his_advances_with_the_salary(): void
    {
        $this->give($this->karim, 700);
        BusinessModule::query()->updateOrCreate(['business_id' => $this->contractor->getKey(), 'module' => 'M79'], ['enabled' => true]);
        $employee = new Employee;
        $employee->forceFill(['business_id' => $this->contractor->getKey(), 'party_id' => $this->karim->party_id, 'number' => 'E-0001', 'joined_on' => '2026-12-22', 'state' => 'working'])->save();
        $this->assertSame([0, 70000], [$this->left($this->karim), Advances::loose($employee)]);
        $this->refused('is_employee', fn () => $this->give($this->karim, 100));
        $this->get(route('panel.con_labour.worker', $this->karim))->assertOk()->assertSee('বেতনের কর্মচারী')->assertDontSee('৳৭০০');
        // Taken over by the salaries: the entry here cannot go away under it.
        Advances::adopt($employee->load('business'), 70000, 10000, '2027-01', null, $this->conUserId);
        $this->refused('advance_used', fn () => WorkerAdvances::undo(ConLabourAdvance::query()->sole(), 'ভুল লেখা হয়েছিল', $this->conUserId));
    }

    public function test_the_pages_and_forms(): void
    {
        $k = (string) $this->karim->party_id;
        $form = fn (array $more = []) => $more + ['form_key' => (string) Str::uuid(), 'way' => 'advance', 'amount' => '১,২০০', 'account_id' => $this->conCash, 'day' => '2026-12-20', 'project_id' => (string) $this->school->getKey()];
        $this->post(route('panel.con_labour.worker.advance', $this->karim), $form(['amount' => '']))->assertSessionHasErrors('amount');
        $this->post(route('panel.con_labour.worker.advance', $this->karim), $form())->assertSessionHasNoErrors();
        $this->get(route('panel.con_labour.worker', $this->karim))->assertOk()->assertSee('অগ্রিম দেওয়া')->assertSee('৳১,২০০');
        $this->get(route('panel.con_labour.workers', ['filter' => 'advance']))->assertOk()->assertSee('করিম মিয়া')->assertDontSee('রফিক উদ্দিন');
        $this->sheet([[$this->karim, 'full']]);
        $this->sheet([[$this->karim, 'full']], day: '2026-12-22');
        $this->get(route('panel.con_labour.pay'))->assertOk()->assertSee('pay['.$k.'][off]', false)->assertSee('value="১২০০.০০"', false)->assertSee('value="৬০০.০০"', false);
        $pay = fn (string $money, string $off) => $this->post(route('panel.con_labour.pay.store'), ['form_key' => (string) Str::uuid(), 'account_id' => $this->conCash, 'day' => '2026-12-23', 'pay' => [$k => ['on' => 1, 'amount' => $money, 'off' => $off]]]);
        $pay('৬০০', '১,২০১')->assertSessionHasErrors('pay.'.$k);
        $pay('৬০০', '১,০০০')->assertSessionHasNoErrors();
        $this->assertSame([200, 200], [$this->owed($this->karim), $this->left($this->karim)]);
        $run = ConWageRun::query()->sole();
        $this->get(route('panel.con_labour.payment', $run))->assertOk()->assertSee('মজুরি থেকে কাটা')->assertSee('৳১,০০০');
        $this->get(route('panel.con_labour.payments'))->assertOk()->assertSee('করিম মিয়া')->assertSee('৳১,০০০');
        $this->get(route('panel.con_projects.show', $this->school))->assertOk()->assertSee('এই সাইটের জন্য দেওয়া অগ্রিম');
        $this->get(route('panel.con_labour.paper', ['from' => '2026-12-19', 'to' => '2026-12-25']))->assertOk()->assertSee('অগ্রিম বাকি');
        $this->get(route('panel.con_labour.report', ['export' => 'csv']))->assertOk();
        $this->get(route('panel.con_labour.report', ['by' => 'project']))->assertOk()->assertSee('অগ্রিম বাকি')->assertSee('২০০');
        $this->post(route('panel.con_labour.payment.undo', $run), ['reason' => 'ভুল লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->post(route('panel.con_labour.worker.advance_back', $this->karim), $form(['amount' => '২০০', 'day' => '2026-12-23']))->assertSessionHasNoErrors();
        $this->assertSame(1000, $this->left($this->karim));
        $this->post(route('panel.con_labour.advance.undo', ConLabourAdvance::query()->where('kind', 'back')->sole()), ['reason' => 'টাকা আসেনি'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('audit_logs', ['summary' => '১,২০০']);

        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');

        foreach (['worker' => [$this->karim], 'workers' => [], 'pay' => [], 'payment' => [$run], 'payments' => [], 'paper' => [], 'report' => []] as $name => $with) {
            $html = (string) $this->get(route('panel.con_labour.'.$name, $with))->assertOk()->getContent();
            $this->assertStringNotContainsString('con_labour.', preg_replace('/(href|action|src)="[^"]*"/', '', $html), $name);
        }
    }

    public function test_why_an_advance_stays_is_said_also_without_a_payment_in_money(): void
    {
        $row = $this->give($this->karim, 500);
        $this->sheet([[$this->karim, 'full']]);
        $this->payOff([[$this->karim, 0, 500]]);
        $this->followingRedirects()->from(route('panel.con_labour.worker', $this->karim))->post(route('panel.con_labour.advance.undo', $row), ['reason' => 'ভুল লেখা হয়েছে'])->assertOk()->assertSee(__('con_labour.errors.advance_used', ['name' => $this->karim->name()]));
    }

    public function test_who_may_and_for_which_site(): void
    {
        $row = $this->give($this->karim, 300);
        $form = ['form_key' => (string) Str::uuid(), 'amount' => '100', 'account_id' => $this->conCash, 'day' => '2026-12-20'];
        $this->asSiteStaff();
        $this->post(route('panel.con_labour.worker.advance', $this->karim), $form)->assertForbidden();
        $this->post(route('panel.con_labour.advance.undo', $row), ['reason' => 'ভুল লেখা হয়েছে'])->assertForbidden();
        $this->asContractorOwner();
        ProjectSettings::save($this->contractor, ['own_sites' => true]);
        $this->asContractorManager();
        // Who sees only the own sites (here none) says for which site.
        $this->post(route('panel.con_labour.worker.advance', $this->karim), $form)->assertSessionHasErrors('project_id');
        $this->post(route('panel.con_labour.worker.advance', $this->karim), ['project_id' => (string) $this->house->getKey()] + $form)->assertNotFound();
        $this->house->forceFill(['manager_membership_id' => \App\Models\Membership::withoutGlobalScope('business')->where('user_id', $this->conManager->getKey())->value('id')])->save();
        $this->post(route('panel.con_labour.worker.advance', $this->karim), ['project_id' => (string) $this->house->getKey()] + $form)->assertSessionHasNoErrors();
        $this->assertSame(400, $this->left($this->karim));

        // Another business: nothing of ours is found there.
        ['user' => $other, 'business' => $theirs] = $this->signInOwner('construction');
        $this->openBusinessAs($other, $theirs);
        $this->post(route('panel.con_labour.worker.advance', $this->karim), $form)->assertNotFound();
        $this->post(route('panel.con_labour.advance.undo', $row), ['reason' => 'ভুল লেখা হয়েছে'])->assertNotFound();
        $this->assertSame([], WorkerAdvances::left((string) $theirs->getKey(), [(string) $this->karim->party_id]));
        $this->assertInstanceOf(Business::class, $theirs);
    }
}
