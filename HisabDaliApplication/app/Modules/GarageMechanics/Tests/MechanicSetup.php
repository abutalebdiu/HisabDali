<?php

namespace App\Modules\GarageMechanics\Tests;

use App\Models\BusinessModule;
use App\Modules\GarageBills\Tests\BillSetup;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Models\GarageJobLine;
use App\Modules\GarageMechanics\Models\GarageCommission;
use App\Modules\GarageMechanics\Models\GarageCommissionRule;
use App\Modules\GarageMechanics\Models\GarageMechanic;
use App\Modules\GarageMechanics\Support\Commission;
use App\Modules\GarageMechanics\Support\Hands;
use App\Modules\GarageMechanics\Support\MechanicException;
use App\Modules\GarageMechanics\Support\Mechanics;
use App\Modules\GarageMechanics\Support\Rules;
use App\Modules\WorkWages\Models\WorkEntry;
use App\Modules\WorkWages\Models\WorkWageRun;
use App\Modules\WorkWages\Support\Pays;
use App\Modules\WorkWages\Support\Reckon;
use App\Modules\WorkWages\Support\Trades;
use App\Modules\WorkWages\Support\WageBook;
use App\Modules\WorkWages\Support\WageException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** M84.04 A garage with mechanics, rules and reckonings for the tests; names are invented. Added by hand (batch 47). */
trait MechanicSetup
{
    use BillSetup;

    protected function withHr(bool $on = true): void
    {
        BusinessModule::query()->updateOrCreate(['business_id' => $this->garage->getKey(), 'module' => 'M79'], ['enabled' => $on]);
        $this->garage->unsetRelations();
    }

    protected function mechanic(string $name, string $kind = 'staff', array $more = []): GarageMechanic
    {
        return Mechanics::save($this->garage, null, $more + ['name' => $name, 'kind' => $kind, 'is_active' => true], $this->by);
    }

    /** Somebody of HR. */
    protected function staff(string $name): GarageMechanic
    {
        return $this->mechanic($name, 'staff', ['who' => 'new']);
    }

    protected function percent(string $n, ?GarageMechanic $who = null, string $from = '2026-12-01'): GarageCommissionRule
    {
        return Rules::add($this->garage, ['basis' => 'percent', 'percent' => $n, 'mechanic_id' => $who?->getKey(), 'starts_on' => $from], $this->by);
    }

    protected function fixed(string $taka, bool $free = false, string $from = '2026-12-01'): GarageCommissionRule
    {
        return Rules::add($this->garage, ['basis' => 'fixed', 'each' => $taka, 'free_counts' => $free, 'starts_on' => $from], $this->by);
    }

    /** A job with one line of labour for these people, ready to be billed. @param array<int, array{0: GarageMechanic, 1: int}> $who @return array{0: GarageJob, 1: GarageJobLine} */
    protected function doneBy(array $who, int $taka = 300): array
    {
        $job = $this->job();
        $line = $this->labour($job, $taka);
        Hands::put($line, collect($who)->mapWithKeys(fn (array $w) => [(string) $w[0]->getKey() => $w[1]])->all(), $this->by);

        return [$this->ready($job), $line];
    }

    /** @return array<string, ?int> name => paisa of what stands */
    protected function commission(?GarageJob $job = null): array
    {
        return GarageCommission::query()->withoutGlobalScope('business')->standing()->where('business_id', $this->garage->getKey())->when($job, fn ($q) => $q->where('job_id', $job->getKey()))->with('mechanic')->orderBy('created_at')->get()
            ->groupBy(fn ($c) => $c->mechanic->name)->map(fn (Collection $some) => $some->contains(fn ($c) => $c->amount_paisa === null) ? null : (int) $some->sum('amount_paisa'))->all();
    }

    /** @return array<string, int> name => paisa of the entries that stand in the wages */
    protected function entries(): array
    {
        return WorkEntry::query()->withoutGlobalScope('business')->standing()->where('business_id', $this->garage->getKey())->where('trade', Trades::GARAGE)->with('party')->get()->groupBy(fn ($e) => $e->party->name)->map(fn ($some) => (int) $some->sum('amount_paisa'))->sortKeys()->all();
    }

    protected function reckon(GarageMechanic $m, ?string $to = null): WorkWageRun
    {
        $id = (string) $m->party_id;
        $to ??= WageBook::today();

        return Reckon::save($this->garage, Trades::GARAGE, $to, [$id => ['seen' => Reckon::plan($this->garage, Trades::GARAGE, $to, $id)['people'][$id]['sum']]], (string) Str::uuid(), $this->by)->first();
    }

    protected function pay(GarageMechanic $m, int $paisa): void
    {
        Pays::pay($this->garage, Trades::GARAGE, [(string) $m->party_id => $paisa], ['account_id' => $this->cash, 'day' => WageBook::today(), 'key' => (string) Str::uuid()], $this->by);
    }

    protected function owed(GarageMechanic $m): int
    {
        return WageBook::owedTo((string) $this->garage->getKey(), Trades::GARAGE, (string) $m->party_id);
    }

    protected function no(string $reason, \Closure $do): void
    {
        try {
            $do();
        } catch (MechanicException|WageException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('errors.', $e->userMessage());

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    /** @return array<string, array<string, mixed>> by name */
    protected function byName(string $from = '2026-12-01', string $to = '2026-12-31'): array
    {
        return collect(Commission::byMechanic($this->garage, $from, $to))->keyBy('name')->all();
    }
}
