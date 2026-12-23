<?php

namespace App\Modules\ConLabour\Tests;

use App\Modules\ConLabour\Models\ConGangJob;
use App\Modules\ConLabour\Models\ConWageRun;
use App\Modules\ConLabour\Support\GangJobs;
use App\Modules\ConLabour\Support\Sheets;
use App\Modules\ConLabour\Support\WageRuns;
use App\Modules\ConLabour\Support\Workers;
use App\Modules\Labour\Models\WagePayment;
use App\Modules\Labour\Models\Worker;
use App\Modules\Parties\Models\Party;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M45.03 Work of gangs for a fixed price, paying many at once, and the list of workers. Added by hand (batch 28). */
class GangAndPayTest extends TestCase
{
    use LabourSetup;
    use RefreshDatabase;

    /** @param array<string, mixed> $more */
    private function job(array $more = []): ConGangJob
    {
        return GangJobs::create($this->school, $more + ['party_id' => (string) $this->jobbar->party_id, 'what' => 'দোতলার গাঁথুনি', 'unit' => 'বর্গফুট', 'quantity' => '1000', 'rate' => 2550, 'day' => '2026-12-10', 'key' => (string) Str::uuid()], $this->conUserId);
    }

    /** @param array<string, mixed> $data */
    private function work(ConGangJob $job, array $data): void
    {
        GangJobs::work($job, $data + ['day' => '2026-12-20', 'key' => (string) Str::uuid()], $this->conUserId);
    }

    public function test_work_is_owed_as_it_is_measured_and_never_more_without_a_yes(): void
    {
        $key = (string) Str::uuid();
        $job = $this->job(['key' => $key]);
        $this->assertTrue($job->is($this->job(['key' => $key])));
        $this->assertSame([2550000, 0], [$job->total_paisa, $this->contractorBalance('5140')]);
        $once = (string) Str::uuid();
        $this->work($job, ['quantity' => '333.333', 'key' => $once]);
        $this->work($job, ['quantity' => '333.333', 'key' => $once]);
        $this->assertSame(849999, $this->contractorBalance('5140', $this->school));
        $this->payAll([[$this->jobbar, 5000]]);
        $f = GangJobs::figures([$job])[(string) $job->getKey()];
        $this->assertSame([849999, 500000, 349999, 1700001], [$f['paisa'], $f['paid'], $f['owed'], $f['left']]);

        $this->refused('over_agreed', fn () => $this->work($job, ['quantity' => '700']));
        $this->refused('over_agreed', fn () => $this->work($job, ['quantity' => '700', 'yes' => true]));
        // The parts add up to the agreed sum.
        $this->work($job, ['quantity' => '666.667']);
        $this->assertSame(2550000, GangJobs::figures([$job])[(string) $job->getKey()]['paisa']);
        $this->work($job, ['quantity' => '10', 'yes' => true, 'reason' => 'সিঁড়ির দেয়াল বেড়েছে']);
        $this->assertSame(25500, GangJobs::figures([$job])[(string) $job->getKey()]['over']);

        $this->refused('job_has_work', fn () => GangJobs::move($job, ConGangJob::CANCELLED));
        GangJobs::move($job, ConGangJob::DONE);
        $this->refused('job_closed', fn () => $this->work($job, ['quantity' => '1']));
        $this->refused('job_step', fn () => GangJobs::move($job, ConGangJob::CANCELLED));
        // Work taken back leaves the job and the books.
        $row = $job->works()->with('attendance')->get()->firstWhere('over_reason', '!=', null)->attendance;
        $this->refused('row_of_job', fn () => Sheets::change($row, ['project' => $this->school, 'day' => '2026-12-20', 'mark' => 'full', 'headcount' => 1, 'rate' => 100]));
        Sheets::cancel($row, 'মাপ ভুল হয়েছিল');
        $this->assertSame([2550000, 2550000], [GangJobs::figures([$job])[(string) $job->getKey()]['paisa'], $this->contractorBalance('5140', $this->school)]);
    }

    public function test_a_whole_price_without_a_rate(): void
    {
        $this->refused('price_missing', fn () => $this->job(['quantity' => null, 'rate' => null]));
        $this->refused('quantity_missing', fn () => $this->job(['quantity' => null]));
        $job = $this->job(['quantity' => null, 'rate' => null, 'total' => 4000000]);
        $this->refused('sum_missing', fn () => $this->work($job, ['quantity' => '5']));
        $this->work($job, ['amount' => 1500000]);
        $this->assertSame(2500000, GangJobs::figures([$job])[(string) $job->getKey()]['left']);
        GangJobs::move($empty = $this->job(), ConGangJob::CANCELLED);
        $this->assertSame('cancelled', $empty->refresh()->state);
        $this->refused('not_worker', fn () => $this->job(['party_id' => (string) $this->anis->getKey()]));
    }

    public function test_many_are_paid_at_once_or_nobody(): void
    {
        $this->sheet([[$this->karim, 'full'], [$this->rafiq, 'full']]);
        $this->refused('more_than_owed', fn () => $this->payAll([[$this->karim, 900], [$this->rafiq, 601]]));
        $this->assertSame([900, 600, 0, 0], [$this->owed($this->karim), $this->owed($this->rafiq), WagePayment::query()->count(), ConWageRun::query()->count()]);
        $this->refused('nobody_paid', fn () => $this->payAll([[$this->karim, 0]]));

        $cash = $this->contractorBalance('1010');
        $run = $this->payAll([[$this->karim, 900], [$this->rafiq, 400]], $key = (string) Str::uuid());
        $this->assertTrue($run->is($this->payAll([[$this->karim, 900], [$this->rafiq, 400]], $key)));
        $this->assertSame([0, 200, $cash - 130000], [$this->owed($this->karim), $this->owed($this->rafiq), $this->contractorBalance('1010')]);

        WageRuns::undo($run->rows()->first()->payment, 'ভুল জনকে লেখা');
        $this->assertSame(1, WageRuns::undoAll($run, 'সব ভুল ছিল আসলে'));
        $this->assertSame([900, 600, $cash], [$this->owed($this->karim), $this->owed($this->rafiq), $this->contractorBalance('1010')]);
        $this->refused('payment_undone', fn () => WageRuns::undoAll($run, 'আবার একবার'));
    }

    public function test_the_list_of_workers(): void
    {
        $data = ['name' => 'আনিস', 'mobile' => '+8801711445566', 'trade' => 'painter', 'rate' => 70000];
        $this->refused('mobile_taken', fn () => Workers::add($this->contractor, $data, $this->conUserId));
        $same = Workers::add($this->contractor, $data, $this->conUserId, true);
        $this->assertSame((string) $this->anis->getKey(), (string) $same->party_id);
        $this->assertTrue($this->anis->roles()->where('role_key', 'worker')->exists());
        $this->refused('already_worker', fn () => Workers::add($this->contractor, $data, $this->conUserId, true));
        $this->refused('mobile_taken_other', fn () => Workers::change($this->karim, ['name' => 'করিম', 'mobile' => '+8801911223344', 'trade' => 'mason']));
        Workers::change($this->karim, ['name' => 'করিম', 'mobile' => null, 'trade' => 'rod', 'rate' => 95000]);
        $this->assertSame(['করিম', 'rod', 95000], [Party::query()->find($this->karim->party_id)->name, $this->karim->refresh()->skill, $this->karim->daily_rate_paisa]);
        $this->sheet([[$this->karim, 'full']]);
        $this->refused('has_balance', fn () => Workers::archive($this->karim, true));
        $this->payAll([[$this->karim, 950]]);
        Workers::archive($this->karim, true);
        $this->assertNotNull(Worker::query()->find($this->karim->getKey())->archived_at);
        Workers::archive($this->karim, false);
        $this->assertNull(Worker::query()->find($this->karim->getKey())->archived_at);
    }
}
