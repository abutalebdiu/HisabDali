<?php

namespace App\Modules\Hatchery\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\Hatchery\Models\HatchBrood;
use App\Modules\Hatchery\Models\HatchLot;
use App\Modules\Hatchery\Models\HatchRun;
use App\Modules\Hatchery\Models\HatchSale;
use App\Modules\Hatchery\Support\Broods;
use App\Modules\Hatchery\Support\HatchException;
use App\Modules\Hatchery\Support\HatchSales;
use App\Modules\Hatchery\Support\Lots;
use App\Modules\Hatchery\Support\Rounds;
use App\Modules\LivestockBooks\Tests\TradeSetup;
use Illuminate\Support\Str;

/** M85.05 A fish farm with a hatchery for the tests; the clock stands at 22 December 2026. Added by hand (batch 47). */
trait HatchSetup
{
    use TradeSetup;

    protected function farmType(): string
    {
        return 'fish';
    }

    protected function livestockOn(Business $business): void
    {
        foreach ($business->type === 'fish' ? ['M85', 'M05', 'M09', 'M41'] : ['M30'] as $module) {
            BusinessModule::query()->updateOrCreate(['business_id' => $business->id, 'module' => $module], ['enabled' => true]);
        }
    }

    protected function key(): string
    {
        return (string) Str::uuid();
    }

    /** @param array<string, mixed> $data */
    protected function brood(array $data = []): HatchBrood
    {
        return Broods::create($this->business, $data + ['form_key' => $this->key(), 'species' => 'রুই', 'origin' => 'river', 'origin_note' => 'হালদা', 'since' => '2026-12-01', 'females' => 12, 'males' => 10], (string) $this->user->id);
    }

    /** @param array<string, mixed> $data */
    protected function round(array $data = []): HatchRun
    {
        return Rounds::open($this->business, $data + ['form_key' => $this->key(), 'species' => 'রুই', 'day' => '2026-12-05', 'injection' => 'পিটুইটারি'], (string) $this->user->id);
    }

    /** Spawn of a round, 1,500 grams by itself. @param array<string, mixed> $data */
    protected function spawn(?HatchRun $run = null, int $gram = 1500, array $data = []): HatchLot
    {
        return Lots::make($run ?? $this->round(), $data + ['form_key' => $this->key(), 'stage' => 'spawn', 'qty' => $gram, 'day' => '2026-12-08'], (string) $this->user->id);
    }

    /** Fry of a round, counted. */
    protected function fry(?HatchRun $run = null, int $pieces = 10000): HatchLot
    {
        return Lots::make($run ?? $this->round(), ['form_key' => $this->key(), 'stage' => 'fry', 'qty' => $pieces, 'day' => '2026-12-10', 'size' => 'ধানি'], (string) $this->user->id);
    }

    /** @param list<array<string, mixed>> $lines @param array<string, mixed> $data */
    protected function sell(array $lines, array $data = []): HatchSale
    {
        return HatchSales::write($this->business, $data + ['form_key' => $this->key(), 'day' => '2026-12-20', 'lines' => $lines, 'pay' => 'now', 'payment_account_id' => $this->account('1010')], (string) $this->user->id);
    }

    /** The word of the refusal, or null. */
    protected function no(\Closure $do): ?string
    {
        try {
            $do();
        } catch (HatchException $e) {
            $this->assertStringNotContainsString('hatchery.', $e->userMessage());
            $this->assertDoesNotMatchRegularExpression('/:[a-z]/', $e->userMessage());

            return $e->reason;
        }

        return null;
    }
}
