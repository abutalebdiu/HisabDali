<?php

namespace App\Modules\ConLabour\Tests;

use App\Modules\ConLabour\Models\ConWageRun;
use App\Modules\ConLabour\Support\LabourException;
use App\Modules\ConLabour\Support\Sheets;
use App\Modules\ConLabour\Support\SheetWarnings;
use App\Modules\ConLabour\Support\WageRuns;
use App\Modules\ConLabour\Support\Workers;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Tests\ContractorSetup;
use App\Modules\Labour\Models\Attendance;
use App\Modules\Labour\Models\Worker;
use App\Modules\Labour\Support\WageBook;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** M45.03 The contractor with two workers and a gang leader. Added by hand (batch 28). */
trait LabourSetup
{
    use ContractorSetup;

    /** রাজমিস্ত্রি, ৳900 a day. */
    protected Worker $karim;

    /** জোগালি, ৳600 a day, with a mobile. */
    protected Worker $rafiq;

    /** সর্দার, no rates yet. */
    protected Worker $jobbar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpContractor();
        $this->karim = $this->worker('করিম মিয়া', 'mason', 900);
        $this->rafiq = $this->worker('রফিক উদ্দিন', 'helper', 600, '+8801911223344');
        $this->jobbar = $this->worker('জব্বার সর্দার', 'sardar');
    }

    protected function worker(string $name, string $trade, ?int $taka = null, ?string $mobile = null): Worker
    {
        return Workers::add($this->contractor, ['name' => $name, 'mobile' => $mobile, 'trade' => $trade, 'rate' => $taka === null ? null : $taka * 100], $this->conUserId);
    }

    /** @param array<int, array{0: Worker, 1: string, 2?: array<string, mixed>}> $people @param list<array<string, mixed>> $gangs @return Collection<int, Attendance> */
    protected function sheet(array $people, array $gangs = [], ?ConProject $project = null, string $day = '2026-12-23', bool $yes = false): Collection
    {
        $list = [];

        foreach ($people as $p) {
            $list[(string) $p[0]->party_id] = ['mark' => $p[1]] + ($p[2] ?? []);
        }

        return Sheets::save($project ?? $this->school, $day, $list, $gangs, ['key' => (string) Str::uuid(), 'yes' => $yes, 'rates' => true], $this->conUserId)['rows'];
    }

    /** @return array<string, mixed> */
    protected function gang(string $trade, int $people, ?int $taka = null, string $mark = 'full'): array
    {
        return ['party_id' => (string) $this->jobbar->party_id, 'trade' => $trade, 'headcount' => $people, 'mark' => $mark, 'rate' => $taka === null ? null : $taka * 100];
    }

    /** @param array<int, array{0: Worker, 1: int}> $people sums in taka */
    protected function payAll(array $people, ?string $key = null, string $day = '2026-12-23'): ConWageRun
    {
        $sums = [];

        foreach ($people as [$worker, $taka]) {
            $sums[(string) $worker->party_id] = $taka * 100;
        }

        return WageRuns::pay($this->contractor, $sums, ['account_id' => $this->conCash, 'day' => $day, 'key' => $key ?? (string) Str::uuid()], $this->conUserId);
    }

    /** Owed in taka. */
    protected function owed(Worker $worker): int
    {
        return intdiv(WageBook::owedTo((string) $this->contractor->getKey(), (string) $worker->party_id), 100);
    }

    /** @param Closure(): mixed $do */
    protected function refused(string $reason, Closure $do): void
    {
        try {
            $do();
        } catch (LabourException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('con_labour.', $e->userMessage());

            return;
        } catch (SheetWarnings) {
            $this->assertSame($reason, 'warnings');

            return;
        }

        $this->fail('not refused: '.$reason);
    }
}
