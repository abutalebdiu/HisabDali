<?php

namespace App\Modules\FreeTeam\Tests;

use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Support\FreeException;
use App\Modules\FreeProjects\Tests\FreeSetup;
use App\Modules\FreeTeam\Models\FreeTeamEarning;
use App\Modules\FreeTeam\Models\FreeTeamPerson;
use App\Modules\FreeTeam\Models\FreeTeamRun;
use App\Modules\FreeTeam\Models\FreeTeamWork;
use App\Modules\FreeTeam\Support\Earnings;
use App\Modules\FreeTeam\Support\Pays;
use App\Modules\FreeTeam\Support\People;
use App\Modules\FreeTeam\Support\Works;
use App\Modules\Vouchers\Support\VoucherException;
use Closure;
use Illuminate\Support\Str;

/** M47.04 The agency of FreeProjects\Tests\FreeSetup with a member of the team (its login is $freeMember) and a subcontractor; sums in taka. Added by hand (batch 29). */
trait TeamSetup
{
    use FreeSetup;

    /** "তানিয়া", member, ৳400 an hour, the login of $freeMember. */
    protected FreeTeamPerson $tania;

    /** "রনি ডিজাইন", subcontractor, no login. */
    protected FreeTeamPerson $roni;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFreelance();
        $this->tania = $this->teamPerson('তানিয়া', ['membership_id' => (string) $this->freeMember->getKey(), 'hour' => 400_00]);
        $this->roni = $this->teamPerson('রনি ডিজাইন', ['kind' => 'subcontractor', 'mobile' => '+8801711223344']);
    }

    /** @param array<string, mixed> $more */
    protected function teamPerson(string $name, array $more = []): FreeTeamPerson
    {
        return People::add($this->agency, $more + ['name' => $name, 'kind' => 'member'], $this->freeUserId);
    }

    /** @param array<string, mixed> $more total in paisa */
    protected function agreed(FreeTeamPerson $person, FreeProject $project, array $more = []): FreeTeamWork
    {
        return Works::agree($project, $person, $more + ['basis' => 'piece', 'what' => 'Logo', 'day' => '2026-12-05', 'key' => (string) Str::uuid()] + (isset($more['percent_bp']) ? [] : ['total' => 5000_00]), $this->freeUserId);
    }

    /** @param array<string, mixed> $more as Earnings::write(), sums in paisa */
    protected function earned(FreeTeamPerson $person, FreeProject $project, array $more = [], ?FreeTeamWork $work = null): FreeTeamEarning
    {
        return Earnings::write($project, $person, $work, $more + ['basis' => $work->basis ?? 'piece', 'day' => '2026-12-20', 'key' => (string) Str::uuid(), 'what' => 'Icons'], $this->freeUserId);
    }

    /** @param array<string, int> $taka person id => taka @param array<string, mixed> $more */
    protected function paid(array $taka, array $more = []): FreeTeamRun
    {
        return Pays::pay($this->agency, array_map(fn (int $t) => $t * 100, $taka), $more + ['account_id' => $this->freeCash, 'day' => '2026-12-22', 'key' => (string) Str::uuid()], $this->freeUserId);
    }

    /** @param Closure(): mixed $do */
    protected function refused(string $reason, Closure $do): void
    {
        try {
            $do();
        } catch (FreeException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('.errors.', $e->userMessage());

            return;
        } catch (VoucherException $e) {
            $this->assertStringContainsString($reason, $e->codeKey);

            return;
        }

        $this->fail('not refused: '.$reason);
    }
}
