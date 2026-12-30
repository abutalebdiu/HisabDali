<?php

namespace App\Modules\GarageWarranties\Tests;

use App\Modules\GarageBills\Models\GarageBillLine;
use App\Modules\GarageBills\Support\JobMoney;
use App\Modules\GarageBills\Tests\BillSetup;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Models\GarageJobLine;
use App\Modules\GarageJobs\Support\Jobs;
use App\Modules\GarageMechanics\Models\GarageMechanic;
use App\Modules\GarageMechanics\Support\Hands;
use App\Modules\GarageWarranties\Models\GarageWarranty;
use App\Modules\GarageWarranties\Support\Comebacks;
use App\Modules\GarageWarranties\Support\WarrantyException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M84.05 Work that came back: a person ticks the lines, the bill starts them at 0, the parts still leave the stock, and the month shows what came back, by work and mechanic, with what the parts cost. Added by hand (batch 47). */
class ComebackTest extends TestCase
{
    use BillSetup;
    use RefreshDatabase;

    private GarageJob $first;

    private GarageJobLine $work;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGarage();
        $this->first = $this->job();
        $this->work = $this->labour($this->first, 300);
        $mechanic = new GarageMechanic;
        $mechanic->forceFill(['business_id' => $this->garage->getKey(), 'name' => 'জামাল মিস্ত্রি', 'kind' => 'staff'])->save();
        Hands::put($this->work, [(string) $mechanic->getKey() => 1], $this->by);
        $this->ready($this->first);
        $this->bill($this->first->refresh(), ['warranty' => [(string) $this->work->getKey() => ['days' => 60, 'covers' => 'labour_parts']], 'deliver' => true]);
    }

    /** The same vehicle again on 10 January, with a line of labour, two brake shoes and a part from another shop. */
    private function again(array $more = []): GarageJob
    {
        $this->clock('2027-01-10 11:00');
        $job = Jobs::open($this->garage, $more + ['parent_id' => (string) $this->first->getKey(), 'km' => 12400, 'problems' => ['ব্রেক আবার ধরে না'], 'form_key' => (string) Str::uuid()], $this->by);
        $this->labour($job, 300);
        $this->part($job);

        return $job->refresh();
    }

    private function no(string $reason, \Closure $do): void
    {
        try {
            $do();
            $this->fail('Not refused: '.$reason);
        } catch (WarrantyException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('errors.', $e->userMessage());
        }
    }

    public function test_the_running_warranty_is_shown_but_nothing_is_decided(): void
    {
        $job = $this->again();
        $this->assertSame([], Comebacks::freeIds($job));
        $page = $this->clean($this->get('/panel/garage_jobs/'.$job->getKey()));
        $page->assertSee(__('garage_warranties.running.title'))->assertSee('২৪-০২-২০২৭')->assertSee('/panel/garage_warranties/job/'.$job->getKey(), false);
        $this->assertSame(0, substr_count((string) $page->getContent(), 'name="lines[]" value="'.$job->lines->first()->getKey().'" class="size-5" checked'));
        // On the form of a new job for the vehicle too.
        $this->clean($this->get('/panel/garage_jobs/create?again='.$this->first->getKey()))->assertSee('২৪-০২-২০২৭');
    }

    public function test_ticked_lines_are_free_on_the_bill_and_their_parts_cost_the_garage(): void
    {
        $job = $this->again();
        $outside = $this->buy([['job_id' => (string) $job->getKey(), 'name' => 'ব্রেক কেবল', 'qty' => '1', 'cost_paisa' => 15000, 'price_paisa' => 20000]])->first();
        $ids = $job->lines()->pluck('id')->map(strval(...))->all();
        $warranty = GarageWarranty::query()->sole();
        $this->post('/panel/garage_warranties/job/'.$job->getKey(), ['lines' => $ids, 'warranty_id' => (string) $warranty->getKey()])->assertSessionHas('success');
        $this->assertEqualsCanonicalizing($ids, Comebacks::freeIds($job));
        // The word on the job card goes with it.
        $this->assertTrue($job->refresh()->free);
        $this->clean($this->get('/panel/garage_jobs/'.$job->getKey()))->assertSee('checked', false);

        $month = fn () => Comebacks::report($this->garage, '2027-01-01', '2027-01-31');
        // Before the bill the brake shoes are still in the stock.
        $this->assertSame([1, 15000], [$month()['jobs'], $month()['cost']]);
        $this->ready($job);
        $draft = JobMoney::draft($job->refresh());
        $this->assertSame(0, $draft['total']);
        // The money box of the card says the same before the bill (batch 51).
        $this->assertSame(0, JobMoney::figures($job)['total']);
        $before = $this->inStock();
        $this->bill($job);
        $this->assertSame($before - 2, $this->inStock());
        $this->assertSame([0, 0, 0], $this->sums($job));
        $this->assertSame(3, GarageBillLine::query()->where('free', true)->where('net_paisa', 0)->count());

        $report = $month();
        $this->assertSame(15000 + 40000, $report['cost']);
        $this->assertSame(['জামাল মিস্ত্রি'], $report['rows'][0]['mechanics']);
        $this->assertSame([['name' => 'জামাল মিস্ত্রি', 'n' => 1]], $report['mechanics']);
        $this->assertSame((string) $this->first->getKey(), (string) $report['rows'][0]['earlier']->getKey());
        $this->assertSame(40000, collect($report['works'])->firstWhere('name', 'ব্রেক শু')['cost']);
        $this->assertSame([], Comebacks::report($this->garage, '2026-12-01', '2026-12-31')['rows']);
        $this->clean($this->get('/panel/garage_warranties/back?month=2027-01'))->assertSee('জামাল মিস্ত্রি')->assertSee('৳৫৫০');
        $this->withSession(['locale' => 'en']);
        $this->clean($this->get('/panel/garage_warranties/back'))->assertSee('Vehicles that came back: 1');
        $this->clean($this->get('/panel/garage_warranties/back?month=2020-13'));

        // Billed: nothing to tick any more.
        $this->no('billed', fn () => Comebacks::set($job, [], null, $this->by));
        // Costs and names of mechanics are not for everybody.
        $this->only(['service.garage.reminder.view']);
        $this->get('/panel/garage_warranties/back?month=2027-01')->assertOk()->assertDontSee('৳')->assertDontSee('জামাল');
    }

    public function test_a_line_the_bill_charges_for_was_not_under_warranty_after_all(): void
    {
        $job = $this->again();
        [$labour, $part] = $job->lines()->pluck('id')->map(strval(...))->all();
        Comebacks::set($job, [$labour, $part], null, $this->by);
        $this->ready($job);
        $this->bill($job->refresh(), ['yes_how' => 'phone', 'lines' => [$labour => ['free' => true], $part => ['free' => false, 'rate_paisa' => 35000]]]);
        $this->assertSame([$labour], Comebacks::freeIds($job));
        $this->assertSame(0, Comebacks::report($this->garage, '2027-01-01', '2027-01-31')['cost']);
    }

    public function test_said_on_the_job_card_without_a_line_it_is_the_labour(): void
    {
        $job = $this->again(['free' => true]);
        $labour = (string) $job->lines()->where('kind', 'labour')->value('id');
        $this->assertSame([$labour], Comebacks::freeIds($job));
        $this->ready($job);
        $this->bill($job->refresh());
        $this->assertDatabaseHas('garage_free_lines', ['job_line_id' => $labour, 'warranty_id' => null]);
        $this->assertDatabaseCount('garage_free_lines', 1);
        // Without a chosen warranty the job of the first time says who did it.
        $this->assertSame(['জামাল মিস্ত্রি'], Comebacks::report($this->garage, '2027-01-01', '2027-01-31')['rows'][0]['mechanics']);
    }

    public function test_refused_what_does_not_belong_and_who_may_not(): void
    {
        $job = $this->again();
        $line = (string) $job->lines()->value('id');
        $other = $this->job();
        $foreign = $this->labour($other, 100);
        $this->no('line', fn () => Comebacks::set($job, [(string) $foreign->getKey()], null, $this->by));
        $this->no('warranty', fn () => Comebacks::set($other, [(string) $foreign->getKey()], (string) GarageWarranty::query()->sole()->getKey(), $this->by));
        $this->assertDatabaseCount('garage_free_lines', 0);
        Comebacks::set($job, [$line], null, $this->by);
        Comebacks::set($job, [$line], null, $this->by);
        $this->assertDatabaseCount('garage_free_lines', 1);
        Comebacks::set($job, [], null, $this->by);
        $this->assertDatabaseCount('garage_free_lines', 0);
        $this->assertFalse($job->refresh()->free);
        $this->from('/panel/garage_jobs/'.$job->getKey())->post('/panel/garage_warranties/job/'.$job->getKey(), ['lines' => 'x', 'warranty_id' => ['y']])->assertSessionHasErrors(['lines', 'warranty_id']);
        $this->only(['service.garage.reminder.view', 'service.garage.reminder.manage']);
        $this->post('/panel/garage_warranties/job/'.$job->getKey(), ['lines' => [$line]])->assertForbidden();
    }
}
